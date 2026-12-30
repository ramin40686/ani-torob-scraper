# Phase 4 — Tier 2B Reliability Review

**Date:** 2026-12-30
**Branch:** `chore/technical-audit-roadmap`
**Baseline:** `6cd9430`
**Status:** COMPLETE (read-only review — no plugin code modified, no commit, no push)

## Scope & Method

This is a **read-only reliability review** of six previously identified issues in the
`ani-torob-scraper` plugin. For each issue the review records:

- The exact current behavior, with file/line evidence.
- Whether the issue is **obsolete**, **orphaned**, or a **real reliability risk**.
- The practical impact.
- The smallest reliable remediation.
- Whether it should be implemented now or deferred.

Method: static source-code inspection only. No live site access, no log-file inspection,
no code changes. Evidence is labeled `[STATIC CODE EVIDENCE]`.

Source files inspected:

| File | Role |
|------|------|
| `plugin/Ani-torob-scraper/torob-scraper.php` | Cron scheduling, custom job callbacks, `sleep(10)` |
| `plugin/Ani-torob-scraper/includes/updater.php` | `torob_scraper_run_auto_update()` |
| `plugin/Ani-torob-scraper/includes/functions-cron.php` | `torob_scraper_apply_prices_for_ids()`, `torob_scraper_check_prices_for_ids()` |
| `plugin/Ani-torob-scraper/includes/scraper.php` | `torob_scraper_get_price()` |
| `plugin/Ani-torob-scraper/includes/pricing-helpers.php` | `torob_scraper_get_fallback_min_price()` |
| `plugin/Ani-torob-scraper/admin/ajax-handler.php` | All registered `wp_ajax_` handlers |
| `plugin/Ani-torob-scraper/admin/meta-box.php` | Product-edit UI + form-save apply |
| `plugin/Ani-torob-scraper/admin/dashboard-products-table.php` | Products table + bulk buttons |
| `plugin/Ani-torob-scraper/assets/js/admin-scripts.js` | Product-edit + scrap-list JS |
| `plugin/Ani-torob-scraper/assets/js/dashboard.js` | Dashboard bulk-queue JS |

## Summary

| Finding | Severity | Classification | Practical Impact | Smallest Remediation | Now / Defer |
|---------|----------|----------------|------------------|----------------------|-------------|
| H-01 | High | Real risk (dead scheduling) | Daily-update option schedules a daily event that fires into the void — no operation runs | Remove dead legacy scheduling + `updater.php`, or connect to a batched callback | Defer (decision needed) |
| H-02 | High | Mixed: 2 missing functionality, 3 orphaned | 2 rendered product-edit buttons do nothing; 3 dead JS paths | Add 2 handlers; remove 3 orphaned JS paths | Defer (split) |
| H-03 | Medium | Real risk | `sleep(10)` blocks the cron process; combined with per-product HTTP can exceed `max_execution_time` | Remove `sleep(10)` (same-process sequential execution already guarantees meta visibility) | Defer |
| P-12 | Medium | Real risk | Unbounded per-product HTTP loop in cron can be killed mid-run | Bounded batch + single-event continuation with remaining IDs | Defer |
| P-13 | Low | Dead code | `torob_scraper_run_auto_update()` is never hooked — no runtime effect | Remove (tied to H-01); do **not** optimize | Defer |
| SV-001 | Low | Real risk (low likelihood) | AJAX + cron can apply prices to the same product concurrently; last-write-wins | Accept documented race; if a lock is added later, use atomic acquisition + expiry | Defer |

**Cross-cutting finding (policy mismatch, reported not fixed):** No Cron or AJAX
price-application path enforces the owner-confirmed rule *"apply only when
`suggested > current_regular_price` / never decrease the current regular price."*
See the dedicated verification section below.

## H-01 — Legacy Daily Cron Schedules an Ineffective Event

### Current Behavior `[STATIC CODE EVIDENCE]`

The legacy daily-update option schedules a recurring event, but **no callback is
registered** for that event anywhere in the plugin.

**Scheduling (event is created):**

| Location | Code |
|----------|------|
| `torob-scraper.php:48-52` | On `init`, if `torob_scraper_enable_daily_update === 'yes'` and no event exists, `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` |
| `torob-scraper.php:55-61` | On option update, if enabled and no event exists, `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` |
| `torob-scraper.php:43-45` | On `deactivate`, `wp_clear_scheduled_hook('torob_scraper_cron_event')` |

**Callback (event is never handled):**

- A full-plugin search for `add_action('torob_scraper_cron_event'` returns **no results**.
- The only function that could serve as the handler, `torob_scraper_run_auto_update()`
  (`includes/updater.php:10-28`), is **defined but never hooked** to any event.

**Distinction from the active custom cron system:** The custom cron-job system
(`torob-scraper.php:76-141`) registers a *different* hook per job —
`add_action('torob_scraper_run_job_' . $job['id'], ...)` (line 82) — and those
callbacks **are** registered and functional. The legacy `torob_scraper_cron_event`
is a separate, dead hook.

### Classification

**Real reliability risk (dead scheduling).** The option is not obsolete in the UI —
it is still rendered and toggleable — but enabling it produces a scheduled event
with no handler.

### Practical Impact

- An admin who enables "daily update" believes prices will be refreshed daily. In
  reality **nothing happens** — the daily event fires into the void.
- The scheduled event accumulates in the cron queue as a no-op, adding a small
  recurring overhead with zero benefit.
- This is a silent failure: no error, no log, no visible effect.

### Smallest Reliable Remediation

Two options, depending on the owner's intent for the daily-update option:

1. **Remove the dead path (smallest, recommended if the custom cron system is the
   intended mechanism):** Delete the legacy scheduling at `torob-scraper.php:48-61`
   and the deactivation cleanup at `torob-scraper.php:43-45`, and remove
   `includes/updater.php` (and its `require` in the main file). This eliminates the
   misleading option and the no-op event.
2. **Connect it to a batched callback (if the daily-update option must keep working):**
   Add `add_action('torob_scraper_cron_event', 'torob_scraper_run_auto_update')`,
   **but only after** `torob_scraper_run_auto_update()` is made bounded (see P-13),
   otherwise this activates an unbounded all-products loop.

### Implement Now / Defer

**Defer.** This is a decision point for the owner (remove vs. connect). No code
change is made in this review.

## H-02 — Five AJAX Actions Without Server Handlers

### Current Behavior `[STATIC CODE EVIDENCE]`

`admin/ajax-handler.php` registers **14** `wp_ajax_` handlers. Five AJAX action
strings are sent from JavaScript but have **no matching server handler**. When
fired, each returns WordPress's default `0` (not JSON), so the calling JS receives
a falsy/`0` response and the intended operation silently does not happen.

The five actions and their JS call sites:

| # | Action | JS call site |
|---|--------|--------------|
| 1 | `torob_scraper_check_price` | `admin-scripts.js:16` (`.torob-check-price-btn`), `admin-scripts.js:190` (`.torob-check-now`) |
| 2 | `torob_scraper_apply_variation_prices` | `admin-scripts.js:91` (`.torob-apply-variations-btn`) |
| 3 | `torob_scraper_fetch_products` | `admin-scripts.js:131` (`loadTorobProducts()`) |
| 4 | `torob_scraper_apply_price_ajax` | `admin-scripts.js:239` (`.torob-apply-now`) |
| 5 | `torob_scraper_bulk_apply_prices` | `dashboard-products-table.php:873` (inside `#torob-bulk-run` handler) |

### Per-Action Classification

The decisive question is whether the **UI entry point** that fires each action is
actually rendered in the active admin UI.

| # | Action | UI entry point | Rendered? | Classification |
|---|--------|----------------|-----------|----------------|
| 1 | `torob_scraper_check_price` | `.torob-check-price-btn` (product-edit "Check Torob") | **Yes** — `meta-box.php:50` | **Missing functionality** |
| 1b | `torob_scraper_check_price` | `.torob-check-now` (scrap-products table row) | No — only built inside `loadTorobProducts()`, which requires `#torob-products-table` (never rendered) | Orphaned caller |
| 2 | `torob_scraper_apply_variation_prices` | `.torob-apply-variations-btn` (product-edit "Apply Variations") | **Yes** — `meta-box.php:86` (variable products) | **Missing functionality** |
| 3 | `torob_scraper_fetch_products` | `loadTorobProducts()` | No — guarded by `if ($('#torob-products-table').length)` (`admin-scripts.js:177-179`); `#torob-products-table` is not rendered anywhere | **Orphaned / dead** |
| 4 | `torob_scraper_apply_price_ajax` | `.torob-apply-now` | No — only created inside `loadTorobProducts()` (`admin-scripts.js:151`), which never runs | **Orphaned / dead** |
| 5 | `torob_scraper_bulk_apply_prices` | `#torob-bulk-run` button | No — `#torob-bulk-run` and `#torob-bulk-action` appear **only** in JS (`dashboard-products-table.php:858-859`); the rendered bulk buttons are `#bulk-check-button` / `#bulk-apply-button` (lines 255-256) | **Orphaned / dead** |

**Evidence that the real bulk flow is separate and working:** The rendered buttons
`#bulk-check-button` and `#bulk-apply-button` are bound in `dashboard.js:132-138` to
`processBulkQueue('check'|'apply')`, which calls `fetchBulkAction()` (`dashboard.js:57`)
and posts `action: 'torob_scraper_bulk_action'` — a handler that **does** exist
(`ajax-handler.php:43`). So the working bulk path is `torob_scraper_bulk_action`;
the `#torob-bulk-run` → `torob_scraper_bulk_apply_prices` path is a separate, dead
code path whose trigger button does not exist in the HTML.

**Evidence that `#torob-products-table` is never rendered:** A full-plugin search for
`torob-products-table` returns matches **only** in `admin-scripts.js` (the JS that
would populate it). No PHP template renders that element, so `loadTorobProducts()`
and everything it builds (actions 1b, 3, 4) is unreachable.

### Practical Impact

- **Actions 1 and 2 (missing functionality):** Two buttons that admins can actually
  see and click — the product-edit "Check Torob" button and the variable-product
  "Apply Variations" button — do nothing when clicked. This breaks two core manual
  workflows. (Action 2 has a partial fallback: variation prices are also applied on
  product save via `woocommerce_process_product_meta`, `meta-box.php:146-157`, so the
  AJAX button is a broken convenience path rather than the only path.)
- **Actions 3, 4, 5 (orphaned):** No user-visible effect — the triggering UI does not
  exist. They are dead JavaScript that adds maintenance noise and misleads readers
  into thinking these features exist.

### Smallest Reliable Remediation

- **Actions 1 & 2 (missing functionality):** Add the two missing handlers
  (`wp_ajax_torob_scraper_check_price`, `wp_ajax_torob_scraper_apply_variation_prices`)
  with nonce + capability checks, reusing the existing per-product check/apply logic
  already present in `ajax-handler.php`. This restores the two rendered buttons.
- **Actions 3, 4, 5 (orphaned):** Remove the dead JS (the `loadTorobProducts()`
  function and its callers, and the `#torob-bulk-run` handler block in
  `dashboard-products-table.php:858-900`). Removing dead code is lower-risk than
  adding handlers for UI that does not exist.

### Implement Now / Defer

**Defer (split).** The two sub-remediations are independent:
- Adding the 2 missing handlers is a functional fix (higher value).
- Removing the 3 orphaned JS paths is cleanup (lower risk, can be done separately).
No code change is made in this review.

## H-03 — `sleep(10)` in the `check_apply` Cron Path

### Current Behavior `[STATIC CODE EVIDENCE]`

In the custom cron-job callback, the `check_apply` action runs the check phase, then
`sleep(10)`, then the apply phase — all in the **same PHP process**:

```php
// torob-scraper.php:118-124  (inside the per-job closure, case 'check_apply')
case 'check_apply':
    torob_scraper_check_prices_for_ids($product_ids);   // line 120 — fetch + write _torob_scraper_cheapest_price
    sleep(10);                                          // line 122 — block 10 seconds
    torob_scraper_apply_prices_for_ids($product_ids);   // line 123 — read _torob_scraper_cheapest_price + apply
    break;
```

**Callback arguments / continuation state:** The per-job callback is a closure
(`torob-scraper.php:84`) that **captures `$job` by value and takes no parameters**.
It re-derives `$product_ids` from the job's scrap lists on every run (lines 95-101).
There is currently **no mechanism to pass remaining IDs** into a continuation run —
a follow-up single event would need the callback to accept an argument.

### Classification

**Real reliability risk.** The `sleep(10)` is a blocking call inside a cron handler.

### Practical Impact

- `sleep(10)` blocks the PHP worker for 10 seconds doing nothing.
- The check phase itself makes one HTTP request per product via
  `torob_scraper_get_price()` (`scraper.php`), each with a **15-second timeout** and
  round-robin failover across active services. For a list of *N* products the check
  phase can take up to *N* × 15 s (worst case, all services timing out).
- Total worst-case execution time for `check_apply` ≈ *N* × 15 s + 10 s + apply time.
  For a moderately sized list this can exceed `max_execution_time` (commonly 30–120 s
  on shared hosting), causing the cron to be **killed mid-run**.
- The 10 s delay is **not required for data consistency**: `update_post_meta()` in the
  check phase writes synchronously to the DB and updates the object cache, so the
  value is immediately visible to `get_post_meta()` in the apply phase within the same
  process. The sleep appears to be a leftover from an earlier design where check and
  apply were separate requests (or an attempt to space out proxy calls).

### Smallest Reliable Remediation

1. **Smallest (recommended): remove `sleep(10)`.** Because check and apply run
   sequentially in the same process over the same `$product_ids`, the apply phase
   already reads the freshly-written `_torob_scraper_cheapest_price`. Removing the
   sleep preserves check-before-apply ordering with zero added complexity and removes
   a guaranteed 10 s of blocking time.
2. **If the intent was to avoid one long request:** split into two scheduled runs —
   after the check phase completes, schedule a follow-up
   `wp_schedule_single_event(time() + 10, 'torob_scraper_run_job_apply_{id}', $product_ids)`.
   This requires refactoring the closure into a named function (or adding a parameter)
   so the callback can accept the product IDs. This is more change than option 1 and
   is only warranted if a single long request is itself a problem (see P-12).

### Implement Now / Defer

**Defer.** Option 1 (remove the sleep) is a one-line, low-risk change but is a code
change and is out of scope for this read-only review. It is a strong candidate for the
next implementation task.

## P-12 — Unbounded Product Checks in Cron

### Current Behavior `[STATIC CODE EVIDENCE]`

`torob_scraper_check_prices_for_ids($ids)` (`functions-cron.php:215-233`) iterates
**all** supplied IDs with no batch limit:

```php
foreach ($ids as $id) {
    $product = wc_get_product($id);
    if (!$product) continue;
    if ($product->is_type('simple') || $product->is_type('variable')) {
        $url = get_post_meta($id, '_torob_scraper_link', true);
        if ($url) {
            $price = torob_scraper_get_price($url);   // 1 HTTP request, 15 s timeout, failover
            if ($price !== false) {
                update_post_meta($id, '_torob_scraper_cheapest_price', $price);  // line 227
            }
        }
    }
}
```

### Active Callers

| Caller | Location | Context |
|--------|----------|---------|
| Cron `check` action | `torob-scraper.php:110` | Per-job closure, all product IDs from the job's scrap lists |
| Cron `check_apply` action | `torob-scraper.php:120` | Per-job closure, followed by `sleep(10)` + apply |

(The AJAX bulk-check path in `ajax-handler.php:113-143` uses inline logic rather than
this function, but has the same unbounded per-product HTTP pattern.)

### Incremental Persistence

**Yes — per-product persistence already exists.** Each product's fetched price is
written to `_torob_scraper_cheapest_price` immediately after it is fetched
(`functions-cron.php:227`). Therefore:

- If the process is killed mid-run, products already processed **retain** their
  updated prices.
- The operation is **idempotent and resumable at the product level** — re-running the
  check on the same IDs simply re-fetches and overwrites.

### Feasibility of Bounded Batches

**High.** Because each product is independently persisted and the loop has no
cross-product state, the list can be split into bounded batches (e.g., 10 per run)
with a single-event continuation carrying the remaining IDs. No shared accumulator or
transaction is required.

### Minimum State Required to Resume

- The **remaining product IDs** (a suffix of the job's full ID list).
- The **job ID** (to know which job the continuation belongs to, for logging/status).

Both are derivable without new persistent storage: the full ID list is already
recomputed from the job's scrap lists (`torob-scraper.php:95-101`), so a continuation
only needs to carry the *remaining* subset as an argument to
`wp_schedule_single_event()`. No new DB table or option is required.

### Smallest Reliable Remediation

Process a bounded number of products per run (e.g., 10) and, if IDs remain, schedule
`wp_schedule_single_event(time(), 'torob_scraper_run_job_{id}_continue', $remaining_ids)`.
This requires the job callback to accept an optional `$remaining_ids` argument (refactor
the closure to a named function, or add a parameter). Combined with the H-03 fix
(remove `sleep(10)`), this bounds both the check and apply phases.

### Implement Now / Defer

**Defer.** This is a code change (callback signature + continuation scheduling) and is
out of scope for this read-only review. It is the core of the "bounded batch" work and
should be implemented together with H-03.

## P-13 — Unbounded Daily Update Path

### Current Behavior `[STATIC CODE EVIDENCE]`

`torob_scraper_run_auto_update()` (`includes/updater.php:10-28`) loads **all**
published products and iterates those with a Torob link:

```php
function torob_scraper_run_auto_update() {
    $args = array(
        'post_type' => 'product',
        'post_status' => 'publish',
        'posts_per_page' => -1,          // ← unbounded: all products
    );
    $products = get_posts($args);
    foreach ($products as $product) {
        $url = get_post_meta($product->ID, '_torob_scraper_link', true);
        if ($url) {
            $price = torob_scraper_get_price($url);   // 1 HTTP request per product
            if ($price !== false) {
                update_post_meta($product->ID, '_torob_scraper_cheapest_price', $price);
            }
        }
    }
}
```

### Classification

**Dead code.** The function is defined but **never hooked** to any event:

- It is not attached to the legacy `torob_scraper_cron_event` (no `add_action` — see H-01).
- It is not part of the custom cron-job system (`torob-scraper.php:76-141`), which uses
  its own per-job callbacks and `torob_scraper_check_prices_for_ids()` /
  `torob_scraper_apply_prices_for_ids()`.

It is therefore **completely independent of, and unreachable from, the active custom
cron-job system.**

### Recommendation

**Do not optimize.** Per the review scope, inactive/dead code is not optimized merely
because it contains an unbounded query. The appropriate action is to **remove**
`updater.php` (and its `require` in the main file) as part of the H-01 remediation,
since the function is unreachable and the legacy event it was meant to serve has no
other handler. If the owner instead decides to connect the legacy daily event to this
function (H-01 option 2), then it must first be made bounded — but that is a separate,
explicit decision.

### Implement Now / Defer

**Defer.** Removal is tied to the H-01 decision. No code change is made in this review.

## SV-001 — Concurrent Execution of Price Application

### Current Behavior `[STATIC CODE EVIDENCE]`

Two independent execution paths can write prices to the **same** WooCommerce product:

| Path | Entry | Apply function / logic |
|------|-------|------------------------|
| **Cron** | Custom job `apply` / `check_apply` (`torob-scraper.php:110-124`) | `torob_scraper_apply_prices_for_ids($ids)` (`functions-cron.php:13-212`) |
| **AJAX** | Dashboard bulk apply (`#bulk-apply-button` → `processBulkQueue('apply')` → `torob_scraper_bulk_action`, `ajax-handler.php:43-314`) | Inline per-product apply logic in the handler |

Both paths compute the suggested price from the same inputs (`_torob_scraper_min_price`,
`_torob_scraper_discount`, `_torob_scraper_cheapest_price`) and write to
`_mnswmc_regular_price` (currency products) or `set_regular_price()` / `save()`
(Toman products).

### Likelihood

**Low.** WP-Cron jobs run on a schedule (minutes/hours/days) and are triggered by page
loads or a system cron; a manual bulk apply is a deliberate admin action. The timing
window in which the two overlap on the *same* product IDs is narrow. There is no
deduplication, so if a parent and its variations are both selected they are processed
twice, but that is within a single path, not a cross-path race.

### Impact

**Last-write-wins, generally benign.** Each write is a complete price value (no partial
write), so there is no data corruption. Because both paths compute the suggested price
deterministically from the same stored inputs, they normally produce the **same** value,
making the race a no-op. A transient inconsistency is possible only if the
`_torob_scraper_cheapest_price` input changes between the two reads (e.g., a check runs
in between), in which case the last writer's value wins.

### Is a Lock Genuinely Necessary?

**Not strictly.** Given the low likelihood and the benign last-write-wins impact, a lock
is not required for correctness. The simplest reliable approach is to **accept and
document** the race risk.

### Smallest Reliable Approach (if a lock is later desired)

- Use **atomic acquisition** with a short expiry: e.g., a transient lock
  (`set_transient($key, $token, $ttl)` returning `false` when already set) or, more
  reliably across caching backends, a DB-row lock.
- Provide **stale-lock recovery** via the expiry (`$ttl`) so a crashed holder cannot
  deadlock the apply path.
- Scope the lock to the apply phase only (not the check phase), and keep the critical
  section short.

### Implement Now / Defer

**Defer.** No lock is added in this review. The recommendation is to document the race
as accepted risk; a lock is an optional hardening step for a later task.

## Owner-Confirmed Pricing Policy Verification

The owner-confirmed pricing policy and the `round()` currency decision are **context**
for this review. The code is verified against the policy below; **no pricing logic is
modified** in this task.

### `suggested > current_regular_price` Enforcement

**Finding: NOT enforced in any Cron or AJAX price-application path.**

Every automated apply path uses the same guard and then applies unconditionally when
`suggested > 0`:

| Path | Guard | Apply condition |
|------|-------|-----------------|
| Cron — simple (`functions-cron.php:34-44`) | `cheapest > 0 && cheapest != current && cheapest >= 0.8 * min` | `if ($suggested > 0)` |
| Cron — variation (`functions-cron.php:92-97`, `169-179`) | same | `if ($suggested > 0)` |
| AJAX bulk — simple (`ajax-handler.php:72-76`) | same | applies when guard passes |
| AJAX bulk — variation (`ajax-handler.php:164-168`, `217-221`, `270-274`) | same | applies when guard passes |

None of these checks `suggested > current_regular_price` before writing. Consequence:
when the Torob-derived suggested price is **lower** than the current regular price, the
code **decreases** the price.

**Worked example (Cron, simple product):** `cheapest = 100000`, `current = 120000`,
`min = 90000`, `discount = 5000`.
- Guard: `100000 > 0` ✓, `100000 != 120000` ✓, `100000 >= 0.8 × 90000 = 72000` ✓.
- `suggested = max(90000, 100000 − 5000) = 95000`.
- `95000 > 0` ✓ → **applies 95000, decreasing the price from 120000.**

This contradicts owner policy rules #5 (*apply only when `suggested >
current_regular_price`*) and #6 (*never decrease the current regular price*).

**Classification:** Confirmed **policy mismatch** (previously noted in Phase 3.1 as a
"missing business decision," Low severity). Now that the owner has confirmed the
never-decrease rule, this is a real gap to be closed in a **later implementation
task** — not in this review.

### Fallback Minimum Price (99%)

**Verified — matches policy rule #7.** `torob_scraper_get_fallback_min_price()`
(`pricing-helpers.php:4-15`) returns `round($current_price × $option_percent / 100)`
where `$option_percent = get_option('torob_scraper_fallback_min_percent', 99)`. The
default is **99% of the current regular price** when no explicit minimum is set. ✓

### `round()` Currency Decision (context only)

The currency-unit price is derived and rounded (2 decimals) when writing
`_mnswmc_regular_price`. This is recorded as context; it is **not** part of this
review's scope and is not modified.

## Minimal Remediation Sequence

All items are **deferred** (this is a read-only review). The sequence below is the
recommended order for future implementation tasks, grouped so that shared changes are
made once.

| Step | Finding(s) | Action | Risk | Notes |
|------|-----------|--------|------|-------|
| 1 | H-03 + P-12 | Remove `sleep(10)`; refactor job callback to accept `$remaining_ids`; add bounded batch (e.g., 10) + single-event continuation | Medium | Core reliability fix; do together (shared callback refactor) |
| 2 | H-02 (1, 2) | Add `wp_ajax_torob_scraper_check_price` and `wp_ajax_torob_scraper_apply_variation_prices` handlers (nonce + capability) | Low | Restores 2 rendered product-edit buttons |
| 3 | H-02 (3, 4, 5) | Remove orphaned JS: `loadTorobProducts()` + callers, and the `#torob-bulk-run` block (`dashboard-products-table.php:858-900`) | Low | Dead-code cleanup; independent of Step 2 |
| 4 | H-01 + P-13 | **Owner decision:** (a) remove legacy scheduling (`torob-scraper.php:43-61`) + `updater.php`, or (b) connect `torob_scraper_run_auto_update()` to the event **after** making it bounded | Low–Medium | Blocked on owner intent for the daily-update option |
| 5 | Policy #5/#6 | Add `suggested > current_regular_price` guard to all Cron + AJAX apply paths (never decrease) | Medium | Separate business-logic task; affects pricing behavior |
| 6 | SV-001 | (Optional) Document accepted race; add atomic-expiry lock only if hardening is requested | Low | Optional; not required for correctness |

**Dependencies:** Step 1 is self-contained. Step 4 depends on an owner decision.
Step 5 is independent but changes pricing behavior, so it should be reviewed on its
own. Steps 2 and 3 are independent of each other.

## Limitations

- **Static analysis only.** All findings are `[STATIC CODE EVIDENCE]`. No live site
  access, no log-file inspection, and no runtime timing measurements were performed.
  The `max_execution_time` concern (H-03, P-12) is inferred from the per-product 15 s
  HTTP timeout and is host-dependent.
- **No code changes.** This review modifies no plugin file, creates no commit, and
  performs no push.
- **Owner-confirmed policy is context.** The `suggested > current_regular_price`
  mismatch is reported, not fixed. The `round()` currency decision is noted, not
  changed.
- **Line numbers** refer to the source at baseline `6cd9430` and may shift after
  future edits.
