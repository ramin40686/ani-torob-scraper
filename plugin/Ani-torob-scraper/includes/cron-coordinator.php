<?php
/**
 * Torob Scraper — Cron Coordinator
 *
 * Shared atomic execution lock, bounded batch runner, continuation/deferral
 * scheduling, and stale-lock recovery for the daily and custom cron jobs.
 *
 * Implements Phase 4 Tier 2-B1 (Cron Reliability) design:
 *   reports/implementation/phase-4-tier-2b1-cron-reliability-design.md
 *
 * Design references:
 *   - §4.2  Atomic conditional-write lock on wp_options (token read-back).
 *   - §4.3  Deferral via a dedicated single event (deduped).
 *   - §5.4  Unified callback flow (lock -> batch -> continuation -> release).
 *   - §5.5  check-before-apply ordering preserved per batch (no sleep).
 *   - §5.6  BATCH_SIZE exposed as a named, overridable constant.
 *   - §5.7  CONT_DELAY / DEFER_DELAY as non-blocking scheduled gaps.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Tunable constants (overridable via wp-config.php before plugin load).
// ---------------------------------------------------------------------------

if ( ! defined( 'TOROB_SCRAPER_BATCH_SIZE' ) ) {
    define( 'TOROB_SCRAPER_BATCH_SIZE', 10 );
}
if ( ! defined( 'TOROB_SCRAPER_LOCK_TTL' ) ) {
    define( 'TOROB_SCRAPER_LOCK_TTL', 600 );
}
if ( ! defined( 'TOROB_SCRAPER_CONT_DELAY' ) ) {
    define( 'TOROB_SCRAPER_CONT_DELAY', 10 );
}
if ( ! defined( 'TOROB_SCRAPER_DEFER_DELAY' ) ) {
    define( 'TOROB_SCRAPER_DEFER_DELAY', 5 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'TOROB_SCRAPER_ENUM_PAGE_SIZE' ) ) {
    define( 'TOROB_SCRAPER_ENUM_PAGE_SIZE', 100 );
}
if ( ! defined( 'TOROB_SCRAPER_STATE_TTL' ) ) {
    define( 'TOROB_SCRAPER_STATE_TTL', HOUR_IN_SECONDS );
}

// Dedicated lock option (autoload = 'no', written only via $wpdb).
define( 'TOROB_SCRAPER_EXEC_LOCK_OPTION', 'torob_scraper_exec_lock' );

// ---------------------------------------------------------------------------
// Heartbeat helper
// ---------------------------------------------------------------------------

/**
 * Update the heartbeat timestamp in the batch transient.
 *
 * Called after a successful lock renewal to keep the transient alive during
 * long operations (e.g., multi-service failover). Preserves `remaining` and
 * `action` fields. No-op if $batch_key is null or the transient does not exist.
 *
 * @param string|null $batch_key The transient key, or null to skip.
 * @return void
 */
function torob_scraper_update_heartbeat( $batch_key ) {
    if ( ! $batch_key ) {
        return;
    }
    $state = get_transient( $batch_key );
    if ( $state && is_array( $state ) ) {
        $state['heartbeat'] = time();
        set_transient( $batch_key, $state, TOROB_SCRAPER_STATE_TTL );
    }
}

// ---------------------------------------------------------------------------
// Atomic execution lock (design §4.2)
// ---------------------------------------------------------------------------

/**
 * Acquire the shared cron execution lock.
 *
 * A single atomic conditional write on wp_options prevents the race: MySQL
 * serializes concurrent writers on the option_name unique key, so at most one
 * acquirer can set the value to its own token. Ownership is confirmed by a
 * separate token read-back (NOT by affected rows, which is unreliable under
 * CLIENT_FOUND_ROWS). A mismatch or a failed/ambiguous read-back means the
 * requester does not own the lock.
 *
 * @param int $ttl Lock time-to-live in seconds (stale takeover threshold).
 * @return string|false The token on success, false on failure.
 */
function torob_scraper_acquire_exec_lock( $ttl = TOROB_SCRAPER_LOCK_TTL ) {
    global $wpdb;

    $token        = wp_generate_password( 24, false, false ) . '|' . time();
    $stale_before = time() - $ttl;

    // Atomic conditional write: set to our token only if the lock is free ('0')
    // or the stored acquired_at is older than the TTL (stale).
    $wpdb->query( $wpdb->prepare(
        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
         VALUES (%s, %s, 'no')
         ON DUPLICATE KEY UPDATE
           option_value = IF(
               option_value = '0'
               OR CAST( SUBSTRING_INDEX( option_value, '|', -1 ) AS UNSIGNED ) < %d,
               %s,
               option_value
           )",
        TOROB_SCRAPER_EXEC_LOCK_OPTION,
        $token,
        $stale_before,
        $token
    ) );

    // Ownership is confirmed by a token read-back, not by affected rows.
    $stored = $wpdb->get_var( $wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
        TOROB_SCRAPER_EXEC_LOCK_OPTION
    ) );

    return ( $token === $stored ) ? $token : false;
}

/**
 * Release the shared cron execution lock.
 *
 * Matches on the full token, so a process can never release a lock it does not
 * own (protects against releasing a lock that was already stolen after expiry).
 *
 * @param string $token The token returned by torob_scraper_acquire_exec_lock().
 * @return void
 */
function torob_scraper_release_exec_lock( $token ) {
    global $wpdb;

    if ( ! $token ) {
        return;
    }

    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = '0'
         WHERE option_name = %s AND option_value = %s",
        TOROB_SCRAPER_EXEC_LOCK_OPTION,
        $token
    ) );
}

/**
 * Renew the shared cron execution lock.
 *
 * Updates the lock's acquired_at timestamp to the current time, but only if the
 * current token matches. This is an atomic conditional update, so a process can
 * never renew a lock it does not own. The token's random part is preserved; only
 * the timestamp part is updated. Ownership is confirmed by a token read-back,
 * consistent with the acquire path (not by affected rows).
 *
 * @param string $token The token returned by torob_scraper_acquire_exec_lock()
 *                      or a previous renewal.
 * @return string|false The new token on success, false on failure.
 */
function torob_scraper_renew_exec_lock( $token ) {
    global $wpdb;

    if ( ! $token || strpos( $token, '|' ) === false ) {
        return false;
    }

    $now         = time();
    $random_part = substr( $token, 0, strrpos( $token, '|' ) );
    $new_value   = $random_part . '|' . $now;

    // Atomic conditional update: update the timestamp only if the current
    // token matches (ownership check). A foreign process cannot renew a lock
    // it does not own.
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s
         WHERE option_name = %s AND option_value = %s",
        $new_value,
        TOROB_SCRAPER_EXEC_LOCK_OPTION,
        $token
    ) );

    // Verify the renewal by a token read-back (not by affected rows).
    $stored = $wpdb->get_var( $wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
        TOROB_SCRAPER_EXEC_LOCK_OPTION
    ) );

    return ( $new_value === $stored ) ? $new_value : false;
}

// ---------------------------------------------------------------------------
// Deferral (design §4.3)
// ---------------------------------------------------------------------------

/**
 * Schedule a deduped deferral single event.
 *
 * The deferral hook is distinct from the recurring work hook, so
 * wp_next_scheduled() reliably reports a pending deferral. At most one
 * deferral is pending at a time (no unbounded chain).
 *
 * If a continuation is already scheduled for the same executor, the deferral is
 * NOT scheduled: the continuation chain already owns the in-progress run, and a
 * deferral would create a parallel chain (Correction A, requirement 4).
 *
 * @param string $work_hook  The recurring work hook (unused; kept for signature clarity).
 * @param string $defer_hook The dedicated deferral hook.
 * @param string $cont_hook  The dedicated continuation hook for the same executor.
 * @return void
 */
function torob_scraper_schedule_defer( $work_hook, $defer_hook, $cont_hook ) {
    // If a continuation is already scheduled, it will resume the run.
    // No deferral needed (avoid a parallel chain).
    if ( wp_next_scheduled( $cont_hook ) ) {
        return;
    }
    if ( ! wp_next_scheduled( $defer_hook ) ) {
        wp_schedule_single_event( time() + TOROB_SCRAPER_DEFER_DELAY, $defer_hook );
    }
}

// ---------------------------------------------------------------------------
// Full ID set (design §5.4 step 3)
// ---------------------------------------------------------------------------

/**
 * Return all product IDs for a source.
 *
 * @param string|array $source 'daily' for all published products with a link,
 *                             or a job array for the job's scrap lists.
 * @return int[]
 */
function torob_scraper_full_id_set( $source ) {
    if ( $source === 'daily' ) {
        $ids       = array();
        $page      = 1;
        $page_size = TOROB_SCRAPER_ENUM_PAGE_SIZE;

        do {
            $products = get_posts( array(
                'post_type'      => 'product',
                'posts_per_page' => $page_size,
                'post_status'    => 'publish',
                'paged'          => $page,
                'orderby'        => 'ID',
                'order'          => 'ASC',
            ) );

            if ( empty( $products ) ) {
                break;
            }

            foreach ( $products as $post ) {
                $link = get_post_meta( $post->ID, '_torob_scraper_link', true );
                if ( $link ) {
                    $ids[] = $post->ID;
                }
            }

            $page++;
        } while ( count( $products ) === $page_size );

        return array_map( 'intval', $ids );
    }

    // Custom job: gather from the job's scrap lists.
    $list_ids    = is_array( $source ) ? ( $source['scrap_lists'] ?? array() ) : array();
    $product_ids = array();
    foreach ( $list_ids as $list_id ) {
        $ids = get_post_meta( $list_id, '_torob_scraper_product_ids', true );
        if ( is_array( $ids ) ) {
            $product_ids = array_merge( $product_ids, $ids );
        }
    }
    return array_values( array_unique( array_map( 'intval', $product_ids ) ) );
}

// ---------------------------------------------------------------------------
// Action runner (design §5.5)
// ---------------------------------------------------------------------------

/**
 * Run a single action on a batch of product IDs.
 *
 * For 'check_apply', check runs before apply (no sleep). For 'check' and
 * 'apply', the single corresponding function runs. Each batch is a disjoint
 * set of products, so the global check-before-apply invariant is preserved
 * per product.
 *
 * Products are processed one at a time and the execution lock is renewed after
 * each product (Correction B). This keeps the lock valid for the whole batch:
 * the TTL only needs to cover a single product's operation (15s ×
 * N_active_services), not the entire batch. If the renewal fails (the lock was
 * stolen after expiry), the batch stops to avoid concurrent execution; the
 * transient still holds `remaining`, so the next dispatch resumes the run.
 *
 * @param string      $action The action type ('check', 'apply', 'check_apply').
 * @param int[]       $batch  The batch of product IDs.
 * @param string|null $token  The execution lock token (by reference; renewed per product).
 * @param string|null $batch_key The transient key for state refresh (optional).
 * @return string|null The (possibly renewed) token, or null if the lock was lost.
 */
function torob_scraper_run_action( $action, $batch, &$token = null, $batch_key = null ) {
    if ( empty( $batch ) ) {
        return $token;
    }

    foreach ( $batch as $id ) {
        $single = array( $id );

        switch ( $action ) {
            case 'check':
                torob_scraper_check_prices_for_ids( $single, $token, $batch_key );
                break;
            case 'apply':
                torob_scraper_apply_prices_for_ids( $single );
                break;
            case 'check_apply':
                torob_scraper_check_prices_for_ids( $single, $token, $batch_key );
                if ( ! $token ) {
                    // Lock lost during check — do NOT apply, stop the batch.
                    torob_scraper_log_debug_cron( date( 'Y-m-d H:i:s' ) . " ⚠️ قفل حین Check از دست رفته؛ Apply لغو شد" );
                    return null;
                }
                torob_scraper_apply_prices_for_ids( $single );
                break;
            default:
                // Invalid action; do nothing.
                break;
        }

        // Renew the lock after each product to keep it valid during the batch.
        if ( ! $token ) {
            // Lock was lost during the operation (e.g., check). Stop the batch.
            torob_scraper_log_debug_cron( date( 'Y-m-d H:i:s' ) . " ⚠️ قفل از دست رفته؛ توقف Batch" );
            return null;
        }
        $token = torob_scraper_renew_exec_lock( $token );
        if ( ! $token ) {
            torob_scraper_log_debug_cron( date( 'Y-m-d H:i:s' ) . " ⚠️ قفل از دست رفته؛ توقف Batch" );
            return null;
        }

        // Update heartbeat only after confirmed lock renewal (new valid token).
        if ( $batch_key ) {
            torob_scraper_update_heartbeat( $batch_key );
        }
    }

    return $token;
}


// ---------------------------------------------------------------------------
// Batch runner (design §5.4 steps 3-6)
// ---------------------------------------------------------------------------

/**
 * Run one bounded batch and schedule the continuation if needed.
 *
 * Shared by daily and custom jobs. The caller (torob_scraper_handle_cron_dispatch)
 * is responsible for inspecting the batch transient and passing the appropriate
 * ID set (full set for a fresh run, or `remaining` for a continuation). This
 * function only splits the batch, runs it, and stores/schedules the continuation.
 *
 * The continuation is scheduled on a dedicated hook (distinct from the
 * recurring work hook). wp_schedule_single_event() is called with
 * $wp_error = true and the result is branched on:
 *   - true: scheduled; the chain continues.
 *   - WP_Error 'duplicate_event': a same-hook + same-args event already exists;
 *     no action needed (the transient holds `remaining`).
 *   - any other WP_Error: a scheduling failure; the transient still holds
 *     `remaining`, so the next recurring dispatch resumes the run.
 *
 * @param int[]        $ids              The ID set to process (full or remaining).
 * @param string       $action           The action type.
 * @param string       $batch_key        The transient key for continuation state.
 * @param string       $cont_hook        The dedicated continuation hook.
 * @param string       $source           'recurring' | 'continuation' | 'deferral'.
 * @param callable|null $mark_last_run_cb Callback to mark last run when done.
 * @param string|null  $token            The execution lock token (by reference; renewed per product).
 * @return string|null The (possibly renewed) token, or null if the lock was lost.
 */
function torob_scraper_run_batch( $ids, $action, $batch_key, $cont_hook, $source, $mark_last_run_cb = null, &$token = null ) {
    $cont_args = array();

    // Empty set completes immediately.
    if ( empty( $ids ) ) {
        delete_transient( $batch_key );
        if ( $mark_last_run_cb ) {
            call_user_func( $mark_last_run_cb );
        }
        return $token;
    }

    // Batch split.
    $batch     = array_slice( $ids, 0, TOROB_SCRAPER_BATCH_SIZE );
    $remaining = array_slice( $ids, TOROB_SCRAPER_BATCH_SIZE );

    // Run the batch (check-before-apply preserved for check_apply).
    // The lock is renewed after each product (Correction B).
    torob_scraper_run_action( $action, $batch, $token, $batch_key );

    // If the lock was lost, stop the batch and don't schedule a continuation.
    // The transient still holds `remaining`, so the next dispatch resumes.
    if ( ! $token ) {
        return null;
    }

    // Continuation.
    if ( ! empty( $remaining ) ) {
        set_transient( $batch_key, array(
            'remaining' => $remaining,
            'action'    => $action,
            'started'   => time(),
            'heartbeat' => time(),
        ), TOROB_SCRAPER_STATE_TTL );

        if ( ! wp_next_scheduled( $cont_hook, $cont_args ) ) {
            $res = wp_schedule_single_event( time() + TOROB_SCRAPER_CONT_DELAY, $cont_hook, $cont_args, true );
            if ( is_wp_error( $res ) ) {
                if ( $res->get_error_code() === 'duplicate_event' ) {
                    // A same-hook + same-args event already exists within the
                    // 10-minute window. No action needed (the transient holds
                    // `remaining`, so the next recurring dispatch resumes).
                }
                // Any other WP_Error: a scheduling failure. The transient still
                // holds `remaining`, so the next recurring dispatch resumes.
            }
            // res === true: scheduled; the chain continues.
        }
    } else {
        delete_transient( $batch_key );
        if ( $mark_last_run_cb ) {
            call_user_func( $mark_last_run_cb );
        }
    }

    return $token;
}


// ---------------------------------------------------------------------------
// Unified callback flow (design §5.4 steps 1-2 and 7)
// ---------------------------------------------------------------------------

/**
 * Handle a cron dispatch (work hook, continuation hook, or deferral re-dispatch).
 *
 * Implements the unified callback flow (design §5.4): verify the job is still
 * enabled (custom jobs), acquire the shared lock, defer if blocked, inspect the
 * batch transient (resume vs fresh), run one bounded batch (via
 * torob_scraper_run_batch), and release the lock. The lock is released after one
 * batch, before the continuation fires, so it is never held across batches.
 *
 * The full product ID set is constructed only for a genuinely fresh run. When a
 * valid continuation state exists, its `remaining` IDs are used directly,
 * avoiding an unnecessary full enumeration.
 *
 * @param array|null $job    The job array (for custom jobs) or null (for daily).
 * @param string     $source 'recurring' | 'continuation' | 'deferral'.
 * @return void
 */
function torob_scraper_handle_cron_dispatch( $job, $source ) {
    $is_daily = ( $job === null );
    $job_id   = $is_daily ? 'daily' : $job['id'];

    $batch_key  = $is_daily ? 'torob_scraper_batch_daily' : 'torob_scraper_batch_' . $job_id;
    $cont_hook  = $is_daily ? 'torob_scraper_daily_cont' : 'torob_scraper_job_cont_' . $job_id;
    $work_hook  = $is_daily ? 'torob_scraper_cron_event' : 'torob_scraper_run_job_' . $job_id;
    $defer_hook = $is_daily ? 'torob_scraper_daily_defer' : 'torob_scraper_job_defer_' . $job_id;

    // For custom jobs: verify the job is still enabled (initial check, before lock).
    // This is an optimization to avoid acquiring the lock for a disabled job.
    // The authoritative re-check happens after lock acquisition (Correction C).
    if ( ! $is_daily ) {
        $current_jobs = get_option( 'torob_scraper_cron_jobs', array() );
        $current_job  = null;
        foreach ( $current_jobs as $cj ) {
            if ( isset( $cj['id'] ) && $cj['id'] === $job_id ) {
                $current_job = $cj;
                break;
            }
        }
        if ( ! $current_job || empty( $current_job['active'] ) ) {
            delete_transient( $batch_key );
            wp_clear_scheduled_hook( $cont_hook );
            wp_clear_scheduled_hook( $defer_hook );
            return;
        }
        // Use the current job data (in case it was updated since init).
        $job = $current_job;
    }

    $timestamp = current_time( 'Y-m-d H:i:s' );
    torob_scraper_log_debug_cron( "{$timestamp} 🔁 اجرای کرون: {$job_id} ({$source})" );

    // Inspect the batch transient (read-only, no lock needed) to decide whether
    // a deferral is warranted if the lock is blocked.
    $cont_args       = array();
    $state           = get_transient( $batch_key );
    $has_valid_state = ( $state && is_array( $state ) && ! empty( $state['started'] )
        && ( time() - (int) ( $state['heartbeat'] ?? $state['started'] ) ) < TOROB_SCRAPER_STATE_TTL );

    // Step 1: acquire the shared execution lock.
    $token = torob_scraper_acquire_exec_lock( TOROB_SCRAPER_LOCK_TTL );

    // Step 2: defer if blocked by another run.
    if ( ! $token ) {
        torob_scraper_log_debug_cron( "{$timestamp} ⏳ قفل مشغول است؛ تعویق: {$job_id}" );
        // Only schedule a deferral if there's a run in progress (valid transient)
        // and no continuation is already scheduled (avoid a parallel chain).
        // A deferral without a valid transient would be a no-op (Correction A).
        if ( $has_valid_state && ! wp_next_scheduled( $cont_hook, $cont_args ) ) {
            torob_scraper_schedule_defer( $work_hook, $defer_hook, $cont_hook );
        }
        return;
    }

    // Step 2.5: Re-check the job status after acquiring the lock (Correction C).
    // The job may have been disabled or deleted between the initial check and
    // lock acquisition. If so, clean up and release the lock.
    if ( ! $is_daily ) {
        $current_jobs = get_option( 'torob_scraper_cron_jobs', array() );
        $current_job  = null;
        foreach ( $current_jobs as $cj ) {
            if ( isset( $cj['id'] ) && $cj['id'] === $job_id ) {
                $current_job = $cj;
                break;
            }
        }
        if ( ! $current_job || empty( $current_job['active'] ) ) {
            // Job was disabled or deleted. Clean up and release the lock.
            delete_transient( $batch_key );
            wp_clear_scheduled_hook( $cont_hook );
            wp_clear_scheduled_hook( $defer_hook );
            torob_scraper_release_exec_lock( $token );
            return;
        }
        $job = $current_job;
    }

    // Re-inspect the transient (in case it changed while waiting for the lock).
    $state           = get_transient( $batch_key );
    $has_valid_state = ( $state && is_array( $state ) && ! empty( $state['started'] )
        && ( time() - (int) ( $state['heartbeat'] ?? $state['started'] ) ) < TOROB_SCRAPER_STATE_TTL );

    if ( $has_valid_state ) {
        // A run is in progress. The transient alone does NOT prove a continuation
        // is queued — confirm it.
        if ( $source === 'recurring' && wp_next_scheduled( $cont_hook, $cont_args ) ) {
            // Continuation confirmed; it owns the run. No-op (no second chain).
            torob_scraper_release_exec_lock( $token );
            return;
        }
        // Otherwise (recurring with no confirmed continuation, or a
        // continuation/deferral dispatch): resume from the transient's
        // `remaining` directly (no full ID set rebuild).
        $ids    = $state['remaining'] ?? array();
        $action = $state['action'] ?? ( $is_daily ? 'check' : ( $job['action_type'] ?? 'check' ) );
    } else {
        // No valid state. Only a recurring event may start a fresh run
        // (Correction A, requirement 5). A continuation or deferral without a
        // valid transient must not start a new run (requirement 3).
        if ( $source !== 'recurring' ) {
            // Clean up any stale scheduled hooks to prevent a later fresh start.
            wp_clear_scheduled_hook( $cont_hook );
            wp_clear_scheduled_hook( $defer_hook );
            torob_scraper_release_exec_lock( $token );
            return;
        }
        // Fresh start (recurring only): construct the full ID set.
        delete_transient( $batch_key );
        if ( $is_daily ) {
            $ids    = torob_scraper_full_id_set( 'daily' );
            $action = 'check'; // Daily is check-only (design §6.2).
        } else {
            $ids    = torob_scraper_full_id_set( $job );
            $action = $job['action_type'] ?? 'check';
        }
    }

    // Mark-last-run callback (custom jobs only; daily has no last_run).
    $mark_last_run_cb = null;
    if ( ! $is_daily ) {
        $mark_last_run_cb = function () use ( $job_id ) {
            $jobs_all = get_option( 'torob_scraper_cron_jobs', array() );
            foreach ( $jobs_all as &$j ) {
                if ( $j['id'] === $job_id ) {
                    $j['last_run'] = current_time( 'mysql' );
                    break;
                }
            }
            update_option( 'torob_scraper_cron_jobs', $jobs_all );
        };
    }

    // Run one bounded batch and schedule the continuation.
    // The lock is renewed after each product (Correction B).
    torob_scraper_run_batch( $ids, $action, $batch_key, $cont_hook, $source, $mark_last_run_cb, $token );

    // Release the lock (after one batch, before the continuation).
    // Only release if we still own the lock (the token may have been lost).
    if ( $token ) {
        torob_scraper_release_exec_lock( $token );
    }
}

