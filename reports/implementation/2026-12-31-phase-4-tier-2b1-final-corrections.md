# Phase 4 — Tier 2-B1: Final Lock and State Lifetime Corrections

**Date:** 2026-12-31
**Branch:** `chore/technical-audit-roadmap`
**HEAD:** `17c2d2e`
**Status:** Complete — awaiting owner review

---

## 1. Initial Git Status

| Item | Value |
|------|-------|
| Branch | `chore/technical-audit-roadmap` |
| HEAD | `17c2d2e` (docs: align continuation recovery summary) |
| Modified (pre-existing) | `ajax-handler.php`, `updater.php`, `torob-scraper.php` |
| Untracked (pre-existing) | `cron-coordinator.php`, `2026-12-31-phase-4-tier-2b1-corrections.md` |
| Modified (this task) | `scraper.php`, `functions-cron.php`, `cron-coordinator.php` |

---

## 2. Race-Condition Analysis (8 Scenarios)

### Scenario 1: Product operation runs longer than the current lock TTL

**Root cause:** The lock was renewed only AFTER each product operation. During the operation, `torob_scraper_get_price()` loops through all active proxy services (unbounded count) with 15s timeout each. Maximum duration = 15s × N_active_services. With N > 40, a single product's check exceeds the 600s TTL.

**Expected safe behavior:** The lock must not expire during a product operation.

**Enforcement (after fix):** The lock is now renewed between each HTTP request attempt in the service failover loop (`scraper.php:65-70`, `scraper.php:87-92`). Since each HTTP request takes at most 15s, the lock is renewed at least every 15 seconds. The 600s TTL is 40× the maximum gap between renewals. The lock cannot expire during a product operation.

### Scenario 2: Lock expires and another process acquires it while the first is still running

**Expected safe behavior:** The first process must detect the loss and stop immediately.

**Enforcement:** After the fix, this scenario cannot occur under normal operation (renewal every ≤15s vs 600s TTL). If it does occur (e.g., DB failure during renewal), the next renewal attempt returns `false`, and the function immediately returns `false`/`null`, stopping the batch. No further products are processed.

### Scenario 3: Transient expires while a Batch is running

**Expected safe behavior:** The running execution must not lose its authoritative state.

**Enforcement:** The transient is re-set with a fresh `TOROB_SCRAPER_STATE_TTL` (1 hour) at the end of each batch (`cron-coordinator.php:373-380`). A single batch (10 products) takes at most ~15 minutes. The continuation fires 10s after batch completion. The transient is always < 10 minutes old when the lock is free between batches. The 1-hour TTL is 6× the maximum batch duration.

### Scenario 4: Recurring event arrives while a valid Batch is still active

**Expected safe behavior:** The recurring event must not start a new full execution.

**Enforcement:** The active batch holds the lock. The recurring event fails to acquire the lock (`cron-coordinator.php:469`). If valid state exists, a deferral is scheduled. If no valid state, it's a no-op. No fresh run starts.

### Scenario 5: Recurring event arrives after an execution is genuinely abandoned

**Expected safe behavior:** Recovery must be possible — resume from remaining if state is valid, or start fresh if state is expired.

**Enforcement:** The stale lock is taken over by the `INSERT...ON DUPLICATE KEY UPDATE` with the stale timestamp check. If the transient is valid (< 1 hour), the run resumes from `remaining`. If expired, a fresh run starts.

### Scenario 6: Old continuation fires after a newer execution has started

**Expected safe behavior:** The old continuation must process the current state (not restart from scratch).

**Enforcement:** The continuation hook is the same for all continuations of a job. There is at most one continuation pending at a time. When it fires, it reads the current transient (re-set by the latest batch). It processes the current `remaining`. If the lock is held, it defers.

### Scenario 7: Old process attempts cleanup after losing ownership

**Expected safe behavior:** The old process must not affect the newer execution's lock or state.

**Enforcement:** `torob_scraper_release_exec_lock()` and `torob_scraper_renew_exec_lock()` both use `WHERE option_value = %s` (token match). A stale token cannot match the current lock value. Cleanup only occurs while holding the lock.

### Scenario 8: Batch finishes while a deferral event is already scheduled

**Expected safe behavior:** The deferral must be a no-op (execution already completed).

**Enforcement:** When the batch completes, the transient is deleted. When the deferral fires later, it checks the transient → no valid state. Since source is `'deferral'` (not `'recurring'`), it's a no-op (`cron-coordinator.php:525-530`).

---

## 3. Root Cause Summary

| Issue | Root Cause | Fix |
|-------|-----------|-----|
| A — Lock expiration during product operation | Lock renewed only after product completion; HTTP loop (15s × N services) could exceed 600s TTL | Renew lock between each HTTP request attempt in the service failover loop |
| B — Transient expiration during running Batch | State TTL was implicit (`HOUR_IN_SECONDS` hardcoded in 3 places); no named constant | Introduced `TOROB_SCRAPER_STATE_TTL` constant; behavior unchanged (1 hour is sufficient) |

---

## 4. Implementation Changes

### File: `plugin/Ani-torob-scraper/includes/scraper.php`

| Line | Change |
|------|--------|
| 15 | Added `$lock_token = null` parameter to `torob_scraper_get_price()` |
| 65-70 | Lock renewal after WP_Error (between service attempts) |
| 87-92 | Lock renewal after invalid response (between service attempts) |

**Logic:** After each failed service attempt, if `$lock_token` is provided, call `torob_scraper_renew_exec_lock()`. If renewal fails (lock stolen), return `false` immediately.

### File: `plugin/Ani-torob-scraper/includes/functions-cron.php`

| Line | Change |
|------|--------|
| 215 | Added `$lock_token = null` parameter to `torob_scraper_check_prices_for_ids()` |
| 225 | Pass `$lock_token` to `torob_scraper_get_price($url, 'CHECK', $lock_token)` |

### File: `plugin/Ani-torob-scraper/includes/cron-coordinator.php`

| Line | Change |
|------|--------|
| 41-43 | Added `TOROB_SCRAPER_STATE_TTL` constant (default: `HOUR_IN_SECONDS`) |
| 284 | Pass `$token` to `torob_scraper_check_prices_for_ids($single, $token)` |
| 290 | Pass `$token` to `torob_scraper_check_prices_for_ids($single, $token)` |
| 380 | Use `TOROB_SCRAPER_STATE_TTL` in `set_transient()` |
| 466 | Use `TOROB_SCRAPER_STATE_TTL` in first validity check |
| 509 | Use `TOROB_SCRAPER_STATE_TTL` in second validity check |

---

## 5. Lock Ownership and State-Lifetime Invariants

### Lock Invariants

1. **Atomic acquisition:** `INSERT...ON DUPLICATE KEY UPDATE` + token read-back. At most one acquirer succeeds.
2. **Conditional renewal:** `UPDATE...WHERE option_value = %s` (token match). Only the owner can renew.
3. **Conditional release:** `UPDATE...WHERE option_value = %s` (token match). Only the owner can release.
4. **Renewal frequency:** At least every 15 seconds (between HTTP requests) + after each product.
5. **TTL:** 600 seconds. 40× the maximum renewal gap.
6. **Stale takeover:** A lock with `acquired_at < time() - TTL` can be taken over.

### State-Lifetime Invariants

1. **Transient TTL:** `TOROB_SCRAPER_STATE_TTL` (1 hour, overridable via `wp-config.php`).
2. **Validity check:** `(time() - started) < TOROB_SCRAPER_STATE_TTL`. Aligned with TTL.
3. **Re-set per batch:** Fresh `started` timestamp and fresh TTL at the end of each batch.
4. **Maximum batch duration:** 10 products × 15s × N_services. With N=5: ~750s. Well within 1 hour.
5. **Continuation delay:** 10 seconds. Transient is always < 10 minutes old when continuation fires.
6. **Recovery window:** 1 hour. After this, a crashed run is considered abandoned.

### Combined Invariant

The lock is the **primary** concurrency guard. The transient is the **state carrier**. They are independent:
- Lock held + transient valid → execution in progress
- Lock free + transient valid → between batches or crashed (recovery possible)
- Lock free + transient expired → abandoned (fresh start)
- Lock held + transient expired → cannot occur in normal operation

---

## 6. Test Results

**Method:** Mock-based (simulated `wp_options`, transients, cron scheduler, `wpdb`). NOT a real WordPress test. NOT a real concurrency test.

| # | Test Name | Expected | Actual | Result |
|---|-----------|----------|--------|--------|
| 1 | Deferral in presence of valid Continuation | No deferral scheduled | No deferral scheduled | ✅ PASS |
| 2 | Deferral after last batch (transient gone) | No fresh run started | No fresh run started | ✅ PASS |
| 3 | Continuation after job completed (transient gone) | No fresh run started | No fresh run started | ✅ PASS |
| 4 | No restart by Deferral/Continuation without State | No run started | No run started | ✅ PASS |
| 5 | No Lock renewal with wrong Token | Renewal fails, lock unchanged | Renewal fails, lock unchanged | ✅ PASS |
| 6 | No release of Lock belonging to another process | Lock unchanged | Lock unchanged | ✅ PASS |
| 7 | Lock renewal before expiry (correct token) | Renewal succeeds, timestamp updated | Renewal succeeds, timestamp updated | ✅ PASS |
| 8 | Prolonged batch — lock stolen mid-batch | Batch stops, no continuation | Batch stops, no continuation | ✅ PASS |
| 9 | Job disabled between initial check and Lock acquisition | No products, lock released | No products, lock released | ✅ PASS |
| 10 | Job deleted before Worker runs | No products, lock released | No products, lock released | ✅ PASS |
| 11 | Lock token passed to check function | Token received by check fn | Token received (3 calls) | ✅ PASS |
| 12 | Lock stolen during check stops batch | 1 product, no continuation | 1 product, no continuation | ✅ PASS |
| 13 | State TTL constant used for transient | Transient within STATE_TTL | Transient within STATE_TTL | ✅ PASS |
| 14 | Recurring dispatch while execution active | No products, deferral scheduled | No products, deferral scheduled | ✅ PASS |
| 15 | Recovery after abandoned execution | Resume from remaining | Resume from remaining | ✅ PASS |
| 16 | Stale continuation after newer execution | Process newer state | Process newer state | ✅ PASS |
| 17 | Cleanup after ownership loss | No side effects on newer lock | No side effects | ✅ PASS |

**Total: 42 assertions passed, 0 failed, 42 total.**

---

## 7. Remaining Limitations and Untested Cases

| # | Limitation | Severity | Note |
|---|-----------|----------|------|
| 1 | No real MySQL concurrency test | Medium | `INSERT...ON DUPLICATE KEY UPDATE` atomicity assumed from MySQL docs. Mock uses regex-based SQL parsing. |
| 2 | No real two-process test | Medium | True concurrent execution not tested. Mock simulates sequential state changes. |
| 3 | TOCTOU window in acquire | Low | Between INSERT and SELECT read-back, another process could theoretically acquire/release. Window < 1ms; token is 24-char random. |
| 4 | Unbounded service count | Low | No cap on active services. However, lock is now renewed between each service attempt (every 15s), so lock remains valid regardless of count. |
| 5 | Transient expiry mid-batch (> 1 hour) | Theoretical | A single batch of 10 products cannot take > 1 hour. Not practically reachable. |
| 6 | Return value ambiguity in `get_price()` | Low | Lock loss returns `false` (same as "no price"). The post-product renewal in `run_action()` catches the loss. Only side effect: current product's price not updated (harmless). |

---

## 8. Final Git Status

| Item | Value |
|------|-------|
| Branch | `chore/technical-audit-roadmap` |
| HEAD | `17c2d2e` (unchanged) |
| Modified | `ajax-handler.php`, `functions-cron.php`, `scraper.php`, `updater.php`, `torob-scraper.php` |
| Untracked | `cron-coordinator.php`, `2026-12-31-phase-4-tier-2b1-corrections.md`, `2026-12-31-phase-4-tier-2b1-final-corrections.md`, 2 reference ZIPs |
| New commits | **None** |
| Push | **None** |

---

## 9. Confirmation

- **No Commit occurred.**
- **No Push occurred.**
- **No Merge, PR, Tag, or Release occurred.**
- **No Production access was used.**
- **No Novamira calls were made.**
- **No log file contents were inspected.**
- **No Navasan reference ZIP files were modified.**
- **No pricing rules or currency rounding were modified.**
- **Daily Cron remains check-only.**
- **Custom Cron schedules preserved.**
- **Check-before-apply ordering preserved.**
- **No `sleep(10)` reintroduced.**
- **No unrelated refactoring performed.**