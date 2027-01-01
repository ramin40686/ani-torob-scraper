# Phase 4 Tier 2-B1 — Corrections A, B, C

**Date:** 2026-12-31
**Branch:** `chore/technical-audit-roadmap`
**Status:** Implemented + Tested (mock-based)

## 1. Corrections Implemented

### Correction A — Deferral/Continuation Conflict

**Problem:** A deferral could fire and start a fresh run even when a continuation chain was already in progress, creating a parallel execution chain.

**Fix:**
- `torob_scraper_schedule_defer()` now accepts `$cont_hook` and returns early if a continuation is already scheduled.
- `torob_scraper_handle_cron_dispatch()` only schedules a deferral when `$has_valid_state && ! wp_next_scheduled($cont_hook)`.
- Continuation/deferral dispatch without a valid transient is a no-op (only `'recurring'` may start a fresh run).
- Deferral callbacks in `torob-scraper.php` now dispatch with source `'deferral'` directly to the coordinator (no longer re-fire the work hook).

**Key invariant:** `'deferral'` source can only resume from a valid transient; it can never construct a full ID set.

### Correction B — Lock Renewal During Batch

**Problem:** The lock TTL (600s) could expire during a long batch, allowing another process to steal the lock and run concurrently.

**Fix:**
- New `torob_scraper_renew_exec_lock($token)` — atomic conditional UPDATE + token read-back.
- `torob_scraper_run_action()` iterates products one-by-one and renews the lock after each.
- `torob_scraper_run_batch()` passes/returns the token; if renewal fails (lock stolen), the batch stops and no continuation is scheduled.
- Lock TTL remains 600s (sufficient for single-product worst case: 15s × N_services ≤ 75s for N=5).

**Token format:** `random|timestamp`. Renewal updates only the timestamp, preserving the random part (ownership identity).

### Correction C — Post-Lock Job Re-Check

**Problem:** A job could be disabled or deleted between the initial check (before lock) and the actual worker execution, causing unnecessary work.

**Fix:**
- Step 2.5 added: after lock acquisition, re-read `torob_scraper_cron_jobs` and verify the job is still present and active.
- If disabled/deleted: transient deleted, hooks cleared, lock released, no worker execution.

## 2. Files Modified

| File | Change |
|------|--------|
| `plugin/Ani-torob-scraper/includes/cron-coordinator.php` | New file. All three corrections implemented. |
| `plugin/Ani-torob-scraper/torob-scraper.php` | Deferral callbacks now call coordinator directly with `'deferral'` source. |
| `plugin/Ani-torob-scraper/includes/updater.php` | `torob_scraper_run_auto_update()` delegates to `torob_scraper_handle_cron_dispatch(null, 'recurring')`. |

## 3. Test Results

**Method:** Mock-based PHP test script (`/tmp/torob-cron-coordinator-test.php`). Simulated `wp_options` table, transients, cron scheduler, and product functions. **NOT a real WordPress test. NOT a real concurrency test.**

**Execution:** `php /tmp/torob-cron-coordinator-test.php`

| # | Test Name | Result |
|---|-----------|--------|
| 1 | Deferral in presence of valid Continuation | ✅ PASS (2 assertions) |
| 2 | Deferral after last batch (transient gone) | ✅ PASS (2 assertions) |
| 3 | Continuation after job completed (transient gone) | ✅ PASS (2 assertions) |
| 4 | No restart by Deferral/Continuation without State | ✅ PASS (2 assertions) |
| 5 | No Lock renewal with wrong Token | ✅ PASS (3 assertions) |
| 6 | No release of Lock belonging to another process | ✅ PASS (3 assertions) |
| 7 | Lock renewal before expiry (correct token) | ✅ PASS (4 assertions) |
| 8 | Prolonged batch — lock stolen mid-batch | ✅ PASS (2 assertions) |
| 9 | Job disabled between initial check and Lock acquisition | ✅ PASS (3 assertions) |
| 10 | Job deleted before Worker runs | ✅ PASS (2 assertions) |

**Total: 25 passed, 0 failed.**

## 4. Code-Inspection-Only Verifications

| Item | Evidence |
|------|----------|
| `php -l` passes on all 3 modified files | `[STATIC CODE EVIDENCE]` |
| No external call sites of `torob_scraper_run_action()` or `torob_scraper_run_batch()` | Grep: only called within `cron-coordinator.php` |
| `updater.php` calls `torob_scraper_handle_cron_dispatch(null, 'recurring')` correctly | Signature unchanged |
| All 6 call sites of `torob_scraper_handle_cron_dispatch()` use correct source strings | `recurring`, `continuation`, `deferral` |
| `register_deactivation_hook` clears all cont/defer hooks + resets lock | Verified in `torob-scraper.php` lines 44-72 |

## 5. Git State

```
Branch: chore/technical-audit-roadmap
Modified (uncommitted):
  M plugin/Ani-torob-scraper/admin/ajax-handler.php
  M plugin/Ani-torob-scraper/includes/updater.php
  M plugin/Ani-torob-scraper/torob-scraper.php
Untracked:
  ?? plugin/Ani-torob-scraper/includes/cron-coordinator.php
```

**No commit made.** Awaiting owner authorization.
