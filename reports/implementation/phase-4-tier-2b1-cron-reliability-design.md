# Phase 4 Tier 2B.1 — Cron Reliability Implementation Design

- **Date:** 2026-12-30
- **Branch:** `chore/technical-audit-roadmap`
- **Base commit:** `0d7d161dfdb3cf130d4cf16e4dd416b3d20b0965`
- **Task type:** READ-ONLY analysis / implementation design (no source changes)
- **Companion report:** `reports/implementation/phase-4-tier-2b-reliability-review.md`

## Evidence Labels

| Label | Meaning |
|-------|---------|
| `[VERIFIED]` | Confirmed by reading current source at the cited file:line. |
| `[RECOMMENDATION]` | Design choice proposed by this document; not yet in source. |
| `[ASSUMPTION]` | Reasonable inference not confirmed in source; flagged for owner. |

Scope is limited to findings H-01, H-03, P-12, P-13, and SV-001. Existing audit
findings are referenced, not re-derived.

## 1. Current Execution Architecture

Two independent WP-Cron families drive price processing. There is **no shared
coordination, no lock, and no batching** between them. `[VERIFIED]`

### 1.1 Entry points that mutate price data

| # | Entry point | Trigger | Check fn | Apply fn | Bounded? |
|---|-------------|---------|----------|----------|----------|
| E1 | Custom job `check` | `torob_scraper_run_job_{id}` | `torob_scraper_check_prices_for_ids()` | — | No (P-12) |
| E2 | Custom job `apply` | `torob_scraper_run_job_{id}` | — | `torob_scraper_apply_prices_for_ids()` | No (P-12) |
| E3 | Custom job `check_apply` | `torob_scraper_run_job_{id}` | both, with `sleep(10)` between | both | No (P-12, H-03) |
| E4 | Daily update | `torob_scraper_cron_event` | **none registered** (H-01) | **none** | n/a |
| E5 | AJAX bulk check/apply | `wp_ajax_torob_scraper_bulk_action` | inline (not shared fn) | inline (not shared fn) | No |
| E6 | Product-edit save | `woocommerce_process_product_meta` | — | inline (variations only) | No |

Key structural fact: **E1–E3 call the shared `*_for_ids()` functions** in
`includes/functions-cron.php`; **E5 and E6 use inline logic** and do not call
those functions. This distinction drives the locking boundary in §4. `[VERIFIED]`

### 1.2 Data flow (custom job, `check_apply`)

```
wp-cron dispatches torob_scraper_run_job_{id}
  └─ init-registered closure (torob-scraper.php:84)
       ├─ gather product_ids from job.scrap_lists → _torob_scraper_product_ids
       ├─ torob_scraper_check_prices_for_ids($ids)   // HTTP per product, writes _torob_scraper_cheapest_price
       ├─ sleep(10)                                  // H-03
       ├─ torob_scraper_apply_prices_for_ids($ids)   // reads cheapest_price, writes regular_price / _mnswmc_regular_price
       └─ update job.last_run in torob_scraper_cron_jobs option
```

### 1.3 Cost model (drives batch sizing, §5)

`torob_scraper_get_price()` issues `wp_remote_get()` with **`timeout => 15`**
per service and **fails over across all active services** until one returns a
valid price. `[VERIFIED]` `scraper.php:42-90`

- Per-product worst case = `15s × N_active_services`.
- Per-product typical case ≈ 1–5s (one successful request).
- The **apply** path performs **no HTTP** (meta reads + `set_regular_price`), so
  it is fast; only the **check** path is network-bound. `[VERIFIED]`

## 2. Verified Cron Registration and Callback Mapping

### 2.1 Event inventory

| Event name | Scheduled by | Schedule | Callback registered? | Callback location |
|------------|--------------|----------|----------------------|-------------------|
| `torob_scraper_cron_event` | `torob-scraper.php:50,57` | `daily` | **NO** (H-01) | — |
| `torob_scraper_run_job_{id}` | `ajax-handler.php:645` | `torob_custom_{id}` (recurring) | **YES** (closure) | `torob-scraper.php:84` |

### 2.2 Daily cron — schedule / clear (no callback)

- **Schedule (init):** `torob-scraper.php:48-52` — if
  `torob_scraper_enable_daily_update` is truthy and `wp_next_scheduled()` is
  empty → `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')`.
- **Schedule/clear (option change):** `torob-scraper.php:55-61` — on
  `update_option_torob_scraper_enable_daily_update`, schedule when enabled,
  `wp_clear_scheduled_hook()` when disabled.
- **Clear (deactivation):** `torob-scraper.php:43-45`.
- **Callback:** none. `grep` for `add_action('torob_scraper_cron_event'` returns
  nothing. `[VERIFIED]`

### 2.3 Custom jobs — full lifecycle

1. **Create** (`wp_ajax_torob_scraper_add_cron_job`, `ajax-handler.php:~560-607`):
   appends `{id, name, action_type, scrap_lists:[list_id], interval, active:false,
   last_run:null}` to the `torob_scraper_cron_jobs` option. **Does not schedule.**
2. **Toggle on** (`wp_ajax_torob_scraper_toggle_cron_status`, `ajax-handler.php:611-665`):
   sets `active=true`; if `!wp_next_scheduled($hook_name)` →
   `wp_schedule_event(time()+10, 'torob_custom_{id}', 'torob_scraper_run_job_{id}')`.
3. **Toggle off:** sets `active=false`; `wp_unschedule_event($ts, $hook_name, [])`.
4. **Delete** (`wp_ajax_torob_scraper_delete_cron_job`, `ajax-handler.php:748-782`):
   refuses if `active`; removes from option. (Relies on prior toggle-off to have
   unscheduled.)
5. **Interval registration** (`cron_schedules` filter, `ajax-handler.php:668-690`):
   for every job, registers `torob_custom_{id}` with the parsed interval
   (`minute`/`hour`/`day`).
6. **Callback registration** (`init`, `torob-scraper.php:76-143`): for every job,
   `add_action('torob_scraper_run_job_{id}', closure)` where the closure captures
   `$job` **by value**.

### 2.4 Registration-timing facts that matter for the design

- **Callback is registered on `init` for every request**, not only during cron.
  WP-Cron dispatches on `wp_loaded` (after `init`), so the closure is present
  before dispatch. `[VERIFIED]`
- **Closure identity:** a new closure object is created each request, but `init`
  fires once per request, so exactly one callback is registered per request.
  There is **no within-request accumulation**. `[VERIFIED]`
- **Job data is re-read inside the closure** at run time
  (`get_option('torob_scraper_cron_jobs')` at `torob-scraper.php:132`) to update
  `last_run`, so a stale captured `$job` does not corrupt the option. `[VERIFIED]`
- **No `DOING_CRON` guard** on the registration loop (known H-05 from the hooks
  audit) — registration cost is paid on every front-end/admin request. This is
  out of scope here but noted because the new coordinator callbacks will follow
  the same `init` pattern. `[VERIFIED]`
## 3. Daily/Custom Cron Conflict Analysis

### 3.1 Current state: no coordination

There is **no mechanism** preventing the daily event and a custom job (or two
custom jobs) from running price-check/apply at the same time. `[VERIFIED]`
Consequences:

- **C1 — Concurrent check/apply:** a daily run and a custom `check_apply` can
  interleave. Both write `_torob_scraper_cheapest_price` (check) and
  `regular_price`/`_mnswmc_regular_price` (apply). Last-writer-wins; no
  corruption, but a stale `cheapest_price` can be applied. (Same class as SV-001.)
- **C2 — Duplicate dispatch:** WP-Cron can dispatch the same due event from more
  than one request in a window (multiple front-end hits calling `wp_run_cron()`).
  With no lock, the same job can run twice concurrently. `[ASSUMPTION]` standard
  WP-Cron behavior; not plugin-specific.
- **C3 — Unbounded overlap:** because each run is unbounded (P-12), a long custom
  job and the daily event can overlap for the entire duration, multiplying proxy
  load.

### 3.2 What "conflict" must mean here

The owner requires that **daily and custom jobs never execute the
price-check/apply section concurrently**, that the loser **defers** (not skips),
and that **schedules are not changed**. The conflict is therefore at the level of
the **shared execution section** (the check/apply work), not at the level of
scheduling. A single mutual-exclusion guard around that section is the natural
unit of coordination.
## 4. Recommended Shared Coordination and Locking Design

### 4.1 Is a shared lock the smallest reliable solution? — Yes.

A queue/scheduler framework would add a worker model, a persistence layer, and a
retry policy that the current architecture (option-stored jobs + WP-Cron
single/recurring events) does not need. The existing architecture already has a
natural retry primitive: **`wp_schedule_single_event()`**. The only missing piece
is **mutual exclusion** around the execution section. Therefore the smallest
reliable solution is:

1. **One atomic execution lock** shared by the daily callback and every custom
   job callback.
2. **Deferral via `wp_schedule_single_event()`** when the lock is unavailable.
3. **Bounded batch + continuation** (§5) so a held lock is only held for one
   batch, keeping the critical section short.

No new framework, no new tables, no new worker. `[RECOMMENDATION]`

### 4.2 Lock primitive: atomic conditional write on a dedicated option

The owner rules out ordinary transients (check-then-set is not race-free) and we
cannot assume a persistent object cache (so `wp_cache_add()` is not portable).
The portable, race-free primitive available to this plugin is a **single-row
conditional write** on `wp_options`, executed as one atomic statement.

- **Lock option:** `torob_scraper_exec_lock` (new), `autoload = 'no'`.
- **Value encoding:** the sentinel `'0'` (free) or `"{token}|{acquired_at}"`
  (held), where `token` is a per-acquire random string and `acquired_at` is a
  Unix timestamp.
- **Acquire** = one `INSERT … ON DUPLICATE KEY UPDATE` that sets the value to the
  new token **only if** the current value is `'0'` **or** the stored
  `acquired_at` is older than the TTL (stale). MySQL serializes concurrent
  writers on the `option_name` unique key, so exactly one concurrent acquirer
  wins. `[RECOMMENDATION]`

```php
// Pseudocode — implementation detail, not to be committed in this task.
function torob_scraper_acquire_exec_lock( $ttl = 600 ) {
    global $wpdb;
    $token        = wp_generate_password( 24, false, false ) . '|' . time();
    $stale_before = time() - $ttl;
    // Atomic conditional write: prevents the race (at most one writer wins).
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
        'torob_scraper_exec_lock', $token, $stale_before, $token
    ) );
    // Ownership is confirmed by a token read-back, NOT by affected rows
    // (affected rows is unreliable under CLIENT_FOUND_ROWS).
    $stored = $wpdb->get_var( $wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
        'torob_scraper_exec_lock'
    ) );
    return ( $token === $stored ) ? $token : false;
}

function torob_scraper_release_exec_lock( $token ) {
    global $wpdb;
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = '0'
         WHERE option_name = %s AND option_value = %s",
        'torob_scraper_exec_lock', $token
    ) );
}
```

**Schema note:** `wp_options` has exactly four columns — `option_id`,
`option_name`, `option_value`, `autoload`. There is **no** `option_modified`
column, so the acquire timestamp is embedded in `option_value` itself
(`{token}|{acquired_at}`) and read back with `SUBSTRING_INDEX(…, '|', -1)`.

**Ownership is confirmed by a token read-back, not by affected rows.** The
atomic conditional write's job is to **prevent the race** — MySQL serializes
concurrent writers on the `option_name` unique key, so at most one of them can
set the value to its own token. But the affected-rows return value of
`$wpdb->query()` is **not** a reliable ownership signal: under the
`CLIENT_FOUND_ROWS` flag it reports matched rows rather than changed rows, so a
`1`/`2` reading cannot be trusted as proof of ownership across all MySQL client
configurations. Ownership is therefore confirmed by a **separate read-back**:
after the write, the lock value is read with an independent `SELECT` and compared
to the requester's token. Only an **exact match** confirms ownership; a mismatch,
or a failed/ambiguous read-back, means the requester does **not** own the lock
and must treat the acquire as failed. Release still matches the full token, so a
process can never release a lock it does not own.

**Why this is race-free and stale-safe:**
- **Atomicity (race prevention):** the acquire is a single statement; the
  `option_name` unique key forces row-level serialization of concurrent
  acquirers. No read-then-write gap. This is what prevents two acquirers from
  both winning.
- **Ownership (token read-back):** after the atomic write, the lock value is
  read back and compared to the requester's token; only an exact match confirms
  ownership. This makes ownership independent of the affected-rows return value
  (which is unreliable under `CLIENT_FOUND_ROWS`).
- **Stale recovery:** the `IF(… < stale_before …)` clause lets a new acquirer
  take over a lock whose `acquired_at` is older than the TTL — no manual
  "is it stale?" read needed.
- **Safe release:** release matches on the full token, so a process never
  releases a lock it does not own (protects against releasing a lock that was
  already stolen after expiry).
- **Cache neutrality:** the lock is read/written only via `$wpdb`, never via
  `get_option()`/`update_option()`, so options-cache staleness cannot affect it.
  `autoload='no'` keeps it out of the per-request options preload.

**TTL choice:** the lock is held for **one batch only** (released before the
continuation is scheduled, §5). Worst-case batch time =
`BATCH_SIZE × 15s × N_active_services`. For `BATCH_SIZE=10`, `N=2` that is
≈ 300s. A **TTL of 600s (10 min)** comfortably exceeds that while still
auto-recovering a crashed holder within 10 minutes. `[RECOMMENDATION]`
### 4.3 Deferral (defer, don't skip)

When a callback cannot acquire the lock it must **reschedule itself**, not drop
the work. Use a **dedicated deferral hook** per executor so deferrals are
deduplicable and do not collide with the recurring schedule:

| Executor | Work hook (recurring) | Continuation hook (single) | Deferral hook (single) |
|----------|-----------------------|----------------------------|------------------------|
| Daily | `torob_scraper_cron_event` | `torob_scraper_daily_cont` | `torob_scraper_daily_defer` |
| Custom job `{id}` | `torob_scraper_run_job_{id}` | `torob_scraper_job_cont_{id}` | `torob_scraper_job_defer_{id}` |

- **Continuation hook:** the next batch of an in-progress run is scheduled on a
  **dedicated continuation hook**, distinct from the recurring work hook.
  `wp_schedule_single_event()` treats a new event as a **duplicate** (silently
  dropping it and returning `false`) if an event with the **same hook and same
  args** is already scheduled within a **10-minute window** — not merely at the
  same timestamp. Different hooks never collide regardless of timing, so a
  dedicated continuation hook keeps the continuation unambiguous against the
  recurring work hook. `[RECOMMENDATION]`
- **Continuation scheduling is deduped and return-checked:** before scheduling
  the next continuation, the runner checks `wp_next_scheduled( $cont_hook,
  $cont_args )`. If a continuation is already pending, it does **not** schedule
  another (avoids the 10-minute-window drop; guarantees at most one pending
  continuation per executor). If none is pending, it calls
  `wp_schedule_single_event( time() + CONT_DELAY, $cont_hook, $cont_args, true )`
  — the 4th argument `$wp_error = true` makes failures return a `WP_Error` with a
  specific code instead of a bare `false` — and **branches on the result**:
  - `true` → scheduled; the chain continues normally.
  - `WP_Error` with code `duplicate_event` → a same-hook + same-args
    event already exists within the 10-minute window. The runner then confirms
    via `wp_next_scheduled( $cont_hook, $cont_args )` that a continuation is
    actually pending; **only if confirmed** does it accept that the existing
    event will continue the run. If not confirmed, it is treated as a scheduling
    failure (below).
  - Any other `WP_Error` (e.g. `could_not_set`, `invalid_timestamp`) → the
    continuation was **not** scheduled; this is a **scheduling failure** and is
    never assumed to be a pending continuation. The transient still holds the
    `remaining` state, so the next recurring dispatch resumes the run (existing
    recovery path).
  `[RECOMMENDATION]`
- Deferral callback simply re-dispatches the work hook:
  `do_action( $work_hook )`. Registered on `init` alongside the work callback.
- **Dedup:** before scheduling, `if ( ! wp_next_scheduled( $defer_hook ) )` then
  `wp_schedule_single_event( time() + DEFER_DELAY, $defer_hook )`. Because the
  deferral hook is distinct from the recurring work hook, `wp_next_scheduled()`
  reliably reports a pending deferral. `[RECOMMENDATION]`
- **DEFER_DELAY:** `5 * MINUTE_IN_SECONDS`. Long enough for the current holder to
  finish a batch and release; short enough that a deferred run is not lost for
  long.
- **Re-entrancy:** when the deferral fires it re-enters the same callback, which
  re-attempts the lock. If still held, it defers again (one pending deferral at a
  time, so no unbounded chain).

### 4.4 Why this satisfies each owner requirement (B)

| Requirement | How it is met |
|-------------|---------------|
| No concurrent daily/custom execution | Single shared lock around the execution section. |
| Safe simultaneous scheduling/dispatch | Atomic acquire; only one winner; losers defer. |
| Daily defers (not skips) when a custom job is active | Daily callback defers via `torob_scraper_daily_defer`. |
| Custom job blocked while daily is active | Custom callback fails acquire, defers via `torob_scraper_job_defer_{id}`. |
| Stale locks / interrupted runs / expiry | TTL in the acquire `IF`; token-matched release. |
| Don't change custom schedules | Recurring `torob_custom_{id}` events untouched; deferral is a separate single event. |
| Avoid duplicate execution on multi-dispatch | Second dispatch finds the lock held, defers (deduped). |
| No duplicate continuation chains | Continuation uses a dedicated hook; `wp_next_scheduled()` pre-check + return-value handling of `wp_schedule_single_event()` (10-min duplicate window); a recurring dispatch no-ops while a run is in progress (transient present and continuation confirmed). |
| Atomic, not ordinary transients | Single-statement conditional write on `wp_options`. |

### 4.5 Deadlock / lost-job / delay analysis

- **Deadlock:** none. There is exactly **one** lock and it is never held while
  waiting for another resource. A holder always releases after one batch (or the
  TTL expires). No lock ordering, no nested acquisition.
- **Lost jobs:** none. A blocked run is always rescheduled as a deferral; a
  crashed holder is recovered by the TTL; a deferral that finds the job deleted/
  disabled no-ops cleanly (section 7).
- **No duplicate continuation chains:** the continuation is scheduled on a
  dedicated hook (different hooks never collide in `wp_schedule_single_event()`),
  and a recurring dispatch that finds a run already in progress no-ops instead of
  forking a second chain **only when** the continuation transient exists and is
  fresh **and** `wp_next_scheduled( $cont_hook, $cont_args )` confirms the
  continuation is actually scheduled; if no continuation is confirmed, the
  recurring dispatch resumes the run from the transient's `remaining` state under
  the shared lock (section 5.4). The
  runner pre-checks `wp_next_scheduled( $cont_hook, $cont_args )` and calls
  `wp_schedule_single_event( …, true )`, branching on the result: a
  `WP_Error` `duplicate_event` is accepted as "a continuation is already
  pending" **only after** confirming via `wp_next_scheduled( $cont_hook,
  $cont_args )`; any other `WP_Error` is a scheduling failure, never assumed to
  be a pending continuation. This keeps at most one pending continuation per
  executor and never silently treats a failure as success. The transient is the
  per-executor reservation: its presence means "a run owns this executor."
  `[RECOMMENDATION]`
- **Unnecessary delay:** the critical section is one batch (seconds to ~5 min in
  the worst case), not a whole list. Deferral delay is a fixed 5 min and only
  applies under contention. Normal (uncontended) runs are unaffected.
- **Known trade-off (flagged):** a deferred custom job may also still fire on its
  next recurring slot, so a contended job can run twice (deferral + recurring).
  Both runs are serialized by the lock and idempotent, so this is a minor
  efficiency cost, not a correctness issue. See section 10 (owner decision D2).


## 5. Batch/Continuation Design

### 5.1 Why batching is required

`torob_scraper_check_prices_for_ids()` and `torob_scraper_apply_prices_for_ids()`
loop over **all** IDs in one request (P-12). For a large list the check path can
exceed PHP `max_execution_time` or the host's request limit, killing the run
mid-list with no record of progress. Bounding each request to a fixed number of
products and rescheduling the remainder makes every run survivable. `[VERIFIED]`

### 5.2 Core idea: bounded batch + single-event continuation

The check path **already persists incrementally** — each product's
`_torob_scraper_cheapest_price` is written immediately after its fetch
(`functions-cron.php:227`). That makes the work naturally resumable: if a run
stops after 5 of 100 products, those 5 are durable and the remaining 95 can be
continued without re-checking them. `[VERIFIED]`

The design adds a **continuation state** that records the not-yet-processed IDs,
and a **continuation single event** that processes the next batch.

### 5.3 Continuation state

- **Storage:** a transient per executor (auto-expires, no schema change):
  - Custom job: `torob_scraper_batch_{job_id}`
  - Daily: `torob_scraper_batch_daily`
- **Shape:** `['remaining' => int[] (product IDs), 'action' => 'check'|'apply'|'check_apply', 'started' => int (ts)]`.
- **TTL:** `HOUR_IN_SECONDS`. If a continuation is not resumed within an hour the
  transient expires; the next scheduled run then starts fresh (safe, idempotent).
- **Cleanup:** `delete_transient()` when `remaining` becomes empty.

### 5.4 Unified callback flow (daily and custom jobs share this)

```
on work-hook fire (source = 'recurring' | 'continuation' | 'deferral'):
  1. token = acquire_exec_lock(TTL)
  2. if !token: schedule_defer(); return            // blocked by another run
  3. state = get_transient(batch_key)
     if state && state.started within TTL:
         // A run is in progress (transient present and fresh). The transient
         // alone does NOT prove a continuation is queued — confirm it.
         if source == 'recurring' && wp_next_scheduled(cont_hook, cont_args):
             release_exec_lock(token); return   // continuation confirmed; it owns the run
         // Otherwise (recurring with no confirmed continuation, or a
         // continuation/deferral dispatch): resume from the transient.
         ids   = state.remaining
         action = state.action
     else:
         ids   = full_id_set()      // from scrap lists (job) or all linked products (daily)
         action = job.action_type   // or 'check' for daily (see 6.2)
         delete_transient(batch_key)
  4. [batch, remaining] = array_split(ids, BATCH_SIZE)
  5. run_action(action, batch)        // see 5.5 for check_apply ordering
  6. if remaining:
         set_transient(batch_key, {remaining, action, started}, HOUR_IN_SECONDS)
         if !wp_next_scheduled(cont_hook, cont_args):   // dedup: at most one pending
             res = schedule_single_event(time()+CONT_DELAY, cont_hook, cont_args, true)
             // res==true: scheduled; chain continues.
             // res is WP_Error 'duplicate_event': confirm via
             //   wp_next_scheduled(cont_hook, cont_args); only if confirmed does
             //   the existing event continue the run; else treat as failure.
             // res is any other WP_Error: scheduling FAILED; never assume a
             //   pending continuation. Transient still holds `remaining`, so the
             //   next recurring dispatch resumes the run.
     else:
         delete_transient(batch_key)
         mark_last_run()
  7. release_exec_lock(token)
```

Notes:
- The lock is **released at step 7**, i.e. after one batch, before the
  continuation fires. So the lock is never held across batches. `[RECOMMENDATION]`
- The continuation is scheduled on a **dedicated continuation hook** (not the
  recurring work hook). Different hooks never collide in `wp_schedule_single_event()`
  regardless of timing, so a recurring dispatch can never be confused with a
  continuation or consume the same continuation state twice. `[RECOMMENDATION]`
- **10-minute duplicate window + return-value handling:** `wp_schedule_single_event()`
  drops a new event if a same-hook + same-args event is already scheduled within
  10 minutes. The runner calls it with `$wp_error = true` and branches on the
  result: `true` = scheduled; `WP_Error` `duplicate_event` = a duplicate
  was detected, so it confirms via `wp_next_scheduled( cont_hook, cont_args )`
  that a continuation is actually pending and **only then** accepts that the
  existing event continues the run; any other `WP_Error` (e.g. `could_not_set`)
  = a **scheduling failure** that is never assumed to be a pending continuation
  (the transient still holds `remaining`, so the next recurring dispatch resumes
  the run). This guarantees at most one pending continuation per executor and
  never silently treats a failure as success. `[RECOMMENDATION]`
- **Reservation (refined):** when a recurring dispatch fires while a run is in
  progress (transient present and fresh), the transient **alone does not prove**
  a continuation is queued. The dispatch confirms via
  `wp_next_scheduled( cont_hook, cont_args )`:
  - **Continuation confirmed** → the recurring dispatch **no-ops** (step 3); the
    continuation chain owns the run. This guarantees at most one continuation
    chain per executor and prevents the recurring event from forking a second
    chain.
  - **No continuation confirmed** (its registration failed, or it already fired
    and was lost) → the recurring dispatch **resumes the run from the
    transient's `remaining`** (step 3) instead of no-op'ing. This is what makes
    a failed continuation registration recoverable: the run is not stuck until
    the transient expires.
  The check and the resume both happen **under the shared lock** (step 3 is
  after the acquire in steps 1–2), so two dispatches can never consume the same
  state simultaneously. `[RECOMMENDATION]`
- **Recovery scenarios (continuation registration outcome):** the design must
  handle every outcome of the continuation `wp_schedule_single_event()` call:
  - **A. Scheduled successfully** (`true`): the next recurring dispatch confirms
    the pending continuation via `wp_next_scheduled()` and no-ops; no second
    chain is forked.
  - **B. `duplicate_event`**: a same-hook + same-args event already exists within
    the 10-minute window. The runner confirms via `wp_next_scheduled()` that a
    continuation is actually pending; **only if confirmed** is it treated as
    pending. If not confirmed, it is a scheduling failure (case C).
  - **C. `could_not_set` or any other real error**: the continuation was **not**
    scheduled. The transient still holds `remaining`; the **next recurring
    dispatch resumes the run** from the transient (no confirmed continuation →
    resume, per the refined step 3). No product is dropped.
  - **D. Two dispatches recover the same state simultaneously**: the shared lock
    serializes them; only one processes the state at a time, so there is no
    parallel execution or double consumption.
  In no case is a scheduling failure silently treated as success. `[RECOMMENDATION]`
- **Recovery semantics (at-least-once, not exactly-once):** the continuation
  state is saved **after** each batch completes. If a run is interrupted
  mid-batch, the transient still holds the pre-batch `remaining`, so the
  interrupted batch is **re-processed** on resume (up to `BATCH_SIZE` products
  re-fetched). No product is ever **skipped**. Because check and apply are
  idempotent, re-processing is safe. This is a **safe retry** guarantee
  (at-least-once), **not** an exactly-once guarantee. Per-product "processed"
  markers are deliberately **not** added: they would be an unnecessary
  per-product database write for a benefit (exactly-once) that the idempotent
  check/apply operations already make unnecessary. `[RECOMMENDATION]`

### 5.5 Preserving check-before-apply for `check_apply`

The current `check_apply` checks the whole set, then applies the whole set, so
apply always reads prices that were just checked. Batching must keep that
guarantee **per batch**:

- For a `check_apply` batch, run `run_action` as:
  `torob_scraper_check_prices_for_ids($batch)` **then**
  `torob_scraper_apply_prices_for_ids($batch)` — **no `sleep()`** (H-03 removed).
- Because each batch is a disjoint set of products, applying batch *n* before
  checking batch *n+1* does not change any product's result: batch *n*'s apply
  reads only batch *n*'s freshly checked prices. The global "check before apply"
  invariant is preserved per product. `[RECOMMENDATION]`
- `check`-only and `apply`-only jobs run the single corresponding function on the
  batch.

### 5.6 Batch size evaluation (the "10" question)

The architecture plan suggested `BATCH_SIZE = 10`. Against the source:

- The binding cost is the **check** path: `15s` timeout per service with failover
  across `N` active services (`scraper.php:42-90`). `[VERIFIED]`
- Worst-case batch wall time = `BATCH_SIZE × 15s × N`.
  - `BATCH_SIZE=10, N=1` → up to 150s.
  - `BATCH_SIZE=10, N=2` → up to 300s.
- Typical (healthy proxy) per-product time is ~1–5s, so a batch of 10 is ~10–50s,
  normally within a 60s PHP limit.

**Conclusion:** `10` is a reasonable **default** for the common single-service,
healthy-proxy case, but it is **not safe as a hard constant** for multi-service
failover or slow hosts, where the worst case can exceed typical PHP limits.
`[RECOMMENDATION]` Expose it as a named constant `TOROB_SCRAPER_BATCH_SIZE`
(default `10`) so it can be lowered (e.g. to `5` or `3`) on hosts with multiple
active services or a low `max_execution_time`, without code changes. The apply
path is HTTP-free, so the same size is conservative-but-safe for it.

### 5.7 Continuation vs deferral delay

- **CONT_DELAY** (next batch of the *same* run): `10s`. The lock was just
  released, so the continuation usually proceeds immediately; the 10s is a small
  breather for the proxy, not a synchronization sleep.
- **DEFER_DELAY** (a *different* run waiting on the lock): `5 min` (section 4.3).
- Neither uses `sleep()`; both are non-blocking scheduled gaps between requests,
  which is the correct replacement for the current `sleep(10)`. `[RECOMMENDATION]`
## 6. Recommended Handling of `sleep(10)` and P-13

### 6.1 H-03 — remove `sleep(10)`

- **Location:** `torob-scraper.php:122`, between the check and apply calls in the
  `check_apply` branch. `[VERIFIED]`
- **Why it is wrong:** it is a blocking `sleep()` used as a synchronization
  mechanism inside a single cron request. It adds 10s of dead time to every
  `check_apply` run, holds the (new) execution lock for an extra 10s, and buys
  nothing — the apply reads `_torob_scraper_cheapest_price` that the check just
  wrote in the **same process**, so no inter-process delay is needed.
- **Action:** delete the `sleep(10);` line. The check→apply ordering is preserved
  by the per-batch sequencing in section 5.5. No replacement delay is required
  within a batch. `[RECOMMENDATION]`

### 6.2 P-13 — `torob_scraper_run_auto_update()`

**Reference trace (all of them):** `[VERIFIED]`
- Defined: `includes/updater.php:10-28`.
- Loaded: `require_once` at `torob-scraper.php:19`.
- **Hooked:** none. No `add_action`/`add_filter` references it.
- **Called:** none. No other function calls it.
- **Conclusion:** it is **dead code** — defined and loaded, but never invoked.
  This is the direct cause of H-01 (the daily event has no callback).

**What it does:** `get_posts( product, publish, -1 )`, and for every product with
a `_torob_scraper_link`, fetches the price and writes
`_torob_scraper_cheapest_price`. It is a **check-all-linked-products** operation
(check only, no apply). `[VERIFIED]`

**Reuse vs separate callback — recommendation: reuse it, refactored to be bounded.**

- The dashboard "daily update" is an intended product feature (owner req. A) and
  must stay functional. Its natural, already-implemented meaning is
  "check every linked product once a day" — exactly what
  `torob_scraper_run_auto_update()` does. Writing a separate callback would
  duplicate that logic.
- Therefore: **connect the daily event to it** via
  `add_action( 'torob_scraper_cron_event', 'torob_scraper_run_auto_update' )`,
  and **refactor the function body** to the bounded batch + continuation + lock
  flow of section 5 (its `full_id_set()` = all published products with a link;
  its `action` = `check`).
- This keeps the function (owner: "do not delete it"), preserves its purpose, and
  makes it safe. The unbounded `foreach` and the direct
  `torob_scraper_get_price()` loop are replaced by the shared batch runner.
- **Not recommended:** leaving it unused (perpetuates H-01) or deleting it
  (out of scope + owner forbids). `[RECOMMENDATION]`

**Daily action type:** the daily run performs **check only** (matching
`run_auto_update`'s existing behavior). It does **not** auto-apply prices. This
preserves the current intended semantics of the daily feature and avoids an
unrequested behavior change. If the owner later wants daily auto-apply, that is a
separate decision (section 10, D3). `[RECOMMENDATION]`
## 7. Failure/Recovery Considerations

| Failure | Detection | Recovery | Outcome |
|---------|-----------|----------|---------|
| **Crash while holding lock** (fatal error, restart) | Lock `acquired_at` older than TTL | Next acquire's `IF(… < stale_before …)` takes over the stale lock | No permanent block; max wait = TTL (10 min). |
| **Interrupted mid-batch** (PHP timeout) | Continuation transient still present with pre-batch `remaining` | Next continuation fire resumes from `remaining`; the interrupted batch is re-processed | No skipped IDs; up to `BATCH_SIZE` products in the interrupted batch may be re-fetched (safe, idempotent). At-least-once, not exactly-once. |
| **Continuation transient expires** (idle > 1h) | `get_transient` returns false / `started` stale | Run starts fresh from `full_id_set()` | Safe (idempotent); re-checks the whole set once. |
| **Duplicate dispatch** (two requests, same due event) | Second acquire returns `false` (lock held) | Second run defers via its deferral hook (deduped) | Only one run executes; the other retries later. |
| **Job deleted/disabled while a deferral/continuation is pending** | Callback re-reads `torob_scraper_cron_jobs`; job absent or `active=false` | No-op: delete any batch transient, do not reschedule, return | No orphaned work; no error. |
| **Scrap list deleted** (job references missing list) | `get_post_meta` on missing list returns empty | `full_id_set()` yields fewer/zero IDs; empty set completes immediately | Graceful; matches current behavior. |
| **Proxy down for a whole batch** | `torob_scraper_get_price` returns `false` per product | Those products simply get no new `cheapest_price`; batch still advances; continuation proceeds | No crash; failed products retried on the next scheduled run. |
| **Lock option missing** (e.g. upgrade without re-activation) | Acquire `INSERT` path | `INSERT … ON DUPLICATE KEY UPDATE` creates the row on first acquire | Self-healing; no manual seed required at runtime. |

**Idempotency note:** both check and apply are safe to re-run. Check overwrites
`_torob_scraper_cheapest_price` with the latest fetched price; apply recomputes
from current meta. Therefore every recovery path above (fresh restart, double
run, retry) converges to the correct state without manual intervention.
`[RECOMMENDATION]`

**Cleanup on deactivation:** the existing deactivation hook clears only
`torob_scraper_cron_event`. It should also (a) clear all
`torob_scraper_run_job_{id}`, `torob_scraper_job_cont_{id}`,
`torob_scraper_job_defer_{id}`, `torob_scraper_daily_cont`, and
`torob_scraper_daily_defer` events, and (b) delete any `torob_scraper_batch_*`
transients and reset `torob_scraper_exec_lock` to `'0'`. This is a small addition
to the existing `register_deactivation_hook` and prevents orphaned events/locks
after deactivation. `[RECOMMENDATION]` (Related to known H-06; included here
because the new deferral/continuation events make it more important.)
## 8. Exact Files and Functions Expected to Change

All changes are confined to the plugin directory. No WordPress core, no new
plugins, no new tables. `[RECOMMENDATION]`

| File | Function / location | Change |
|------|---------------------|--------|
| `includes/cron-coordinator.php` **(new)** | `torob_scraper_acquire_exec_lock( $ttl )` | New. Atomic acquire (section 4.2). |
| | `torob_scraper_release_exec_lock( $token )` | New. Token-matched release. |
| | `torob_scraper_schedule_defer( $work_hook, $defer_hook )` | New. Deduped deferral single event. |
| | `torob_scraper_run_batch( $ids, $action, $batch_key )` | New. Splits into `BATCH_SIZE`, runs one batch, stores continuation, schedules next step. Shared by daily + custom jobs. |
| | `torob_scraper_full_id_set( $source )` | New. Returns all IDs for a source (scrap lists for a job; all linked products for daily). |
| | Constants `TOROB_SCRAPER_BATCH_SIZE`, `TOROB_SCRAPER_LOCK_TTL`, `TOROB_SCRAPER_CONT_DELAY`, `TOROB_SCRAPER_DEFER_DELAY` | New. Tunable knobs (section 5.6/5.7). |
| `torob-scraper.php` | `require_once` block (line ~15-23) | Add `require_once` for `cron-coordinator.php`. |
| | `init` closure (lines 76-143) | Replace the inline `switch`/`sleep(10)` body with: acquire lock → `torob_scraper_run_batch()` → release. Remove `sleep(10)`. |
| | `init` (new) | Register `add_action('torob_scraper_cron_event', 'torob_scraper_run_auto_update')` (H-01), the deferral callbacks (`torob_scraper_daily_defer`, `torob_scraper_job_defer_{id}`), and the continuation callbacks (`torob_scraper_daily_cont`, `torob_scraper_job_cont_{id}`). |
| | `register_deactivation_hook` (lines 43-45) | Extend to clear job/deferral events, delete batch transients, reset lock (section 7). |
| `includes/updater.php` | `torob_scraper_run_auto_update()` (lines 10-28) | Refactor body to the bounded flow: acquire lock → `torob_scraper_run_batch( all_linked_ids, 'check', 'torob_scraper_batch_daily' )` → release. Keep the function name and its check-all purpose. |
| `includes/functions-cron.php` | `torob_scraper_check_prices_for_ids( $ids )` | **No signature change.** Keep as the per-batch worker (it already persists incrementally). Optionally add an early `in_array` guard parity with apply. Not made unbounded-safe here; bounding is done by the caller. |
| | `torob_scraper_apply_prices_for_ids( $ids )` | **No signature change.** Keep as the per-batch worker. |
| `admin/ajax-handler.php` | `wp_ajax_torob_scraper_toggle_cron_status` (611-665) | **No scheduling change** (owner: don't change schedules). Optionally, on toggle-off, also clear any pending `torob_scraper_job_defer_{id}` and delete `torob_scraper_batch_{id}`. |
| | `wp_ajax_torob_scraper_delete_cron_job` (748-782) | On delete, clear `torob_scraper_job_defer_{id}` and delete `torob_scraper_batch_{id}`. |
| `admin/ajax-handler.php` (bulk) / `includes/meta-box.php` (save) | E5 / E6 | **No change.** Out of the locking boundary (section 4.1, owner req. E). |

**Explicitly NOT changed:** the `cron_schedules` filter, the recurring
`torob_custom_{id}` schedule, the AJAX bulk handler, and the product-save apply
path. `[RECOMMENDATION]`
## 9. Minimal Test Cases Required

These are the minimum cases that must pass before the change is considered done.
They map 1:1 to the owner requirements. (Execution is a separate, authorized
task; this task is design only.)

### Locking / coordination (req. B)

| ID | Case | Expected |
|----|------|----------|
| T1 | Two acquirers call `torob_scraper_acquire_exec_lock()` in the same instant | Exactly one returns a token; the other returns `false`. |
| T2 | Acquire while a fresh lock is held | Returns `false` (no takeover). |
| T3 | Acquire while a **stale** lock (older than TTL) is held | Returns a new token (takeover). |
| T4 | Release with the correct token | Lock value returns to `'0'`. |
| T5 | Release with a **wrong** token | Lock value is unchanged (no foreign release). |
| T6 | Daily event fires while a custom job holds the lock | Daily defers (`torob_scraper_daily_defer` scheduled); no concurrent run. |
| T7 | Custom job fires while daily holds the lock | Job defers (`torob_scraper_job_defer_{id}` scheduled); no concurrent run. |
| T8 | Same due event dispatched from two requests | One run executes; the other defers; no double execution. |
| T9 | Deferral fires after the holder releases | The deferred run acquires the lock and proceeds. |
| T10 | Deferral already pending when another block occurs | Only one deferral event exists (dedup). |
| T27 | Acquire where the read-back `SELECT` fails or returns an ambiguous value | Ownership is **not** confirmed; the acquirer returns `false` even if the atomic write reported a changed row. |

### Batch / continuation (req. C)

| ID | Case | Expected |
|----|------|----------|
| T11 | List of `N > BATCH_SIZE` products, `check` | **No interruption:** runs in `ceil(N/BATCH_SIZE)` steps; every product checked exactly once (no duplicates, no skips). **With interruption:** the interrupted batch may be re-processed (at-least-once); no product is skipped and the final result is the correct set. The guarantee is **at-least-once, not exactly-once** (see T25). |
| T12 | `check_apply` batch | For each batch, check runs **before** apply; apply reads that batch's fresh prices. |
| T13 | Run interrupted after batch 1 (simulate) | Next fire resumes from `remaining`; batch-1 products not re-fetched. |
| T14 | Continuation transient expires before resume | Next run starts fresh; final state still correct (idempotent). |
| T15 | No `sleep()` on any cron path | `grep` for `sleep(` in cron execution paths returns nothing. |
| T16 | Lock is released after each batch | A second executor can acquire between batches (lock not held across the whole list). |
| T24 | Recurring event fires while a continuation chain is in progress (transient present **and** continuation confirmed via `wp_next_scheduled( cont_hook, cont_args )`) | Recurring dispatch no-ops; no second continuation chain forked; the in-progress chain continues. |
| T25 | Run interrupted mid-batch (simulate) | Resume re-processes the interrupted batch (up to `BATCH_SIZE` re-fetched); no product skipped. At-least-once, not exactly-once. |
| T26 | Continuation schedule returns `WP_Error` `duplicate_event` (same-hook + same-args event within 10 min) | Runner confirms the pending continuation via `wp_next_scheduled( cont_hook, cont_args )`; only if confirmed does the chain continue via the existing event. If not confirmed, or if a different `WP_Error` (e.g. `could_not_set`) is returned, the scheduling is marked as failed (never assumed to be a pending continuation); the transient still holds `remaining`, so the next recurring dispatch resumes the run. |
| T28 | Recurring event fires while a transient is present but **no** continuation is scheduled (continuation registration failed) | Recurring dispatch resumes the run from the transient's `remaining`; no product dropped. (Scenario C.) |
| T29 | Two dispatches (recurring + deferral) fire simultaneously for the same executor with a pending state | Shared lock serializes them; only one processes the state; no parallel execution or double consumption. (Scenario D.) |

### Daily feature / P-13 (req. A, D)

| ID | Case | Expected |
|----|------|----------|
| T17 | `torob_scraper_enable_daily_update` on | `torob_scraper_cron_event` scheduled **and** a callback is registered (H-01 resolved). |
| T18 | Daily event fires | Checks all linked products in bounded batches; writes `_torob_scraper_cheapest_price`; does **not** apply prices. |
| T19 | `torob_scraper_run_auto_update()` still exists and is the daily callback | Function present; hooked to the daily event; body is bounded. |

### Regression / safety

| ID | Case | Expected |
|----|------|----------|
| T20 | Existing custom job schedule (`torob_custom_{id}`) | Interval and next-run time unchanged by the new code. |
| T21 | Job deleted while a deferral/continuation is pending | Pending events no-op cleanly; no error; transients cleaned. |
| T22 | Deactivation | All job/deferral events cleared; batch transients deleted; lock reset to `'0'`. |
| T23 | AJAX bulk (E5) and product save (E6) | Behavior unchanged (no lock added); still work as before. |
## 10. Owner Decisions (Resolved)

The following decisions were raised during the design and have since been
resolved by the owner. They are recorded here for traceability; they are **not**
open items. Everything else in this document is a source-grounded
recommendation.

| ID | Decision | Owner decision | Status |
|----|----------|----------------|--------|
| **D1** | **Daily run action type** | Daily is **check-only**; it does **not** apply prices. | **ACCEPTED** |
| **D2** | **Deferral + recurring double-run trade-off** | The trade-off is **accepted** (a contended job may run twice; both runs are serialized by the lock and idempotent). | **ACCEPTED** |
| **D3** | **Lock TTL and batch size defaults** | Initial values **accepted**: `BATCH_SIZE = 10`, `TTL = 600s`. | **PROVISIONALLY ACCEPTED** |
| **D4** | **Scope of the deactivation cleanup** | **Full cleanup** is confirmed (clear all job/deferral/continuation events + delete batch transients + reset lock). | **ACCEPTED** |

### D3 — validation limitation (reconcile before operational deployment)

The D3 values are **provisional**. Before the implementation is deployed
operationally, `TTL` and `BATCH_SIZE` must be reconciled against the real
production host, because:

- The production server's actual `max_execution_time` has **not** been verified.
- The number of active proxy/crawl services in the production environment has
  **not** been verified.

Therefore the values must be tuned to the real server constraints at
implementation time and before operational deployment. **No production check is
performed as part of this design task.**

### Explicitly out of scope (not decisions, just boundaries)

- **SV-001 (cron vs AJAX concurrency):** the minimum locking boundary is the
  **cron execution section only** (req. E). The AJAX bulk handler (E5) and
  product-save path (E6) use inline logic, are user-initiated, and are **not**
  wrapped in the lock. The residual cron-vs-AJAX race remains the same benign
  last-writer-wins condition already classified in the Tier 2B review; no new
  lock is added to AJAX handlers.
- **`suggested > current_regular_price` never-decrease guard:** a separate
  business-logic task (Tier 2B remediation step 5), not part of this design.
- **H-05 (cron callbacks registered on every request):** noted in section 2.4 but
  not changed here; it is a performance item, not a reliability blocker for this
  scope.

## Verification Status

| Item | Status |
|------|--------|
| Source facts in sections 1–3, 6.1, 6.2 (reference trace) | **Verified** against current source at cited file:line. |
| Lock primitive, deferral, batch/continuation, file/function list, test cases | **Recommended** (design; not yet implemented). |
| WP-Cron multi-dispatch behavior (C2) | **Assumption** (standard WP-Cron; not plugin-specific, not live-verified). |
| Production host `max_execution_time`, active-service count (D3) | **Not verified** in this workspace. |

No source code was modified. No commit or push was performed. No production,
admin, database, runtime, or Novamira operations were executed. No cron jobs were
run. Log file contents were not inspected. The two untracked `docs/reference/*.zip`
files were not touched.
