# Stage 2.6 — Performance & Code Quality Audit

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**Scope:** Static performance and code-quality analysis of all 20 source files in the Ani Torob Scraper plugin.
**Method:** Source-code reading and cross-referencing. No log file contents inspected. No live-site testing.
**Provenance:** `[STATIC CODE EVIDENCE]` throughout.

---

## 1. Executive Summary

This audit identifies **22 performance and code-quality findings** (P-01 through P-22) across 8 analysis areas. The most impactful issues are:

| # | Finding | Severity |
|---|---------|----------|
| P-01 | `torob_scraper_get_variable_product_price()` is defined in **two files** with different behavior — the `dashboard-page.php` version (line 240) lacks the `display_regular_price > 0` check present in the `dashboard-products-table.php` version (line 23). The `dashboard-page.php` version is loaded first (via `require_once` at bootstrap line 20), so the `dashboard-products-table.php` version is **never executed** due to its `function_exists` guard. | Medium |
| P-02 | The currency rate reading block (`_mnswmc_currency_id` → `_mnswmc_currency_value` → `_mnswmc_rate` fallback) is **duplicated in 8 locations** across 6 files with no shared helper function. | Medium |
| P-03 | The `is_currency_based` + `currency_id` + `rate` + `price_in_currency` apply block is **duplicated in 6 apply paths** with identical logic. | Medium |
| P-04 | `dashboard-products-table.php` contains **malformed HTML**: a duplicate `<form>` tag (lines 143, 149), a duplicate `#torob-price-type-filter` select (lines 192, 264), a duplicate `#torob-list-products-ul` (lines 825, 832), a duplicate `#torob-select-all` handler (lines 517, 851), and an orphaned `</p>` (line 588). | Medium |
| P-05 | `torob_scraper_debug_mode` is checked with **three different truthiness patterns**: `(bool) get_option(...)` (scraper.php:171), `get_option(...) === 'yes'` (scraper.php:204), and `get_option(..., false)` (scraper.php:19). The value `'1'` is truthy under `(bool)` but fails `=== 'yes'`. | Medium |
| P-06 | `dashboard-products-table.php` sort callback (lines 120–131) calls `wc_get_product()` for **each product in each comparison**. `usort()` performs O(n log n) comparisons; with 50 products, approximately 564 `wc_get_product()` function calls are made. WordPress object caching limits actual database queries to the number of unique products. | Medium |
| P-07 | `wcpm_get_price_type()` is called **twice per product** in the table rendering loop (lines 385 and 414), each call loading the product and iterating all children for variable products. | Medium |
| P-08 | `dashboard-products-table.php` table rendering (lines 335–511) makes **5–15+ `get_post_meta()` calls per product** and for variable products, iterates all children calling `wc_get_product()` and `get_post_meta()` for each. This is a repeated metadata access pattern (N+1) that prevents batch loading. Actual database query count depends on WordPress metadata and object caching state. | Medium |
| P-09 | `dashboard.js` `processBulkQueue()` (lines 110–127) processes products **sequentially** with `await` — each product makes a separate AJAX request. For 50 products, this is 50 sequential HTTP round-trips. | Medium |
| P-10 | No `LOCK_EX` flag on any of the **14 `file_put_contents()` calls** in `scraper.php`. Concurrent cron jobs or AJAX requests can interleave writes, corrupting log files. | Medium |
| P-11 | Log trimming in `scraper.php` (lines 112–118, 157–163) reads the **entire log file into memory**, slices it, and rewrites it — a non-atomic operation that can lose data if interrupted. | Low |
| P-12 | `torob_scraper_check_prices_for_ids()` (functions-cron.php:215–233) makes a **blocking HTTP call per product** (15s timeout each) with no batch limit, no concurrency control, and no pagination. For a list of 100 products, worst-case execution time is 25 minutes. | High |
| P-13 | `torob_scraper_run_auto_update()` (updater.php:10–28) loads **all published products** with `posts_per_page => -1` into memory and makes a blocking HTTP call per product. This function is **never hooked** (see H-01), but if it were activated, it would be catastrophic for large stores. | High |
| P-14 | `torob_scraper_minimum_toman_percent` and `torob_scraper_minimum_currency_percent` options are **read in `dashboard-general-tab.php`** (lines 135, 150) but **never registered** via `register_setting()`. They are saved via the `options.php` form but WordPress does not know about them. | Low |
| P-15 | `min-prices.php` line 28 contains a **redundant `if (!defined('ABSPATH')) exit;`** — the same check already exists at line 2. | Informational |
| P-16 | `dashboard-products-table.php` contains **four `if (!defined('ABSPATH')) exit;` checks** (lines 2, 146, 590, 840) in a single file. The file is loaded via `include_once` from `dashboard-page.php`, which is loaded via `require_once` from the bootstrap — the ABSPATH check is redundant in all four locations. | Informational |
| P-17 | `dashboard-products-table.php` line 50: `$category_filter = $_POST['torob_category_filter'] ?? []` — the `$_POST` value is used **without `wp_unslash()`** before being passed to `array_map('intval', ...)`. While `intval` provides some protection, this violates the project's input sanitization convention. | Low |
| P-18 | `dashboard-products-table.php` line 46: `$search_term = sanitize_text_field($_POST['torob_search'] ?? '')` — the `$_POST` value is used **without `wp_unslash()`** before sanitization. | Low |
| P-19 | `admin-scripts.js` line 279: `$.post(ajaxurl, ...)` uses the **global `ajaxurl` variable** instead of `torob_scraper_vars.ajax_url`. The `ajaxurl` global is only available on admin pages where WordPress has localized it. If the script loads in a context where `ajaxurl` is undefined, the delete-cron-job button will fail silently. | Medium |
| P-20 | `dashboard.js` line 279: `$.post(ajaxurl, ...)` uses the **global `ajaxurl` variable** instead of `torobScraper.ajax_url` for the delete-cron-job action. Same issue as P-19. | Medium |
| P-21 | `dashboard-products-table.php` line 135: `get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false])` loads **all product categories** into memory on every page load of the products tab, regardless of whether the category filter is used. | Low |
| P-22 | Log files (`torob-scraper-log.txt`, `torob-scraper-debug.txt`, `min-price-butt-log.txt`) are stored in the plugin's `admin/` and `includes/` directories, which are shipped with the source code. This is a code-quality concern: the directories may not be writable on all hosting environments, and the log files are not excluded from version control. (Security aspect documented as SEC-006 in Stage 2.2.) | Low |

**Severity distribution:**

| Severity | Count |
|----------|-------|
| High | 2 |
| Medium | 12 |
| Low | 6 |
| Informational | 2 |

---

## 2. Scope and Methodology

### 2.1 In Scope

| Area | Files Examined |
|------|---------------|
| File loading & bootstrap | `torob-scraper.php`, all `includes/` and `admin/` files |
| Function duplication | All 17 PHP files, 2 JS files |
| Pricing logic | Cross-reference to Stage 2.3 |
| Reachability & dead code | All 17 PHP files, 2 JS files |
| Configuration consistency | `torob-scraper.php`, `admin/dashboard-page.php`, `admin/dashboard-general-tab.php`, `includes/scraper.php` |
| Database efficiency | `admin/dashboard-products-table.php`, `admin/dashboard-general-tab.php`, `includes/min-prices.php`, `admin/ajax-handler.php`, `includes/functions-cron.php`, `includes/updater.php` |
| Request efficiency | `includes/functions-cron.php`, `includes/updater.php`, `torob-scraper.php`, `admin/ajax-handler.php`, `assets/js/dashboard.js`, `assets/js/admin-scripts.js` |
| File I/O | `includes/scraper.php` |

### 2.2 Out of Scope

- Log file contents (project rule: absolute restriction)
- Live-site testing or runtime verification
- Third-party proxy service behavior
- Navasan plugin internal performance
- Findings already fully documented in Stages 2.1–2.5 (cross-referenced only)

### 2.3 Evidence Standard

| Label | Meaning |
|-------|---------|
| `[STATIC CODE EVIDENCE]` | Finding is based on source-code reading only. |
| `[LIVE-VERIFIED]` | Finding was verified against a running site. (Not used in this audit.) |
| `[UNVERIFIED]` | The finding depends on a condition that could not be confirmed from source code alone. |

**Prohibitions observed:**
- No log file contents were read, searched, or inspected.
- No HTTP requests were made to the production site.
- No database queries were executed.

---

## 3. Workstream A1 — File Loading & Bootstrap

### 3.1 Loading Chain Analysis

The bootstrap file `torob-scraper.php` loads files in the following order:

| Order | Line | File | Load Method | Notes |
|-------|------|------|-------------|-------|
| 1 | 15 | `includes/functions-cron.php` | `require_once` | Unconditional |
| 2 | 16 | `includes/scraper.php` | `require_once` | Unconditional |
| 3 | 17 | `includes/meta-box.php` | `require_once` | Unconditional |
| 4 | 18 | `includes/rest-api.php` | `require_once` | Unconditional |
| 5 | 19 | `includes/lists-post-type.php` | `require_once` | Unconditional |
| 6 | 20 | `admin/dashboard-page.php` | `require_once` | Unconditional |
| 7 | 21 | `admin/ajax-handler.php` | `require_once` | Unconditional |
| 8 | 22 | `admin/dashboard-products-table.php` | `require_once` | Unconditional |
| 9 | 23 | `admin/variation-row-renderer.php` | `require_once` | Unconditional |
| 10 | 24 | `includes/min-prices.php` | `require_once` | **Commented out** |

### 3.2 Secondary Loading Paths

| File | Loaded By | Line | Method |
|------|-----------|------|--------|
| `includes/pricing-helpers.php` | `functions-cron.php` | 5 | `require_once` inside `function_exists` guard |
| `includes/pricing-helpers.php` | `ajax-handler.php` | 31 | `require_once` inside `function_exists` guard |
| `includes/scraper.php` | `functions-cron.php` | 8 | `require_once` inside `function_exists` guard |
| `includes/scraper.php` | `ajax-handler.php` | 34 | `require_once` inside `function_exists` guard |
| `includes/min-prices.php` | `ajax-handler.php` | 763 | `require_once` inside `function_exists` guard |
| `includes/min-prices.php` | `functions-cron.php` | 5 | `require_once` inside `function_exists` guard |
| `admin/dashboard-crawler-tab.php` | `dashboard-page.php` | 250 | `include_once` (conditional on tab) |
| `admin/dashboard-general-tab.php` | `dashboard-page.php` | 253 | `include_once` (conditional on tab) |
| `admin/dashboard-help-tab.php` | `dashboard-page.php` | 256 | `include_once` (conditional on tab) |
| `admin/dashboard-logs-tab.php` | `dashboard-page.php` | 259 | `include_once` (conditional on tab) |

### 3.3 Findings

**P-01: Duplicate function definition with different behavior** `[STATIC CODE EVIDENCE]` — **Medium**

`torob_scraper_get_variable_product_price()` is defined in two files:

| File | Line | Non-variable return | Default variation match condition |
|------|------|---------------------|-----------------------------------|
| `dashboard-page.php` | 240–274 | `return 0` | `$match && $variation['is_in_stock']` |
| `dashboard-products-table.php` | 5–43 | `return (float) $product->get_regular_price()` | `$match && $variation['is_in_stock'] && $variation['display_regular_price'] > 0` |

The implementations differ in two ways:
1. **Non-variable product return:** The `dashboard-page.php` version returns `0`; the `dashboard-products-table.php` version returns the product's regular price.
2. **Default variation match:** The `dashboard-page.php` version does not check `display_regular_price > 0`, so a zero-price in-stock variation could be selected as the "default."

The `dashboard-products-table.php` version is wrapped in `if (!function_exists('torob_scraper_get_variable_product_price'))` (line 5). Since `dashboard-page.php` is loaded first (bootstrap line 20), the `dashboard-products-table.php` version is **never executed**. This is dead code.

**Impact:** The active version (`dashboard-page.php`) could return a zero-price variation as the default price for variable products. The dead code creates maintenance risk: a developer modifying the `dashboard-products-table.php` version would have no effect. The `function_exists` guard masks the duplication.

**Cross-reference: COMPAT-10** (`min-prices.php` loading inconsistency) `[STATIC CODE EVIDENCE]` — **Informational**

`min-prices.php` is commented out in the bootstrap (line 24) but is loaded via `require_once` in two secondary paths:
- `ajax-handler.php` line 763 (inside `function_exists` guard)
- `functions-cron.php` line 5 (inside `function_exists` guard)

The bootstrap comment is misleading — it suggests the file is not loaded, but it is loaded on every request that reaches `ajax-handler.php` or `functions-cron.php`. This is documented as **COMPAT-10** in Stage 2.5 (Integrations/Compatibility).

**Impact:** A developer reading the bootstrap would incorrectly conclude that `min-prices.php` is not loaded. The actual loading behavior depends on which secondary file is reached first.

**Observation: `function_exists` guard pattern creates fragile dependencies** `[STATIC CODE EVIDENCE]`

`pricing-helpers.php` and `scraper.php` are loaded via `function_exists` guards in both `functions-cron.php` and `ajax-handler.php`. This pattern means:
- If `functions-cron.php` is loaded first, it loads `pricing-helpers.php` and `scraper.php`.
- When `ajax-handler.php` is later loaded, the `function_exists` guards prevent re-loading.
- If the loading order changes, the guards still work, but the dependency is implicit and undocumented.

**Impact:** The loading order is fragile. Adding a new file that calls `torob_scraper_get_fallback_min_price()` before `functions-cron.php` is loaded would cause a fatal error. This is an analysis observation, not a separate finding (no unique ID assigned).

---

## 4. Workstream A2 — Function & Code Duplication

### 4.1 Currency Rate Reading Block

The following block is duplicated in **8 locations** across 6 files:

```php
$is_currency_based = get_post_meta($product_id, '_mnswmc_active', true) === 'yes';
$currency_id = get_post_meta($product_id, '_mnswmc_currency_id', true);
$rate = get_post_meta($product_id, '_mnswmc_currency_value', true);
if (!$rate && $currency_id) {
    $rate = get_post_meta($currency_id, '_mnswmc_rate', true);
}
```

| # | File | Line(s) | Context |
|---|------|---------|---------|
| 1 | `functions-cron.php` | 36–41 | Cron apply — simple product |
| 2 | `functions-cron.php` | 94–99 | Cron apply — variable → variation |
| 3 | `functions-cron.php` | 171–176 | Cron apply — individual variation |
| 4 | `ajax-handler.php` | 74–79 | AJAX bulk apply — simple product |
| 5 | `ajax-handler.php` | 166–171 | AJAX bulk apply — variable → variation |
| 6 | `ajax-handler.php` | 219–224 | AJAX bulk apply — variable → parent fallback |
| 7 | `meta-box.php` | 55–60 | Product edit tab display |
| 8 | `variation-row-renderer.php` | 10–15 | Variation row display |

**P-02 (from Executive Summary):** No shared helper function exists. If the rate-reading logic needs to change (e.g., a new fallback key), all 8 locations must be updated independently.

### 4.2 Currency Apply Block

The following block is duplicated in **6 apply paths**:

```php
if ($is_currency_based && $currency_id && $rate) {
    $price_in_currency = round($suggested_price / $rate, 2);
    update_post_meta($target_id, '_mnswmc_regular_price', $price_in_currency);
}
```

| # | File | Line(s) | Context |
|---|------|---------|---------|
| 1 | `functions-cron.php` | 43–45 | Cron apply — simple product |
| 2 | `functions-cron.php` | 101–103 | Cron apply — variable → variation |
| 3 | `functions-cron.php` | 178–180 | Cron apply — individual variation |
| 4 | `ajax-handler.php` | 81–83 | AJAX bulk apply — simple product |
| 5 | `ajax-handler.php` | 173–175 | AJAX bulk apply — variable → variation |
| 6 | `ajax-handler.php` | 226–228 | AJAX bulk apply — variable → parent fallback |

**P-03 (from Executive Summary):** The block is identical in all 6 locations. A shared helper would reduce the risk of divergence.

### 4.3 Discount Sourcing Pattern

The pattern `get_post_meta($id, '_torob_scraper_discount', true) ?: get_option('torob_scraper_competitive_discount', 10000)` is repeated in **10 locations** across 5 files. This is a minor duplication that could be extracted into a helper.

### 4.4 `wcpm_get_price_type()` Function

Defined in `dashboard-products-table.php` (lines 29–55). This function:
1. Calls `wc_get_product($product_id)`
2. For variable products, iterates all children calling `get_post_meta()` for each
3. Returns the price type of the first child with a non-empty price type

This function is called **twice per product** in the table rendering loop (lines 385 and 414), making it a significant performance concern (see P-07).

---

## 5. Workstream A3 — Pricing Logic (Cross-Reference)

Pricing logic findings are fully documented in **Stage 2.3 — Business Logic & Pricing Audit** (`reports/audits/2026-12-27-business-logic-audit.md`). This section provides a cross-reference only.

### 5.1 Key Pricing Findings (from Stage 2.3)

| Stage 2.3 Finding | Summary | Relevance to Performance |
|-------------------|---------|--------------------------|
| BL-01 | Apply paths do NOT fall back to global `torob_scraper_competitive_discount` option | No direct performance impact |
| BL-02 | Dashboard table guard condition compares `cheapest` against parent's `get_regular_price()` instead of computed variation price | No direct performance impact |
| BL-03 | Cron path has variable-product parent fallback **commented out**, AJAX path has it **active** | No direct performance impact |
| BL-04 | Meta-box display uses different guard logic than apply paths | No direct performance impact |
| BL-05 | Currency rate read from **three different sources** depending on code path | Related to P-02 (duplication) |

### 5.2 Performance-Relevant Pricing Observations

**P-07: `wcpm_get_price_type()` called twice per product** `[STATIC CODE EVIDENCE]` — **Medium**

In `dashboard-products-table.php`, the table rendering loop calls `wcpm_get_price_type()` at:
- Line 385: To determine the price type for the "Price Type" column
- Line 414: To determine the price type for the "Suggested Price" column

Each call to `wcpm_get_price_type()`:
1. Calls `wc_get_product($product_id)` — loads the full product object
2. For variable products, calls `get_children()` and iterates all children
3. For each child, calls `get_post_meta($child_id, '_torob_price_type', true)`

With 50 products (25 variable with 10 variations each), this generates:
- 100 `wc_get_product()` calls (2 per product)
- 500 `get_post_meta()` calls (2 × 25 × 10)

**Recommendation:** Call `wcpm_get_price_type()` once per product and store the result in a variable.

---

## 6. Workstream A4 — Reachability & Dead Code

### 6.1 Unreachable Functions

| Function | File | Line | Reason Unreachable |
|----------|------|------|--------------------|
| `torob_scraper_run_auto_update()` | `updater.php` | 10 | Never hooked to any action (see H-01) |
| `torob_scraper_get_variable_product_price()` (2nd def) | `dashboard-products-table.php` | 5 | `function_exists` guard prevents execution (see P-01) |

### 6.2 Unreachable AJAX Actions

5 AJAX actions called from JavaScript have no server-side handler (see H-02 in Stage 2.4):

| AJAX Action | Called From | Handler Exists? |
|-------------|-------------|-----------------|
| `torob_scraper_check_price` | `admin-scripts.js:38` | No |
| `torob_scraper_apply_price` | `admin-scripts.js:72` | No |
| `torob_scraper_check_variation` | `admin-scripts.js:105` | No |
| `torob_scraper_apply_variation` | `admin-scripts.js:138` | No |
| `torob_scraper_bulk_action` (nonce mismatch) | `dashboard-products-table.php:887` | Yes, but nonce mismatch (see H-11) |

### 6.3 Malformed HTML in `dashboard-products-table.php`

**P-04: Duplicate and malformed HTML elements** `[STATIC CODE EVIDENCE]` — **Medium**

| Element | Location | Issue |
|---------|----------|-------|
| `<form method="post">` | Lines 143, 149 | Two `<form>` tags opened in sequence. The first form (line 143) is never closed before the second form (line 149) is opened. Browsers will implicitly close the first form when the second is opened, but the HTML is invalid. |
| `#torob-price-type-filter` | Lines 192, 264 | Duplicate `<select>` element with the same `id`. The second element (line 264) is inside a different `<div>` but has the same `id`, which is invalid HTML. |
| `#torob-list-products-ul` | Lines 825, 832 | Duplicate `<ul>` element with the same `id`. |
| `#torob-select-all` handler | Lines 517, 851 | Duplicate `$(document).on('change', '#torob-select-all', ...)` handler. Both handlers execute, causing the action to run twice. |
| `</p>` | Line 588 | Orphaned closing `</p>` tag with no matching opening `<p>`. |
| `</form>` | Line 833 | Orphaned closing `</form>` tag. The form at line 824 is already closed at line 830. |

**Impact:**
- The duplicate `#torob-select-all` handler causes the "select all" action to fire twice, potentially toggling checkboxes back to their original state.
- The duplicate `<form>` tags may cause unexpected form submission behavior.
- The duplicate `id` attributes violate HTML5 and may cause `getElementById()` to return the wrong element.

### 6.4 Redundant ABSPATH Checks

**P-15: Redundant ABSPATH check in `min-prices.php`** `[STATIC CODE EVIDENCE]` — **Informational**

`min-prices.php` line 28 contains `if (!defined('ABSPATH')) { exit; }` — the same check already exists at line 2. The second check is redundant.

**P-16: Multiple ABSPATH checks in `dashboard-products-table.php`** `[STATIC CODE EVIDENCE]` — **Informational**

`dashboard-products-table.php` contains four `if (!defined('ABSPATH')) exit;` checks (lines 2, 146, 590, 840). The file is loaded via `include_once` from `dashboard-page.php`, which is loaded via `require_once` from the bootstrap. The ABSPATH check is redundant in all four locations.

### 6.5 Dead Code in `dashboard-products-table.php`

The following code blocks are unreachable or redundant:

| Location | Code | Reason |
|----------|------|--------|
| Lines 143–148 | First `<form>` block | Superseded by the second `<form>` at line 149 |
| Lines 192–200 | First `#torob-price-type-filter` select | Superseded by the second select at line 264 |
| Lines 825–830 | First `#torob-list-products-ul` block | Superseded by the second block at line 832 |
| Lines 517–525 | First `#torob-select-all` handler | Superseded by the second handler at line 851 |

---

## 7. Workstream A5 — Configuration & Option Consistency

### 7.1 Debug Mode Inconsistency

**P-05: `torob_scraper_debug_mode` checked with three different patterns** `[STATIC CODE EVIDENCE]` — **Medium**

| Location | Check | Value `'yes'` | Value `'1'` | Value `true` | Value `false` |
|----------|-------|:-------------:|:-----------:|:------------:|:-------------:|
| `scraper.php:19` | `get_option('torob_scraper_debug_mode', false)` | Truthy ✓ | Truthy ✓ | Truthy ✓ | Falsy ✗ |
| `scraper.php:171` | `(bool) get_option('torob_scraper_debug_mode', false)` | Truthy ✓ | Truthy ✓ | Truthy ✓ | Falsy ✗ |
| `scraper.php:204` | `get_option('torob_scraper_debug_mode', false) === 'yes'` | Truthy ✓ | **Falsy ✗** | **Falsy ✗** | Falsy ✗ |

The `torob_scraper_log_debug_cron()` function (line 204) uses strict comparison `=== 'yes'`, while the other two functions use truthiness. If the option is set to `'1'` or `true`, the debug log will be written by `torob_scraper_log_debug_apply()` but **not** by `torob_scraper_log_debug_cron()`.

**Impact:** Inconsistent debug logging behavior depending on the value stored in the option.

### 7.2 Unregistered Options

**P-14: Options read but never registered** `[STATIC CODE EVIDENCE]` — **Low**

| Option | Read In | Registered? |
|--------|---------|-------------|
| `torob_scraper_minimum_toman_percent` | `dashboard-general-tab.php:135` | No |
| `torob_scraper_minimum_currency_percent` | `dashboard-general-tab.php:150` | No |

These options are saved via the `options.php` form (the form's `action` attribute points to `options.php`), but they are never registered via `register_setting()`. WordPress will still save them (since `options.php` accepts any option name), but:
- They do not appear in the Settings API
- They are not sanitized by WordPress
- They are not documented in the plugin's settings

**Impact:** Low. The options work, but they bypass WordPress's settings API.

### 7.3 Option Default Inconsistencies

| Option | Default in Code | Default in `register_setting` |
|--------|----------------|-------------------------------|
| `torob_scraper_competitive_discount` | `10000` (in 10+ locations) | Not registered |
| `torob_scraper_fallback_min_percent` | `99` (in 3 locations) | Not registered |
| `torob_scraper_enable_daily_update` | `false` (in 2 locations) | Not registered |
| `torob_scraper_default_currency_id` | `0` (in 2 locations) | Not registered |
| `torob_scraper_default_dependence_type` | `'simple'` (in 2 locations) | Not registered |

None of the plugin's options are registered via `register_setting()`. All are saved via direct `update_option()` calls or the `options.php` form. This is not a bug, but it means the options are not managed through WordPress's Settings API.

---

## 8. Workstream A6 — Database Efficiency

### 8.1 N+1 Query Patterns

**P-06: O(n log n) sort callback with repeated `wc_get_product()` calls** `[STATIC CODE EVIDENCE]` — **Medium**

Lines 120–131:
```php
usort($products, function($a, $b) {
    $product_a = wc_get_product($a);
    $product_b = wc_get_product($b);
    // ... comparison logic
});
```

The `usort` callback calls `wc_get_product()` for **each product in each comparison**. `usort()` performs O(n log n) comparisons. For n=50 products, this is approximately 50 × log₂(50) ≈ 282 comparisons, generating ~564 `wc_get_product()` function calls (2 per comparison).

**Caching note:** `wc_get_product()` uses the WordPress object cache. The first call for each unique product may issue a database query, but subsequent calls for the same product are served from cache. The actual number of database queries is therefore bounded by the number of unique products (≤50), not the number of function calls. The performance concern is the redundant function call overhead, not an unbounded query count.

**Impact:** Moderate function call overhead on every page load of the products tab when sorting by price difference. The object cache mitigates the database impact.

**Recommendation:** Pre-load all products into an array before sorting, or use a custom SQL `ORDER BY` clause.

**P-08: Repeated metadata access pattern (N+1) in table rendering** `[STATIC CODE EVIDENCE]` — **Medium**

Lines 335–511: For each product in the table, the code calls:
1. `wc_get_product($product_id)` — loads the product object
2. `get_post_meta($product_id, '_torob_scraper_link', true)`
3. `get_post_meta($product_id, '_torob_scraper_cheapest_price', true)`
4. `get_post_meta($product_id, '_torob_scraper_min_price', true)`
5. `get_post_meta($product_id, '_torob_scraper_discount', true)`
6. `get_post_meta($product_id, '_torob_price_type', true)`
7. `get_post_meta($product_id, '_mnswmc_active', true)`
8. `get_post_meta($product_id, '_mnswmc_currency_id', true)`
9. `get_post_meta($product_id, '_mnswmc_currency_value', true)`
10. For variable products: `get_children($product_id)`
11. For each child: `wc_get_product($child_id)` + multiple `get_post_meta()` calls

**Caching note:** WordPress `get_post_meta()` uses the metadata cache. After the first call for a given post ID, subsequent calls for the same post are served from the in-memory cache without additional database queries. Similarly, `wc_get_product()` uses the object cache. The actual number of database queries depends on the cache state and cannot be determined from static code inspection alone.

**Impact:** The code pattern is a repeated metadata access (N+1) that prevents batch loading. While caching mitigates the database impact, the pattern is inefficient and scales poorly with the number of products and variations. For stores with many products and variations, the function call overhead and memory usage from loading all product objects and metadata individually is a significant concern.

**Recommendation:** Use `get_posts()` with `meta_key`/`meta_value` filters to batch-load meta, or use a single `WP_Query` with `meta_query` to fetch all needed meta in one query.

### 8.2 Raw `$wpdb` Queries

| Location | Query | Concern |
|----------|-------|---------|
| `ajax-handler.php:8–15` | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'mnswmc' LIMIT 1` | Fires on **every admin page** (see H-04) |
| `dashboard-general-tab.php:36–41` | `SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'mnswmc'` | Fires on every dashboard load |
| `dashboard-general-tab.php:44–49` | `SELECT DISTINCT _mnswmc_dependence_type FROM {$wpdb->postmeta}` | Fires on every dashboard load |
| `min-prices.php:42–46` | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product'` | Fires on bulk min-price operations |
| `min-prices.php:102–109` | 3-way LEFT JOIN on `postmeta` | Fires on rate-based update |
| `min-prices.php:157–163` | 2-way LEFT JOIN on `postmeta` | Fires on rate-based update |

All raw queries use static SQL with only `{$wpdb->table}` interpolation. No SQL injection risk.

### 8.3 `get_posts()` with `posts_per_page => -1`

| Location | Query | Concern |
|----------|-------|---------|
| `updater.php:11–15` | `get_posts(['post_type' => 'product', 'posts_per_page' => -1])` | Loads **all** products into memory |
| `dashboard-general-tab.php:4–10` | `get_posts(['post_type' => 'torob_scrap_list', 'posts_per_page' => -1])` | Loads all scrap lists (typically small) |

**P-13 (from Executive Summary):** The `updater.php` query is the most concerning — it loads all products into memory and makes a blocking HTTP call per product. This function is currently unreachable (see H-01), but if it were activated, it would be catastrophic for large stores.

---

## 9. Workstream A7 — Request Efficiency

### 9.1 Blocking HTTP Calls

**P-12: Unbounded HTTP calls in `torob_scraper_check_prices_for_ids()`** `[STATIC CODE EVIDENCE]` — **High**

`functions-cron.php` lines 215–233:
```php
function torob_scraper_check_prices_for_ids($product_ids) {
    foreach ($product_ids as $product_id) {
        $price = torob_scraper_get_price($link); // 15s timeout
        // ...
    }
}
```

Each call to `torob_scraper_get_price()` makes a blocking HTTP request with a 15-second timeout. There is:
- No batch limit
- No concurrency control
- No pagination
- No `sleep()` between requests (unlike the `check_apply` path which has `sleep(10)`)

For a list of 100 products, worst-case execution time is 100 × 15s = **25 minutes**. This will exceed `max_execution_time` on most hosting environments.

**Cross-reference:** H-03 in Stage 2.4 documents the `sleep(10)` in the `check_apply` path. This finding covers the `check` path, which has no `sleep()` but the same unbounded HTTP call pattern.

**P-13: Unbounded HTTP calls in `torob_scraper_run_auto_update()`** `[STATIC CODE EVIDENCE]` — **High**

`updater.php` lines 10–28:
```php
function torob_scraper_run_auto_update() {
    $products = get_posts(['post_type' => 'product', 'posts_per_page' => -1]);
    foreach ($products as $product) {
        $price = torob_scraper_get_price($link); // 15s timeout
        // ...
    }
}
```

This function loads **all** products and makes a blocking HTTP call per product. It is currently unreachable (see H-01), but if it were activated, it would be catastrophic for large stores.

### 9.2 Sequential AJAX in JavaScript

**P-09: Sequential AJAX in `dashboard.js` bulk operations** `[STATIC CODE EVIDENCE]` — **Medium**

`dashboard.js` lines 110–127:
```javascript
async function processBulkQueue(queue) {
    for (const item of queue) {
        await $.post(ajaxurl, { action: 'torob_scraper_bulk_action', ... });
    }
}
```

The `processBulkQueue()` function processes products **sequentially** with `await`. Each product makes a separate AJAX request. For 50 products, this is 50 sequential HTTP round-trips.

**Impact:** Bulk operations are slow. For 50 products with 200ms round-trip time, the total time is ~10 seconds.

**Recommendation:** Use `Promise.all()` to process products in parallel (with a concurrency limit to avoid overwhelming the server).

### 9.3 Per-Request Overhead

| Finding | Location | Impact |
|---------|----------|--------|
| H-04 (Stage 2.4) | `ajax-handler.php:4–27` | `admin_notices` fires raw `$wpdb` query on **every admin page** |
| H-05 (Stage 2.4) | `torob-scraper.php:76–143` | `init` hook registers callbacks for all cron jobs on **every request** |
| H-08 (Stage 2.4) | `ajax-handler.php:648–670` | `cron_schedules` filter reads all cron jobs on **every request** |

These findings are fully documented in Stage 2.4. They are listed here for completeness as they contribute to per-request overhead.

### 9.4 `get_terms()` on Every Page Load

**P-21: All product categories loaded on every products tab load** `[STATIC CODE EVIDENCE]` — **Low**

`dashboard-products-table.php` line 135:
```php
$categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
```

This loads **all** product categories into memory on every page load of the products tab, regardless of whether the category filter is used. For stores with thousands of categories, this is a significant overhead.

**Recommendation:** Load categories lazily (only when the filter is used) or use a cached query.

### 9.5 `ajaxurl` Global Variable Usage

**P-19: `admin-scripts.js` uses global `ajaxurl`** `[STATIC CODE EVIDENCE]` — **Medium**

`admin-scripts.js` line 279:
```javascript
$.post(ajaxurl, { action: 'torob_scraper_delete_cron_job', ... });
```

The `ajaxurl` global is only available on admin pages where WordPress has localized it. The script is enqueued on the product edit page (via `meta-box.php`), where `ajaxurl` is available. However, if the script is ever loaded in a context where `ajaxurl` is undefined, the delete-cron-job button will fail silently.

**Recommendation:** Use `torob_scraper_vars.ajax_url` (already localized in `meta-box.php` line 178) instead of the global `ajaxurl`.

**P-20: `dashboard.js` uses global `ajaxurl`** `[STATIC CODE EVIDENCE]` — **Medium**

`dashboard.js` line 279:
```javascript
$.post(ajaxurl, { action: 'torob_scraper_delete_cron_job', ... });
```

Same issue as P-19. The `torobScraper.ajax_url` variable is already localized in `dashboard-page.php` line 370.

**Recommendation:** Use `torobScraper.ajax_url` instead of the global `ajaxurl`.

---

## 10. Workstream A8 — File I/O

### 10.1 Missing `LOCK_EX` on `file_put_contents()`

**P-10: No `LOCK_EX` flag on any `file_put_contents()` call** `[STATIC CODE EVIDENCE]` — **Medium**

`scraper.php` contains **14 `file_put_contents()` calls**, none of which use the `LOCK_EX` flag:

| Line | Function | Context |
|------|----------|---------|
| 22 | `torob_scraper_log()` | Production log append |
| 30 | `torob_scraper_log()` | Production log append (error path) |
| 47 | `torob_scraper_log()` | Production log append (timeout path) |
| 52 | `torob_scraper_log()` | Production log append (error path) |
| 63 | `torob_scraper_log()` | Production log append (no price path) |
| 72–73 | `torob_scraper_log()` | Production log append (success path) |
| 79 | `torob_scraper_log()` | Production log append (error path) |
| 88 | `torob_scraper_log()` | Production log append (error path) |
| 113–117 | `torob_scraper_log()` | Log trimming (read + rewrite) |
| 122 | `torob_scraper_log_apply()` | Apply log append |
| 158–161 | `torob_scraper_log_apply()` | Apply log trimming (read + rewrite) |
| 165 | `torob_scraper_log_apply()` | Apply log append |
| 185–199 | `torob_scraper_log_debug_apply()` | Debug log append (multiple lines) |
| 209 | `torob_scraper_log_debug_cron()` | Debug log append |

**Impact:** If two processes (e.g., a cron job and an AJAX request) write to the same log file simultaneously, the writes can interleave, corrupting the log file. The `LOCK_EX` flag would prevent this by acquiring an exclusive lock on the file during the write.

**Recommendation:** Add `LOCK_EX` to all `file_put_contents()` calls:
```php
file_put_contents($log_file, $log_line . "\n", FILE_APPEND | LOCK_EX);
```

### 10.2 Non-Atomic Log Trimming

**P-11: Log trimming is non-atomic** `[STATIC CODE EVIDENCE]` — **Low**

`scraper.php` lines 112–118 and 157–163:
```php
if (count($lines) > 5000) {
    $lines = array_slice($lines, -4000);
    file_put_contents($log_file, implode("\n", $lines) . "\n");
}
```

The trimming operation:
1. Reads the entire log file into memory (`file()`)
2. Slices the array to keep the last 4000 lines
3. Rewrites the entire file

This is a **non-atomic** operation. If the process is interrupted between the read and the write (e.g., PHP timeout, server restart), the log file can be lost or corrupted.

**Impact:** Low. The log file is not critical data, but losing it can make debugging difficult.

**Recommendation:** Use a temporary file and `rename()` for atomic replacement, or accept the risk (log files are not critical data).

### 10.3 Log File Location

**P-22 (from Executive Summary):** Log files are stored in the plugin's `admin/` directory:
- `admin/torob-scraper-log.txt`
- `admin/torob-scraper-debug.txt`
- `includes/min-price-butt-log.txt`

This is a security concern (documented in Stage 2.2) and a code-quality concern:
- The `admin/` directory is shipped with the plugin source
- Log files are written to a directory that may not be writable on all hosting environments
- Log files are not excluded from version control (they are in the repository)

---

## 11. Consolidated Findings Table

| ID | Area | Finding | File:Line | Severity |
|----|------|---------|-----------|----------|
| P-01 | A1 | Duplicate `torob_scraper_get_variable_product_price()` definition with different behavior | `dashboard-page.php:240`, `dashboard-products-table.php:5` | Medium |
| P-02 | A2 | Currency rate reading block duplicated in 8 locations | 6 files, 8 locations | Medium |
| P-03 | A2 | Currency apply block duplicated in 6 apply paths | `functions-cron.php`, `ajax-handler.php` | Medium |
| P-04 | A4 | Malformed HTML: duplicate forms, selects, ULs, handlers | `dashboard-products-table.php` (6 locations) | Medium |
| P-05 | A5 | `torob_scraper_debug_mode` checked with 3 different patterns | `scraper.php:19,171,204` | Medium |
| P-06 | A6 | O(n log n) sort callback with repeated `wc_get_product()` calls | `dashboard-products-table.php:120–131` | Medium |
| P-07 | A3/A6 | `wcpm_get_price_type()` called twice per product | `dashboard-products-table.php:385,414` | Medium |
| P-08 | A6 | Repeated metadata access pattern (N+1) in table rendering | `dashboard-products-table.php:335–511` | Medium |
| P-09 | A7 | Sequential AJAX in `dashboard.js` bulk operations | `dashboard.js:110–127` | Medium |
| P-10 | A8 | No `LOCK_EX` on 14 `file_put_contents()` calls | `scraper.php` (14 locations) | Medium |
| P-11 | A8 | Non-atomic log trimming | `scraper.php:112–118,157–163` | Low |
| P-12 | A7 | Unbounded HTTP calls in `check_prices_for_ids()` | `functions-cron.php:215–233` | High |
| P-13 | A7 | Unbounded HTTP calls in `run_auto_update()` | `updater.php:10–28` | High |
| P-14 | A5 | Options read but never registered | `dashboard-general-tab.php:135,150` | Low |
| P-15 | A4 | Redundant ABSPATH check in `min-prices.php` | `min-prices.php:28` | Informational |
| P-16 | A4 | Four redundant ABSPATH checks in `dashboard-products-table.php` | `dashboard-products-table.php:2,146,590,840` | Informational |
| P-17 | A4 | `$_POST` used without `wp_unslash()` (category filter) | `dashboard-products-table.php:50` | Low |
| P-18 | A4 | `$_POST` used without `wp_unslash()` (search term) | `dashboard-products-table.php:46` | Low |
| P-19 | A7 | `admin-scripts.js` uses global `ajaxurl` | `admin-scripts.js:279` | Medium |
| P-20 | A7 | `dashboard.js` uses global `ajaxurl` | `dashboard.js:279` | Medium |
| P-21 | A7 | All product categories loaded on every products tab load | `dashboard-products-table.php:135` | Low |
| P-22 | A8 | Log files in `admin/` directory (shipped with source) | `scraper.php`, `dashboard-logs-tab.php` | Low |

**Severity distribution:**

| Severity | Count | IDs |
|----------|-------|-----|
| High | 2 | P-12, P-13 |
| Medium | 12 | P-01, P-02, P-03, P-04, P-05, P-06, P-07, P-08, P-09, P-10, P-19, P-20 |
| Low | 6 | P-11, P-14, P-17, P-18, P-21, P-22 |
| Informational | 2 | P-15, P-16 |

---

## 12. Cross-Stage References

| This Audit Finding | Related Stage | Related Finding | Relationship |
|--------------------|---------------|-----------------|--------------|
| P-01 | 2.1 (Source Inventory) | §3.1 Loading Order | `dashboard-page.php` loaded before `dashboard-products-table.php` |
| P-02 | 2.3 (Business Logic) | BL-05 | Currency rate read from three different sources |
| P-04 | 2.2 (Security) | S-08 | Output escaping gaps in dashboard |
| P-06 | 2.4 (Hooks/API/Cron) | H-04 | Per-request overhead |
| P-08 | 2.4 (Hooks/API/Cron) | H-04 | Per-request overhead |
| P-12 | 2.4 (Hooks/API/Cron) | H-03 | `sleep(10)` in `check_apply` path |
| P-13 | 2.4 (Hooks/API/Cron) | H-01 | Legacy cron has no callback |
| P-17, P-18 | 2.2 (Security) | S-03 | Input sanitization gaps |
| P-19, P-20 | 2.4 (Hooks/API/Cron) | H-02 | Missing AJAX handlers |
| P-22 | 2.2 (Security) | S-07 | Filesystem risk |
