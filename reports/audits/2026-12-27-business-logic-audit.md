# Stage 2.3 — Business Logic & Pricing Audit

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**Scope:** Read-only static analysis of all pricing formula locations, data flows, guard conditions, currency conversion logic, and edge cases in the Ani Torob Scraper plugin.
**Method:** Source code reading and cross-referencing. No live testing performed.
**Provenance:** `[STATIC CODE EVIDENCE]` throughout.

---

## 1. Executive Summary

The plugin implements a single core pricing formula — `suggested = max($min, $cheapest - $discount)` — replicated across **14 formula expressions** spanning 6 files. While the arithmetic is consistent, the **guard conditions, fallback behavior, discount sourcing, and currency handling differ materially** between apply paths (cron, AJAX) and display paths (meta-box, dashboard, variation rows). These differences create scenarios where the **displayed suggested price does not match the price that would actually be applied**, and where the **same product receives different treatment depending on the execution path** (cron vs. AJAX vs. manual).

**Critical findings:**
- The apply paths do NOT fall back to the global `torob_scraper_competitive_discount` option, while all display paths do. A product with no per-product discount set will show a different suggested price than what gets applied.
- The dashboard table's guard condition for variable products compares `cheapest` against the parent's `get_regular_price()` instead of the computed variation price.
- The cron path has the variable-product parent fallback **commented out**, while the AJAX path has it **active**.
- The meta-box display uses a different guard logic (`current <= cheapest` → keep current) than the apply paths (`cheapest != current` → calculate), producing different results when Torob's price is higher than the current price.
- Currency rate is read from **three different sources** depending on the code path.

---

## 2. Scope & Methodology

### Files Analyzed

| File | Role | Lines Analyzed |
|------|------|----------------|
| `includes/functions-cron.php` | Cron apply + check functions | Full (228 lines) |
| `includes/pricing-helpers.php` | Fallback min price helper | Full (20 lines) |
| `includes/scraper.php` | Price retrieval via proxy | Price function (lines 1–100) |
| `includes/min-prices.php` | Bulk min-price operations, rate reader | Full (130 lines) |
| `includes/meta-box.php` | Product edit tab (display + form save) | Full (135 lines) |
| `includes/updater.php` | Legacy auto-update cron | Full (28 lines) |
| `includes/rest-api.php` | REST check endpoint | Full (31 lines) |
| `admin/ajax-handler.php` | AJAX bulk action handler | Lines 1–310 |
| `admin/dashboard-page.php` | Dashboard POST handler + variable price helper | Lines 1–250 |
| `admin/dashboard-products-table.php` | Dashboard table rendering | Lines 1–500 |
| `admin/dashboard-general-tab.php` | General settings + bulk min-price UI | Lines 1–200 |
| `admin/variation-row-renderer.php` | Variation row display | Full (30 lines) |
| `assets/js/admin-scripts.js` | Client-side price calculation | Full (264 lines) |
| `torob-scraper.php` | Bootstrap, cron scheduling, activation | Full (161 lines) |

### Method

1. Identified all code locations containing the `max($min, $cheapest - $discount)` pattern via regex search.
2. Read each location in full context (surrounding guard conditions, fallbacks, currency handling).
3. Traced the cron execution path from `torob-scraper.php` bootstrap through `functions-cron.php`.
4. Traced the AJAX execution path from `admin-scripts.js` through `ajax-handler.php`.
5. Traced the display path from `meta-box.php`, `dashboard-products-table.php`, and `variation-row-renderer.php`.
6. Compared all locations side-by-side for guard conditions, fallbacks, discount sourcing, and currency handling.

---

## 3. Pricing Formula Inventory

### 3.1 Core Formula

The core arithmetic is identical everywhere:

```
suggested = max(min_price, cheapest_torob_price - competitive_discount)
```

Where:
- `min_price` = `_torob_scraper_min_price` post meta (Toman, integer)
- `cheapest_torob_price` = `_torob_scraper_cheapest_price` post meta (Toman, integer)
- `competitive_discount` = `_torob_scraper_discount` post meta (Toman, integer)

### 3.2 All Formula Locations

| # | File | Line(s) | Context | Type |
|---|------|---------|---------|------|
| 1 | `functions-cron.php` | 34–42 | Cron apply — simple product | **Apply** |
| 2 | `functions-cron.php` | 92–100 | Cron apply — variable → variation | **Apply** |
| 3 | `functions-cron.php` | 169–177 | Cron apply — individual variation | **Apply** |
| 4 | `ajax-handler.php` | 72–80 | AJAX bulk apply — simple product | **Apply** |
| 5 | `ajax-handler.php` | 164–172 | AJAX bulk apply — variable → variation | **Apply** |
| 6 | `ajax-handler.php` | 217–225 | AJAX bulk apply — variable → parent fallback | **Apply** |
| 7 | `ajax-handler.php` | 270–278 | AJAX bulk apply — individual variation | **Apply** |
| 8 | `meta-box.php` | 68–71 | Product edit tab — variation row display | **Display** |
| 9 | `meta-box.php` | 95–99 | Product edit tab — simple product display | **Display** |
| 10 | `dashboard-products-table.php` | 349–353 | Dashboard table — suggested price column | **Display** |
| 11 | `variation-row-renderer.php` | 14–18 | Variation row — suggested price cell | **Display** |
| 12 | `admin-scripts.js` | 34 | Client-side — product edit tab, simple product (post-check update) | **Display** |
| 13 | `admin-scripts.js` | 52 | Client-side — product edit tab, variation rows (post-check update) | **Display** |
| 14 | `admin-scripts.js` | 234 | Client-side — scrap list "Apply" button (sends to server) | **Display/Apply** |

### 3.3 Fallback Min Price

**File:** `includes/pricing-helpers.php` (lines 10–18)

```php
function torob_scraper_get_fallback_min_price($product_id) {
    $current_price = (float) get_post_meta($product_id, '_regular_price', true);
    $option_percent = (float) get_option('torob_scraper_fallback_min_percent', 99);
    if ($current_price > 0 && $option_percent > 0) {
        return (int) round($current_price * $option_percent / 100);
    }
    return 0;
}
```

- Called when `_torob_scraper_min_price` is `<= 0` or empty.
- Default: **99% of current price** (option `torob_scraper_fallback_min_percent`).
- Returns `0` if the product has no regular price.
- The result is **persisted** to `_torob_scraper_min_price` meta (write-once fallback).

### 3.4 Bulk Min-Price Operations

**File:** `includes/min-prices.php`

| Function | Line(s) | Formula | Scope |
|----------|---------|---------|-------|
| `torob_apply_min_price_toman_bulk()` | 10–38 | `round(($pct / 100) * regular_price)` | All Toman products without `_torob_scraper_min_price` |
| `torob_apply_min_price_currency_bulk()` | 44–80 | `intval(mnswmc_price * ($pct / 100))` for currency; `intval($new_min_currency * $rate)` for Toman | All currency products without `_torob_scraper_min_price_currency` |
| `torob_update_min_price_toman_currency()` | 86–128 | `intval($prod->min_price_currency * $rate)` | All currency products (recalculates Toman from currency) |

These are triggered by buttons in `dashboard-general-tab.php` and are **separate from the pricing formula** — they set the `min_price` input, not the selling price.

---

## 4. Guard Condition Comparison

The guard condition determines **when the formula is applied** vs. **when the price is left unchanged**.

### 4.1 Guard Matrix

| Location | Guard Condition | If Guard Passes | If Guard Fails |
|----------|----------------|-----------------|----------------|
| **Cron apply** (all 3) | `cheapest > 0 && cheapest != current && cheapest >= 0.8 * min` | `suggested = max(min, cheapest - discount)` | `suggested = current_price` (no change) |
| **AJAX apply** (all 4) | `cheapest > 0 && cheapest != current && cheapest >= 0.8 * min` | `suggested = max(min, cheapest - discount)` | `suggested = current_price` (no change) |
| **Meta-box display** (simple) | `current <= cheapest && cheapest > 0 && cheapest >= 0.8 * min` | `suggested = current_price` (keep current) | `suggested = max(min, cheapest - discount)` |
| **Meta-box display** (variation) | `price <= cheapest && cheapest >= 0.8 * min` | `suggested = price` (keep current) | `suggested = max(min, cheapest - discount)` |
| **Dashboard table** | `cheapest > 0 && cheapest != current && cheapest >= 0.8 * min` | `suggested = max(min, cheapest - discount)` | `suggested = null` (display empty) |
| **Variation row** | `cheapest > 0 && cheapest != price && cheapest >= 0.8 * min` | `suggested = max(min, cheapest - discount)` | `suggested = null` (display empty) |
| **JS (product edit)** | `current <= price` (no 0.8×min guard) | `suggested = current` | `suggested = max(min, price - discount)` |
| **JS (scrap list apply)** | None (hardcoded `min=0`, `discount=10000`) | `suggested = max(0, cheapest - 10000)` | N/A |

### 4.2 Critical Guard Differences

#### Difference A: "Keep current" vs. "Calculate" when Torob is more expensive

**Scenario:** `cheapest = 150000`, `current_price = 100000`, `min = 80000`, `discount = 10000`

| Path | Guard Evaluation | Result |
|------|-----------------|--------|
| **Cron/AJAX apply** | `150000 > 0` ✓, `150000 != 100000` ✓, `150000 >= 64000` ✓ → **PASS** | `max(80000, 140000) = 140000` → **price INCREASES to 140000** |
| **Meta-box display** | `100000 <= 150000` ✓, `150000 > 0` ✓, `150000 >= 64000` ✓ → **PASS** | `suggested = 100000` (keep current) → **shows 100000** |
| **Dashboard table** | `150000 > 0` ✓, `150000 != 100000` ✓, `150000 >= 64000` ✓ → **PASS** | `max(80000, 140000) = 140000` → **shows 140000** |

**Impact:** The meta-box shows "suggested price: 100000" (no change), but the cron/AJAX apply would actually **raise the price to 140000**. The admin sees one value but a different value gets applied.

#### Difference B: "No change" vs. "Show min" when 20% guard triggers

**Scenario:** `cheapest = 50000`, `current_price = 100000`, `min = 80000`, `discount = 10000`
- `0.8 * min = 64000`. `cheapest (50000) < 64000` → guard fails.

| Path | Guard Evaluation | Result |
|------|-----------------|--------|
| **Cron/AJAX apply** | `50000 >= 64000` ✗ → **FAIL** | `suggested = 100000` (keep current, no change) |
| **Meta-box display** | `100000 <= 50000` ✗ → **FAIL** | `suggested = max(80000, 40000) = 80000` → **shows 80000** |
| **Dashboard table** | `50000 >= 64000` ✗ → **FAIL** | `suggested = null` → **shows empty** |

**Impact:** The meta-box shows "suggested price: 80000" (the minimum), but the apply operation would keep the price at 100000. The dashboard shows nothing. Three different representations of the same state.

#### Difference C: `cheapest == current_price`

**Scenario:** `cheapest = 100000`, `current_price = 100000`

| Path | Guard Evaluation | Result |
|------|-----------------|--------|
| **Cron/AJAX apply** | `100000 != 100000` ✗ → **FAIL** | `suggested = 100000` (no change) |
| **Meta-box display** | `100000 <= 100000` ✓ → **PASS** | `suggested = 100000` (keep current) |
| **Dashboard table** | `100000 != 100000` ✗ → **FAIL** | `suggested = null` → **shows empty** |

**Impact:** The dashboard shows an empty suggested price, which the admin may interpret as "no data" rather than "price is already optimal."

#### Difference D: Missing `cheapest > 0` in meta-box variation guard

**File:** `meta-box.php` line 68–71

When `$cheapest = 0` (no Torob price fetched yet):
- **Variation guard:** `$price <= 0` → FALSE (assuming price > 0) → guard fails
- **Variation result:** `max($min_price, 0 - $discount_v)` = `$min_price`
- **Simple guard:** `$current_price <= 0` → FALSE, `$cheapest > 0` → FALSE → guard fails
- **Simple result:** `max($min_price, 0 - $discount)` = `$min_price`

**Impact:** Both the simple and variation branches display the minimum price as the "suggested price" when no Torob data exists. This is misleading — it implies a price change is recommended when in fact no data is available. The simple product guard includes `$cheapest > 0` as a condition for keeping the current price, but when it fails (cheapest = 0), the else branch still computes `max(min, 0 - discount)` = `min`. The variation guard additionally lacks this explicit check, but the practical effect is the same: both display the minimum price.

---

## 5. Discount Sourcing Inconsistency

### 5.1 The Problem

The `competitive_discount` value is sourced differently between apply and display paths:

| Path | Discount Source | Fallback |
|------|----------------|----------|
| **Cron apply** (`functions-cron.php`) | `get_post_meta($id, '_torob_scraper_discount', true)` | **None** — if empty, discount = 0 |
| **AJAX apply** (`ajax-handler.php`) | `get_post_meta($id, '_torob_scraper_discount', true)` | **None** — if empty, discount = 0 |
| **Meta-box display** (`meta-box.php` line 21) | `get_option('torob_scraper_competitive_discount', 10000)` | Global option, default 10000 |
| **Meta-box display** (variations, line 64–65) | `get_post_meta($vid, '_torob_scraper_discount', true)` | Falls back to global option |
| **Dashboard table** (line 341–342) | `get_post_meta($post->ID, '_torob_scraper_discount', true)` | Falls back to global option |
| **Variation row** (line 7–9) | `get_post_meta($variation_id, '_torob_scraper_discount', true)` | Falls back to global option |
| **JS (product edit)** (line 32) | `$('#_torob_scraper_discount').val()` | Default 10000 if empty |
| **JS (scrap list apply)** (line 233) | **Hardcoded** `10000` | N/A |

### 5.2 Impact

**Scenario:** Product has no `_torob_scraper_discount` meta set. Global option `torob_scraper_competitive_discount` = 10000.

| Path | Discount Used | Suggested Price (cheapest=100000, min=80000) |
|------|--------------|----------------------------------------------|
| **Cron/AJAX apply** | 0 (empty meta) | `max(80000, 100000 - 0) = 100000` |
| **Meta-box display** | 10000 (global fallback) | `max(80000, 100000 - 10000) = 90000` |
| **Dashboard table** | 10000 (global fallback) | `max(80000, 100000 - 10000) = 90000` |

**The admin sees "suggested: 90000" but the apply operation sets the price to 100000.**

### 5.3 The Global Option Write Path

The global option `torob_scraper_competitive_discount` is written in `meta-box.php` line 130:

```php
update_option('torob_scraper_competitive_discount', floatval($_POST['_torob_scraper_discount']));
```

This means **saving the discount on ANY product overwrites the global option for ALL products**. However, the apply paths never read this global option — they only read the per-product meta. The global option is effectively a display-only default that has no effect on actual price application.

---

## 6. Currency Conversion Logic

### 6.1 Rate Sources (Three Different Sources)

| Code Path | Rate Source | Fallback |
|-----------|------------|----------|
| **Cron apply** (`functions-cron.php` line 47) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | None |
| **AJAX apply** (`ajax-handler.php` line 85) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | None |
| **Meta-box display** (`meta-box.php` line 24) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | `get_post_meta($currency_id, '_mnswmc_rate', true)` |
| **Dashboard table** (line 320–325) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | `get_post_meta($currency_id, '_mnswmc_rate', true)` |
| **Variation row** (line 10–12) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | `get_post_meta($currency_id, '_mnswmc_rate', true)` |
| **min-prices.php** (`torob_get_current_rate()`) | `get_option('mnswmc_currency_rates')` (serialized array) | Returns last valid value > 1 |
| **Dashboard form save** (`dashboard-page.php` line 46) | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | `get_post_meta($currency_id, '_mnswmc_rate', true)` |

### 6.2 Currency ID Resolution

| Code Path | Currency ID Source | Fallback |
|-----------|-------------------|----------|
| **Cron apply** | `get_post_meta($id, '_mnswmc_currency_id', true)` | None — if empty, treated as Toman |
| **AJAX apply** | `get_post_meta($id, '_mnswmc_currency_id', true)` | None — if empty, treated as Toman |
| **Display paths** | `get_post_meta($id, '_mnswmc_currency_id', true)` | `get_option('torob_scraper_default_currency_id', '')` |
| **min-prices.php** | `get_post_meta($id, '_mnswmc_currency_id', true)` | None |

### 6.3 Currency Detection

| Code Path | Detection Method |
|-----------|-----------------|
| **Cron/AJAX apply** | `_mnswmc_active === 'yes'` AND `_mnswmc_currency_id` non-empty AND `_mnswmc_currency_value` > 0 |
| **Display paths** | `_mnswmc_active === 'yes'` AND `_mnswmc_currency_id` non-empty (rate checked separately) |
| **min-prices.php** | `_mnswmc_active === 'yes'` AND `_mnswmc_currency_id` non-empty |

### 6.4 Currency Price Application

When a product is detected as currency-based, the apply paths:
1. Calculate `suggested` in Toman (same formula).
2. Convert: `$currency_price = round($suggested / $rate, 2)`.
3. Update `_mnswmc_regular_price` meta directly.
4. Do **NOT** call `$product->set_regular_price()` or `$product->save()`.
5. Do **NOT** call `torob_scraper_log_apply()` (production log).

**Logging behavior differs between Cron and AJAX:**

| Path | Production log (`torob_scraper_log_apply`) | Debug log (`torob_scraper_log_debug_apply`) |
|------|-------------------------------------------|---------------------------------------------|
| **Cron** (simple + variation) | Not called for currency products (inside `else` branch) | Not called for currency products (inside `else` branch) |
| **AJAX** (simple + variation) | Not called for currency products (inside `else` branch) | **Called for all products** (outside the `if/else`); writes only when `torob_scraper_debug_mode` is enabled |

In the Cron path, both logging calls are structurally inside the non-currency `else` branch (`functions-cron.php` lines 52–68, 109–125). Currency products receive no log entry of any kind. In the AJAX path, the debug log call is positioned after the closing brace of the `if/else` block (`ajax-handler.php` lines 94–103, 186–195), so it executes for both currency and non-currency products.

Per decision P03: "Torob Scraper updates the foreign-currency product price. The active currency plugin is responsible for applying the corresponding Toman price."

**Risk:** If the currency plugin (Navasan/Navasan Lite) is not installed or active, the Toman price (`_regular_price`) is never updated, and the product shows the old Toman price on the frontend. There is no warning or fallback. Additionally, currency product price changes are invisible in the production log in all paths, and in the Cron path they are also absent from the debug log — making audit trails incomplete for cron-applied currency price changes regardless of debug mode.

### 6.5 Rounding Inconsistencies

| Operation | Rounding | File |
|-----------|----------|------|
| Pricing formula result | No explicit rounding (float) | All apply paths |
| Fallback min price | `round()` to integer | `pricing-helpers.php` |
| Bulk Toman min | `round()` to integer | `min-prices.php` line 22 |
| Bulk currency min | `intval()` (truncates) | `min-prices.php` line 58 |
| Bulk Toman from currency | `intval()` (truncates) | `min-prices.php` line 62 |
| Recalculate Toman from currency | `intval()` (truncates) | `min-prices.php` line 108 |
| Form save: currency → Toman | `intval(round($val, -3))` (nearest 1000) | `dashboard-page.php` line 60 |
| Form save: Toman → currency | `round($val, 2)` (2 decimals) | `dashboard-page.php` line 77 |
| Currency price in apply | `round($suggested / $rate, 2)` (2 decimals) | All apply paths |

The `round($val, -3)` in `dashboard-page.php` line 60 rounds to the **nearest 1000 Toman**. For a minimum price of 123456 Toman, this becomes 123000. This is a very coarse rounding that could significantly affect the minimum price floor.

---

## 7. Cron Execution Path

### 7.1 Scheduling

**File:** `torob-scraper.php`

1. **Daily update** (lines 48–61): If `torob_scraper_enable_daily_update` option is set, schedules `torob_scraper_cron_event` daily. This calls `torob_scraper_run_auto_update()` from `updater.php`, which checks ALL published products with a Torob link and updates `_torob_scraper_cheapest_price`.

2. **Custom cron jobs** (lines 76–143): On `init`, reads `torob_scraper_cron_jobs` option. For each job, registers a hook `torob_scraper_run_job_{id}`. The schedule is `torob_custom_{job_id}` (registered via `cron_schedules` filter in `functions-cron.php`).

### 7.2 Job Execution

When a custom cron job fires:

```
torob_scraper_run_job_{id}
  → Reads scrap list IDs from job config
  → Collects all product IDs from all assigned lists
  → Deduplicates and casts to int
  → Switches on action_type:
      'check'       → torob_scraper_check_prices_for_ids($product_ids)
      'apply'       → torob_scraper_apply_prices_for_ids($product_ids)
      'check_apply' → check → sleep(10) → apply
  → Updates job's last_run timestamp
```

### 7.3 Check Function (`torob_scraper_check_prices_for_ids`)

- Processes only `simple` and `variable` products (line 221).
- Does **NOT** process individual `variation` type products.
- For each product: reads `_torob_scraper_link`, calls `torob_scraper_get_price($link)`, stores result in `_torob_scraper_cheapest_price`.
- If the product list contains variation IDs (not their parent), they are **silently skipped**.

### 7.4 Apply Function (`torob_scraper_apply_prices_for_ids`)

- Processes `simple`, `variable`, and `variation` types.
- Has a `processed_ids` deduplication array to prevent double-processing.
- For `variable`: iterates children, applies to each variation. **Parent fallback is COMMENTED OUT** (lines 133–155).
- For `variation`: reads cheapest from parent, applies to the variation.
- Has `if ($suggested > 0)` guard for simple and individual variation paths, but **NOT** for the variable → variation loop.

### 7.5 The `sleep(10)` in `check_apply`

Line 122 of `torob-scraper.php`: `sleep(10)` between check and apply. This is a known performance concern — it blocks the cron process for 10 seconds. For large product lists, the total execution time could exceed PHP's `max_execution_time`.

### 7.6 Legacy Auto-Update (`updater.php`)

`torob_scraper_run_auto_update()` iterates ALL published products with a Torob link and updates `_torob_scraper_cheapest_price`. It does NOT apply prices. This is the "daily update" that runs via `torob_scraper_cron_event`.

**Note:** This function loads ALL products into memory (`posts_per_page => -1`). For a large store, this could cause memory exhaustion.

---

## 8. Variable Product Handling

### 8.1 Cheapest Price Storage

- The `_torob_scraper_cheapest_price` is stored on the **parent** product.
- Each variation reads the parent's cheapest price: `get_post_meta($parent_id, '_torob_scraper_cheapest_price', true)`.
- Min price and discount are per-variation: `_torob_scraper_min_price` and `_torob_scraper_discount` on the variation post.

### 8.2 Parent Fallback Discrepancy

| Path | Parent Fallback | Status |
|------|----------------|--------|
| **Cron apply** (`functions-cron.php` lines 133–155) | If no variations updated, apply to parent | **COMMENTED OUT** |
| **AJAX apply** (`ajax-handler.php` lines 209–255) | If no variations updated, apply to parent | **ACTIVE** |

**Impact:** A variable product with no valid variations (e.g., all variations are not type `variation`) will:
- Via cron: **No price change** (parent fallback disabled)
- Via AJAX: **Parent price updated** (parent fallback active)

### 8.3 Dashboard Table Guard Bug

**File:** `dashboard-products-table.php` line 344–351

```php
$price = $type === 'variable' 
    ? torob_scraper_get_variable_product_price($product) 
    : (float) $product->get_regular_price();

// ...
$suggested = (
    $cheapest > 0 &&
    $cheapest != $product->get_regular_price() &&  // ← BUG: uses parent price
    $cheapest >= 0.8 * $min_price
) ? max($min_price, $cheapest - $discount) : null;
```

For variable products, `$price` is the computed default/cheapest variation price, but the guard compares `$cheapest` against `$product->get_regular_price()` (the parent's regular price, which is often 0 or a different value).

**Impact:** If the parent's `get_regular_price()` is 0 (common for variable products), the guard `cheapest != 0` is always true for positive cheapest, effectively disabling the "no change" condition. The suggested price is always calculated, even when the Torob price equals the actual variation price.

---

## 9. Edge Cases

### 9.1 Free Products (price = 0)

| Scenario | Behavior |
|----------|----------|
| Simple, price=0, cheapest=50000, min=0 | Guard passes. `suggested = max(0, 50000-discount)`. Cron: applies if > 0. AJAX: applies. |
| Simple, price=0, cheapest=0 | Guard fails. `suggested = 0`. Cron: skips. AJAX: `set_regular_price(0)` (no-op). |
| Variation, price=0, cheapest=50000, min=0 | Guard passes. Cron variable loop: no `>0` check → applies. |

### 9.2 Missing Torob Link

- `torob_scraper_get_price('')` → proxy error → returns `false`.
- Check: skips product (no meta update).
- Apply: uses **last known** `_torob_scraper_cheapest_price` (potentially stale).

### 9.3 Stale Cheapest Price

- `_torob_scraper_cheapest_price` has **no TTL or expiration**.
- AJAX "apply" does NOT check first — uses existing meta.
- Cron `apply` does NOT check first.
- Cron `check_apply` does check first (mitigates staleness).

### 9.4 Negative or Zero Discount

- If discount = 0: apply uses `max(min, cheapest)`, display uses `max(min, cheapest - 10000)`.
- If discount is negative (direct DB manipulation): `cheapest - (-5000) = cheapest + 5000`. No validation prevents this.

### 9.5 Min Price = 0 (No Fallback Available)

- Free product with no min set: fallback returns 0, min = 0.
- 20% guard: `cheapest >= 0` → always true. **Guard is effectively disabled.**
- Formula: `max(0, cheapest - discount)` = `cheapest - discount` (if positive).

### 9.6 Proxy Failure

- Returns `false` on any failure. No alert to admin.
- Apply uses last known (potentially stale) value.

### 9.7 Duplicate Product IDs in List

- **Cron:** `processed_ids` prevents double-processing.
- **AJAX:** No deduplication. Parent + variation both selected → double processing.

### 9.8 The `suggested > 0` Check Asymmetry

| Path | Has `suggested > 0` check? |
|------|---------------------------|
| Cron — simple product | **Yes** (line 44) |
| Cron — variable → variation loop | **No** |
| Cron — individual variation | **Yes** (line 179) |
| AJAX — all paths | **No** |

---

## 10. Findings Summary

| ID | Severity | Finding | Location(s) |
|----|----------|---------|-------------|
| **BL-01** | **High** | Apply paths do not fall back to global `torob_scraper_competitive_discount` option; display paths do. Suggested price shown ≠ price applied when per-product discount is unset. | `functions-cron.php`, `ajax-handler.php` vs. `meta-box.php`, `dashboard-products-table.php`, `variation-row-renderer.php` |
| **BL-02** | **High** | Meta-box display uses inverted guard logic vs. apply paths. When Torob price > current price, meta-box shows "keep current" but apply would raise the price. | `meta-box.php` lines 68–71, 95–99 vs. `functions-cron.php` lines 34–42 |
| **BL-03** | **High** | Dashboard table guard for variable products compares `cheapest` against parent's `get_regular_price()` instead of the computed variation price. | `dashboard-products-table.php` line 351 |
| **BL-04** | **Medium** | Cron path has variable-product parent fallback commented out; AJAX path has it active. Same product, different behavior. | `functions-cron.php` lines 133–155 vs. `ajax-handler.php` lines 209–255 |
| **BL-05** | **Medium** | Currency rate read from 3 different sources. Could return different values. | `functions-cron.php`, `meta-box.php`, `min-prices.php` |
| **BL-06** | **Medium** | Meta-box displays min price as "suggested" when no Torob data exists (cheapest = 0). Both simple and variation branches are affected. Variation guard additionally lacks explicit `cheapest > 0` condition. | `meta-box.php` lines 68–71, 95–99 |
| **BL-07** | **Medium** | Currency product price changes are not recorded in the production log (`torob_scraper_log_apply`) in any path. In the Cron path, the debug log (`torob_scraper_log_debug_apply`) is also not called for currency products (both calls are inside the `else` branch). In the AJAX path, the debug log is called for all products but only writes when debug mode is enabled. | `functions-cron.php` lines 52–68, 109–125; `ajax-handler.php` lines 89–103, 181–195 |
| **BL-08** | **Low** | Rounding strategy inconsistent: `round()`, `intval()`, `round($x, -3)`. | `pricing-helpers.php`, `min-prices.php`, `dashboard-page.php` |
| **BL-09** | **Low** | JS scrap-list "Apply" uses hardcoded `min=0`, `discount=10000`. | `admin-scripts.js` lines 232–234 |
| **BL-10** | **Low** | `sleep(10)` in cron `check_apply` blocks execution. | `torob-scraper.php` line 122 |
| **BL-11** | **Low** | `torob_scraper_run_auto_update()` loads all products into memory. | `updater.php` line 13 |
| **BL-12** | **Low** | No deduplication in AJAX apply path. | `ajax-handler.php` |
| **BL-13** | **Low** | `wcpm_get_price_type()` uses wrong prefix and mixed-language return values. | `dashboard-products-table.php` lines 300–332 |
| **BL-14** | **Info** | Global option `torob_scraper_competitive_discount` overwritten on every product save. Display-only effect. | `meta-box.php` line 130 |
| **BL-15** | **Info** | `_torob_scraper_cheapest_price` has no TTL. Stale data used by apply paths. | All apply paths |

---

## 11. Recommendations

### Priority 1 — Correctness (Display ≠ Apply)

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R1 | **Unify the guard condition** across all paths. The apply paths' guard should be the single source of truth. Display paths should use the same guard and the same "if pass → calculate, if fail → show current price" logic. | BL-02, BL-03, BL-06 |
| R2 | **Add global discount fallback to apply paths, distinguishing absent meta from explicit zero.** In `functions-cron.php` and `ajax-handler.php`, check whether `_torob_scraper_discount` meta is empty/absent (not merely falsy). Only fall back to the global option when no value has been stored. An explicitly stored zero must be respected as "no discount." Example: `$raw = get_post_meta($id, '_torob_scraper_discount', true); $discount = ($raw === '' || $raw === null) ? (float) get_option('torob_scraper_competitive_discount', 10000) : (float) $raw;` | BL-01 |
| R3 | **Fix dashboard table guard for variable products.** Change `$cheapest != $product->get_regular_price()` to `$cheapest != $price` (the computed variation price). | BL-03 |

### Priority 2 — Consistency

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R4 | **Unify the variable-product parent fallback.** Either enable it in both paths or disable it in both. | BL-04 |
| R5 | **Unify the currency rate source.** Create a single helper function that all paths use. | BL-05 |
| R6 | **Add `cheapest > 0` to the meta-box variation guard.** | BL-06 |
| R7 | **Add production logging for currency product price changes in all apply paths.** At minimum, move the Cron debug log call outside the `else` branch to match AJAX behavior, and add a `torob_scraper_log_apply()` call (or equivalent) for currency products. | BL-07 |

### Priority 3 — Robustness

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R8 | **Standardize rounding.** Use `intval(round($value))` for Toman, `round($value, 2)` for currency. Eliminate `round($x, -3)`. | BL-08 |
| R9 | **Remove hardcoded values from JS.** Scrap-list "Apply" should read actual product settings. | BL-09 |
| R10 | **Replace `sleep(10)`** with a non-blocking mechanism or configurable value. | BL-10 |
| R11 | **Add pagination to `torob_scraper_run_auto_update()`.** Process in batches of 50–100. | BL-11 |
| R12 | **Add deduplication to the AJAX apply path.** | BL-12 |

### Priority 4 — Code Quality

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R13 | **Rename `wcpm_get_price_type()`** to `torob_scraper_get_price_type()`. Standardize return values. | BL-13 |
| R14 | **Extract the pricing formula into a single shared function** that all 14 formula expressions call. | All |
| R15 | **Add a TTL or timestamp** to `_torob_scraper_cheapest_price`. | BL-15 |

---

## 12. Data Flow Summary

```
PRICE RETRIEVAL
  torob_scraper_get_price($link)
    → Proxy round-robin (torob_scraper_crawl_services option)
    → Returns int (Toman) or false
    → Stored in: _torob_scraper_cheapest_price (parent product)

PRICE CALCULATION
  Inputs:
    min_price     = _torob_scraper_min_price (or fallback 99%)
    cheapest      = _torob_scraper_cheapest_price
    discount      = _torob_scraper_discount (apply: no fallback)
                         (display: falls back to global option)
    current_price = _regular_price (or variation price)

  Guard: cheapest > 0 && cheapest != current && cheapest >= 0.8*min
  Formula: suggested = max(min, cheapest - discount)
  Guard fail: suggested = current_price (apply) / null (display)

PRICE APPLICATION
  Toman product:
    $product->set_regular_price($suggested)
    $product->save()
    torob_scraper_log_apply()

  Currency product:
    $currency_price = round($suggested / $rate, 2)
    update_post_meta(_mnswmc_regular_price, $currency_price)
    (NO save, NO production log — currency plugin handles Toman sync)
    Cron: NO debug log either (both log calls inside else branch)
    AJAX: debug log IS called (outside if/else), writes only in debug mode
```

---

## 13. Verification Status

| Item | Status |
|------|--------|
| All 14 formula expressions identified | ✅ Verified via regex search + manual reading |
| Guard conditions compared | ✅ Verified by reading each location in context |
| Discount sourcing traced | ✅ Verified by reading all `get_post_meta` / `get_option` calls |
| Currency rate sources traced | ✅ Verified by reading all rate-reading code |
| Cron execution path traced | ✅ Verified from bootstrap through `functions-cron.php` |
| AJAX execution path traced | ✅ Verified from JS through `ajax-handler.php` |
| Edge cases analyzed | ✅ Static analysis only — not live-tested |
| Live verification | ❌ Not performed (read-only static audit) |

---

## 14. Related Reports

- Stage 2.1: `reports/audits/2026-12-27-source-inventory.md`
- Stage 2.2: `reports/audits/2026-12-27-security-audit.md`

---

*End of report.*