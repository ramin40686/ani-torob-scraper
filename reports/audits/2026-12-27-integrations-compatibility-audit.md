# Stage 2.5 — Integrations & Compatibility Audit

**Date:** 2026-12-27 (initial) / 2026-12-28 (evidence review with Navasan/Navasan Lite source)
**Branch:** `chore/technical-audit-roadmap`
**HEAD:** `9a0a134` (source-code baseline)
**Scope:** Navasan/Navasan Lite integration behavior and WordPress/WooCommerce/PHP compatibility of the Ani Torob Scraper plugin.
**Method:** Static code reading of all 17 PHP source files and 2 JS files. Cross-referenced with Stage 2.2 (Security), 2.3 (Business Logic), and 2.4 (Hooks/API/Cron) audit reports. Navasan (v7.12.0) and Navasan Lite (v1.2.4) source archives inspected on 2026-12-28. No log file contents inspected. No live-site testing.

---

## 1. Executive Summary

The plugin integrates with Navasan (mnswmc) currency plugin through **direct post-meta reads and writes** using the `_mnswmc_*` meta key namespace. There is **no plugin detection mechanism** — the plugin does not check whether Navasan or Navasan Lite is installed or active. Currency product behavior is gated entirely by the presence of `_mnswmc_active = 'yes'` on a product.

**Key findings:**

- **No plugin detection:** The plugin never calls `is_plugin_active()`, `file_exists()`, or `plugin_basename()` to detect Navasan/Navasan Lite. It assumes the `mnswmc` post type and `_mnswmc_*` meta keys exist if they are present in the database.
- **Navasan Lite compatibility confirmed:** Source inspection (2026-12-28) confirms Navasan Lite uses the identical CPT (`mnswmc`) and meta key contract. The two plugins are mutually exclusive (only one can be active). Main Navasan's product meta keys are inferred (encrypted code).
- **Reciprocal metadata dependency:** Navasan Lite directly reads and writes Torob Scraper's `_torob_scraper_min_price` and `_torob_scraper_min_price_currency` meta keys during its repricing process. No event/action communication exists between the plugins.
- **Toman-only operation works without Navasan:** The Toman pricing path is fully independent of the currency plugin.
- **Currency price application bypasses WooCommerce API:** For currency products, the plugin writes `_mnswmc_regular_price` directly via `update_post_meta()` without calling `set_regular_price()` or `save()`. Navasan Lite's downstream repricing compensates with proper WC API usage.
- **No version declarations:** The plugin header lacks `Requires at least`, `WC requires at least`, `WC tested up to`, and `Requires PHP`.
- **No HPOS declaration:** Not directly relevant (product-only plugin) but WooCommerce's compatibility checker will flag it as untested.
- **All WooCommerce API usage is stable:** No deprecated methods found.
- **Main Navasan's product integration is encrypted:** `WooCommerce.php`, `Helpers.php`, and `Settings.php` are ionCube-protected. The Toman sync mechanism for main Navasan remains `[UNVERIFIED]`.

| Severity | INT Findings | COMPAT Findings |
|----------|:------------:|:---------------:|
| High | 0 | 0 |
| Medium | 6 | 1 |
| Low | 4 | 4 |
| Informational | 1 | 5 |

---

## 2. Scope and Methodology

### 2.1 In Scope

| Area | Files Examined |
|------|---------------|
| Navasan meta contract | All files reading/writing `_mnswmc_*` meta keys |
| Plugin detection | All 17 PHP files (searched for `is_plugin_active`, `file_exists`, `plugin_basename`) |
| Currency rate sourcing | `functions-cron.php`, `ajax-handler.php`, `meta-box.php`, `min-prices.php`, `dashboard-page.php`, `variation-row-renderer.php`, `dashboard-general-tab.php` |
| Admin notice | `ajax-handler.php:4-27` |
| Dashboard currency settings | `dashboard-general-tab.php:34-53` |
| POST handler currency writes | `dashboard-page.php:155-211` |
| Plugin header | `torob-scraper.php:1-7` |
| WooCommerce API usage | All files calling `wc_get_product`, `set_regular_price`, `get_children`, `is_type`, `get_available_variations`, `get_default_attributes` |
| PHP syntax | All 17 PHP files |

### 2.2 Out of Scope

- Live-site testing
- Log file contents (project rule: absolute restriction)
- Third-party proxy service behavior
- Main Navasan's encrypted WooCommerce integration (`WooCommerce.php`, `Helpers.php`, `Settings.php` are ionCube-protected)

### 2.3 Evidence Standard

| Label | Meaning |
|-------|---------|
| `[STATIC CODE EVIDENCE]` | Finding is based on source-code reading only. |
| `[LIVE-VERIFIED]` | Finding was verified against a running site. (Not used in this audit.) |

---

## 3. Navasan Integration Architecture

### 3.1 Meta Key Contract

The plugin interacts with Navasan exclusively through the following post-meta keys:

| Meta Key | Direction | Purpose | Used In |
|----------|-----------|---------|---------|
| `_mnswmc_active` | Read + Write | Gate: `'yes'` = currency product | All apply/display paths |
| `_mnswmc_currency_id` | Read + Write | Post ID of the currency (CPT `mnswmc`) | All currency paths |
| `_mnswmc_currency_value` | Read | Exchange rate (Toman per unit) | Apply paths, display paths |
| `_mnswmc_rate` | Read | Fallback rate key | Display paths only |
| `_mnswmc_regular_price` | Write | Price in currency units (2 decimals) | Apply paths, POST handler |
| `_mnswmc_dependence_type` | Read + Write | `'simple'` or other | POST handler, dashboard settings |

Additionally, the plugin reads the `mnswmc` post type directly via `$wpdb` queries:

| Query | File:Line | Purpose |
|-------|-----------|---------|
| `SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'mnswmc' AND post_status = 'publish'` | `ajax-handler.php:8-15` | Admin notice: find first currency |
| `SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'mnswmc' AND post_status = 'publish'` | `dashboard-general-tab.php:36-41` | Settings: currency dropdown |
| `SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_mnswmc_dependence_type'` | `dashboard-general-tab.php:44-49` | Settings: dependence type dropdown |

And one option:

| Option | File:Line | Purpose |
|--------|-----------|---------|
| `mnswmc_currency_rates` | `min-prices.php:10` | Bulk rate-based min price update |

### 3.2 Currency Product Detection Flow

```
Product ID
  → get_post_meta($id, '_mnswmc_active', true) === 'yes' ?
      YES → Currency product path
        → get_post_meta($id, '_mnswmc_currency_id', true)
        → get_post_meta($currency_id, '_mnswmc_currency_value', true)
        → [display paths only] fallback: get_post_meta($currency_id, '_mnswmc_rate', true)
        → [min-prices.php only] get_option('mnswmc_currency_rates')
      NO  → Toman product path
        → $product->set_regular_price($suggested)
        → $product->save()
```

### 3.3 Currency Price Application (Apply Paths)

Both apply paths (Cron and AJAX) use identical logic for currency products:

```php
$is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
$currency_id = get_post_meta($id, '_mnswmc_currency_id', true);
$rate = $currency_id ? (float)get_post_meta($currency_id, '_mnswmc_currency_value', true) : 0;

if ($is_currency_based && $rate > 0) {
    $price_in_currency = round($suggested / $rate, 2);
    update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
    // NO $product->save(), NO torob_scraper_log_apply()
} else {
    $product->set_regular_price($suggested);
    $product->save();
    torob_scraper_log_apply($id, $suggested);
}
```


### 3.4 Verified Integration Contracts (Source-Code Evidence)

**Evidence source:** Owner-provided plugin archives inspected on 2026-12-28.

#### Navasan (MNS Navasan v7.12.0)

| Attribute | Value |
|-----------|-------|
| Plugin file | `mns-woocommerce-rate-based-products/mns-woocommerce-rate-based-products.php` |
| Author | Hooman Mansuri |
| CPT | `mnswmc` (Currency), `mnswmc-formula` (Formula), `mnswmc-chart` (Chart) |
| Text Domain | `mnswmc` |
| DB Prefix | `mnswmc` |
| Namespace | `MNS\Navasan\Includes` |
| WC requires at least | 7.0.0 |
| WC tested up to | 8.6.0 |
| Requires PHP | 7.4.0 |

**Readable files:** Main file, `Core.php`, `PostTypes.php`, `MetaBoxes.php`, `Options.php`, `Autoloader.php`, `Requirements.php`, all rate webservice classes.

**Encrypted (ionCube) files:** `WooCommerce.php` (product price integration), `Helpers.php` (utility functions), `Settings.php` (admin settings). The product-price handling logic is **not inspectable**.

**Currency meta keys (on `mnswmc` posts, from `MetaBoxes.php`):** `_mnswmc_currency_value`, `_mnswmc_currency_rate_symbol`, `_mnswmc_currency_calculation_type`, `_mnswmc_currency_formula_text`, `_mnswmc_currency_profit`, `_mnswmc_currency_fee`, `_mnswmc_currency_ratio`, `_mnswmc_currency_fixed`, `_mnswmc_currency_update_type`, `_mnswmc_currency_relation`, `_mnswmc_currency_connection`, `_mnswmc_currency_operation`, `_mnswmc_currency_calculation_order`, `_mnswmc_currency_lowest_rate`, `_mnswmc_currency_round_value`, `_mnswmc_currency_round_type`, `_mnswmc_currency_round_side`.

**Product meta keys:** The product-level meta keys (`_mnswmc_active`, `_mnswmc_currency_id`, `_mnswmc_regular_price`, `_mnswmc_dependence_type`) are handled in the encrypted `WooCommerce.php`. Their existence and naming are **confirmed for Navasan Lite** (readable source) and **inferred for main Navasan** based on: (1) Navasan Lite's explicit documentation of the "main Navasan data contract" in its source comments, (2) Torob Scraper's own usage of these keys, and (3) the shared CPT (`mnswmc`) registered in main Navasan's readable `PostTypes.php`. Direct verification in main Navasan's product code is **not possible** due to ionCube encryption.

**HPOS declaration:** Not visible in readable files. May exist in encrypted `WooCommerce.php`. `[UNVERIFIED]`

#### Navasan Lite (Ani Navasan Lite v1.2.4)

| Attribute | Value |
|-----------|-------|
| Plugin file | `ani-navasan-lite/ani-navasan-lite.php` |
| Author | ramin4068@gmail.com (same as Torob Scraper) |
| CPT | `mnswmc` (Currency) — **same as main Navasan** |
| Text Domain | `ani-navasan-lite` |
| Requires PHP | 7.4 |
| WC requires at least | 9.6.2 |
| WC tested up to | 11.2.2 |
| HPOS | `FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true)` on `before_woocommerce_init` |

**All source files are readable.** No encryption.

**Key architectural facts:**
- **Mutual exclusion:** Navasan Lite deactivates itself if main Navasan is active.
- **Migration on activation:** Migrates `_mnswmc_rate` → `_mnswmc_currency_value` and `_mnswmc_dependence_type` value `variable` → `advanced`.
- **Currency rate source:** `_mnswmc_currency_value` (primary), `_mnswmc_rate` (fallback).
- **Toman price calculation:** `price_tmn = round_to_thousand(price_currency × rate)` where `round_to_thousand()` rounds to nearest 1000 Toman.
- **WooCommerce API usage:** `set_regular_price()`, `set_sale_price()`, `set_price()`, `save()`, `WC_Product_Variable::sync()`.
- **Repricing system:** Batch processing with DB locks, checkpoints, watchdog cron, and retry logic. Triggered by `ani_navasan_lite_recalc_currency` action on rate change.
- **WooCommerce hooks used:** `woocommerce_product_options_pricing`, `woocommerce_admin_process_product_object`, `woocommerce_product_after_variable_attributes`, `woocommerce_save_product_variation`, `save_post_product`, `save_post_mnswmc`.

**Product meta keys (confirmed for Navasan Lite; inferred for main Navasan):**

| Meta Key | Purpose |
|----------|---------|
| `_mnswmc_active` | `'yes'`/`'no'` — currency product gate |
| `_mnswmc_currency_id` | Post ID of the currency (`mnswmc`) |
| `_mnswmc_regular_price` | Price in currency units (2 decimals) |
| `_mnswmc_sale_price` | Sale price in currency units (2 decimals) |
| `_mnswmc_dependence_type` | `'simple'` or `'advanced'` |

**Torob Scraper meta keys (directly referenced by Navasan Lite):**

| Meta Key | Direction | Context |
|----------|-----------|---------|
| `_torob_scraper_min_price` | Read + Write | `ani_navasan_reprice_product()` syncs Toman min price from currency |
| `_torob_scraper_min_price_currency` | Read | Source for Toman min price calculation |

---

## 4. Integration Findings

### INT-01: No Plugin Detection for Navasan/Navasan Lite

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All 17 PHP files (absence confirmed) |

**Severity justification:** Initially assessed as High. Revised to Medium because: (1) the impact requires a specific precondition — a product must have `_mnswmc_active = 'yes'` AND the currency plugin must be absent; (2) the admin receives a site-wide warning notice (INT-07) that no currency is found; (3) the condition is recoverable (admin can revert products to Toman or reinstall the currency plugin); (4) Toman-only operation (the primary use case per P03) is unaffected. The absence of detection is an architectural gap, not a data corruption or security vulnerability.

**Evidence:** A regex search for `is_plugin_active`, `file_exists.*plugin`, `plugin_basename`, and `did_action.*plugins_loaded` across all source files returns **zero hits**. The plugin has no mechanism to determine whether Navasan or Navasan Lite is installed or active.

**Behavior when Navasan is absent:**
- The `admin_notices` handler (`ajax-handler.php:4-27`) queries `post_type = 'mnswmc'` — returns no rows → displays "هیچ ارزی برای نوسان یافت نشد" (No currency found for Navasan) on **every admin page**.
- The dashboard general tab currency dropdown is empty.
- Products with `_mnswmc_active = 'yes'` (from a previous Navasan installation) are still treated as currency products. The apply path reads `_mnswmc_currency_id` → gets a post ID → reads `_mnswmc_currency_value` → if the post still exists in the database, the rate is read and the currency price is written. **The plugin will write to `_mnswmc_regular_price` even though no currency plugin is active to process it.**

**Behavior when Navasan is present (Torob Scraper side only):**
- The `mnswmc` CPT exists, currencies are registered as posts.
- The admin notice shows the first currency and its rate.
- Currency products follow the expected code path within Torob Scraper: the currency price is calculated and written to `_mnswmc_regular_price`.
- **Downstream processing by the currency plugin:** Navasan Lite's repricing system (`ani_navasan_reprice_product()`) reads `_mnswmc_regular_price`, calculates the Toman price, and uses `set_regular_price()` + `save()` to update the product. This is **verified** from Navasan Lite source. For main Navasan, the Toman sync mechanism is `[UNVERIFIED]` (encrypted code).

**Impact:** The plugin cannot distinguish between "Navasan is not installed" and "Navasan is installed but no currencies are registered." In the first case, writing to `_mnswmc_regular_price` is a no-op (no plugin will process it), but the Toman price is also not updated — the product is in a **limbo state** where neither price is maintained.

**Recommendation:** Add a plugin detection check (e.g., `is_plugin_active('navasan/navasan.php')` or check for the `mnswmc` post type registration via `post_type_exists('mnswmc')`). When the currency plugin is absent, either:
- Fall back to Toman pricing for all products, or
- Display a clear admin notice that currency products will not be updated.

---

### INT-02: No Distinct Handling for Navasan Lite

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All source files (absence confirmed) |

**Evidence:** A regex search for `navasan_lite`, `navasan-lite`, `ani-navasan-lite`, `نوسان لایت`, and `Navasan Lite` across all source files returns **zero hits**. The only references to Navasan Lite are in documentation files (`clinerules/project-rules.md`, `PROJECT-ROADMAP.md`).

**Analysis (updated 2026-12-28 with source evidence):** Navasan Lite source code has been inspected. It uses the **same** CPT (`mnswmc`) — verified in both plugins' readable source — and the **same** product meta keys (`_mnswmc_active`, `_mnswmc_currency_id`, `_mnswmc_currency_value`, `_mnswmc_regular_price`, `_mnswmc_dependence_type`) that Torob Scraper expects. The compatibility contract is **confirmed for Navasan Lite**. For main Navasan, the CPT is confirmed (readable `PostTypes.php`), but the product meta keys are in encrypted code and are **inferred** from Navasan Lite's documented contract and Torob Scraper's own usage.

**Differences between Navasan and Navasan Lite that affect Torob Scraper:**

| Difference | Impact on Torob Scraper |
|-----------|------------------------|
| Navasan Lite adds `_mnswmc_sale_price` | No impact — Torob Scraper does not use this key |
| Navasan Lite rounds Toman prices to nearest 1000 | No impact — Torob Scraper writes currency price, not Toman |
| Navasan Lite directly reads/writes `_torob_scraper_min_price` and `_torob_scraper_min_price_currency` | **Reciprocal metadata dependency** — Navasan Lite syncs Torob Scraper's Toman min price from the currency min price on rate changes |
| Navasan Lite fires `ani_navasan_lite_recalc_currency` on rate change | Torob Scraper does not listen for this action (see INT-11) |
| Navasan Lite has mutual exclusion with main Navasan | No impact — only one can be active at a time |
| Main Navasan's product integration is ionCube-encrypted | `[UNVERIFIED]` — cannot confirm main Navasan's Toman sync mechanism |

**Residual risk:** The plugin does not detect which specific currency plugin is active. If a future version of either plugin changes the meta key contract, the integration will silently break. The current contract match is verified for the specific versions inspected (Navasan v7.12.0, Navasan Lite v1.2.4).

**Recommendation:** Document the exact meta key contract that both Navasan and Navasan Lite must fulfill. Add a compatibility check that verifies the expected post type and meta keys exist when the plugin is activated.

---

### INT-03: Currency Product Detection Relies on Single Meta Key Without Plugin-Active Guard

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `functions-cron.php:45`, `ajax-handler.php:83`, `variation-row-renderer.php:34,49`, `dashboard-page.php:161` |
| **Relationship** | Specific consequence of INT-01 (no plugin detection) |

**Evidence:** All currency product detection uses the same single check:
```php
$is_currency_based = get_post_meta($id, '_mnswmc_active', true) === 'yes';
```

There is no secondary check for whether the currency plugin is actually active. If `_mnswmc_active` is set to `'yes'` but the currency plugin is deactivated or uninstalled:
- The product is treated as currency-based.
- The apply path writes to `_mnswmc_regular_price` (no-op if no plugin processes it).
- The Toman price is **not updated** (the `else` branch with `set_regular_price()` is skipped).
- The product's price becomes stale.

**Impact:** A product can be "stuck" in currency mode with no active currency plugin to maintain its Toman price. The admin has no indication that the Toman price is not being updated.


---

### INT-04: Currency Rate Read from Three Different Sources

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `functions-cron.php:47`, `ajax-handler.php:85`, `meta-box.php` (display), `min-prices.php:10`, `dashboard-page.php:194-196`, `variation-row-renderer.php:58-60` |
| **Cross-reference** | BL-05 (Business Logic Audit) |

**Evidence:** Three different sources are used to read the currency exchange rate:

| # | Source | Used In | Fallback? |
|---|--------|---------|-----------|
| 1 | `get_post_meta($currency_id, '_mnswmc_currency_value', true)` | Apply paths (cron, AJAX), POST handler | Primary |
| 2 | `get_post_meta($currency_id, '_mnswmc_rate', true)` | Display paths (meta-box, variation-row-renderer, dashboard-page) | Fallback when #1 is empty |
| 3 | `get_option('mnswmc_currency_rates')` (serialized array) | `min-prices.php` → `torob_get_current_rate()` | Independent (bulk operations) |

**Impact:** Different code paths may read different rate values:
- Apply paths use source #1 only. If `_mnswmc_currency_value` is empty, `$rate = 0` and the product falls back to Toman pricing.
- Display paths use source #1 with fallback to #2. If #1 is empty but #2 has a value, the display shows a currency price but the apply path would use Toman pricing.
- Bulk min-price operations use source #3 (a global option), which may differ from the per-currency rate in #1/#2.

**Recommendation:** Create a single helper function `torob_scraper_get_currency_rate($currency_id)` that all paths use, with a consistent fallback chain.

---

### INT-05: Currency ID Resolution Inconsistency Between Apply and Display Paths

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | Apply: `functions-cron.php:46`, `ajax-handler.php:84` vs. Display: `variation-row-renderer.php:52-54`, `dashboard-page.php:166-171` |

**Evidence:**

| Path | Currency ID Resolution | Fallback |
|------|----------------------|----------|
| Apply (Cron) | `get_post_meta($id, '_mnswmc_currency_id', true)` | **None** — if empty, `$rate = 0`, falls to Toman |
| Apply (AJAX) | `get_post_meta($id, '_mnswmc_currency_id', true)` | **None** — same as Cron |
| Display (variation row) | `get_post_meta($id, '_mnswmc_currency_id', true)` | `get_option('torob_scraper_default_currency_id', '')` |
| Display (POST handler) | `get_post_meta($id, '_mnswmc_currency_id', true)` | `get_option('torob_scraper_default_currency_id', '')` |

**Impact:** A product with `_mnswmc_active = 'yes'` but no `_mnswmc_currency_id` meta:
- **Apply path:** Treated as Toman (rate = 0 → `set_regular_price()` called).
- **Display path:** Shows currency UI with the default currency (if `torob_scraper_default_currency_id` is set).

This creates a **display/apply mismatch**: the admin sees a currency price in the UI, but the apply operation updates the Toman price.

**Recommendation:** Unify the currency ID resolution. Either both paths use the fallback, or neither does.

---

### INT-06: Currency Price Application Bypasses WooCommerce Product API

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `functions-cron.php:49-51`, `ajax-handler.php:86-88` |

**Evidence:** For currency products, the apply path writes directly to post meta:
```php
update_post_meta($id, '_mnswmc_regular_price', $price_in_currency);
```

It does **not** call:
- `$product->set_regular_price()` — WooCommerce's price setter
- `$product->save()` — WooCommerce's persistence method
- `torob_scraper_log_apply()` — the plugin's own production log

**Consequences:**
1. **WooCommerce price cache is not invalidated.** If WooCommerce or a caching plugin caches product prices, the cached Toman price remains stale.
2. **No `woocommerce_product_set_price` hook fires.** Other plugins that listen for price changes are not notified.
3. **No production log entry.** Currency price changes are invisible in the plugin's log (cross-reference BL-07).
4. **Toman price is not updated by Torob Scraper.** By design (decision P03), the currency plugin is responsible for Toman sync.

**Downstream verification (2026-12-28):** Navasan Lite's `ani_navasan_reprice_product()` function **does** use the proper WooCommerce API (`set_regular_price()`, `set_sale_price()`, `save()`) when it syncs the Toman price from the currency price. It also calls `WC_Product_Variable::sync()` for variation products. This confirms that the "bypass" in Torob Scraper is compensated by the downstream plugin's correct API usage. For main Navasan, the Toman sync mechanism is `[UNVERIFIED]` (encrypted code).

**Recommendation:** This is by design per the integration contract. However, the absence of logging (point 3) should be addressed. At minimum, add a log entry for currency price changes.

---

### INT-07: Admin Notice Queries `mnswmc` CPT on Every Admin Page

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `ajax-handler.php:4-27` |
| **Cross-reference** | H-04 (Hooks Audit), SEC-013 (Security Audit) |

**Evidence:** The `admin_notices` handler executes a raw `$wpdb` query on **every admin page load** for **all admin users**:
```sql
SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'mnswmc' AND post_status = 'publish' ORDER BY ID ASC LIMIT 1
```

If no `mnswmc` post exists (Navasan not installed or no currencies registered), a warning notice is displayed on every admin page.

**Impact:**
- Performance: One lightweight DB query per admin page load. Negligible for a single query, but unnecessary for pages unrelated to the plugin.
- UX: The warning "هیچ ارزی برای نوسان یافت نشد" is displayed on **all** admin pages (Dashboard, Posts, Users, etc.), not just the plugin's pages. This is noisy and potentially confusing for admins who are not working with the plugin.
- For Toman-only operation (no Navasan installed), this warning is permanently visible and provides no actionable information.


---

### INT-08: Dashboard General Tab Queries `mnswmc` CPT and `_mnswmc_dependence_type` Meta

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `dashboard-general-tab.php:34-53` |

**Evidence:** The general settings tab executes two raw `$wpdb` queries:
1. `SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'mnswmc' AND post_status = 'publish'` — populates the currency dropdown.
2. `SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_mnswmc_dependence_type' AND meta_value <> ''` — populates the dependence type dropdown.

**Behavior when Navasan is absent:**
- Currency dropdown: empty (no options).
- Dependence type dropdown: shows only `'simple'` (hardcoded fallback at line 50-52).
- The settings form is still functional for Toman-only settings (daily update toggle, fallback min percent, competitive discount).

**Impact:** No functional breakage. The currency-related fields are simply non-functional. The admin may be confused by empty dropdowns.

**Recommendation:** Hide the currency-related fields when no `mnswmc` posts exist, or display a hint that Navasan is required.

---

### INT-09: Dashboard Page POST Handler Writes `_mnswmc_*` Meta Directly

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `dashboard-page.php:157-211` |
| **Cross-reference** | SEC-014 (Security Audit — unauthenticated access) |

**Evidence:** When the admin changes a product's price type to "currency" via the dashboard, the POST handler directly writes to Navasan's meta keys:
```php
update_post_meta($product_id, '_mnswmc_active', 'yes');
update_post_meta($product_id, '_mnswmc_currency_id', $currency_id);
update_post_meta($product_id, '_mnswmc_dependence_type', $dependence_type);
update_post_meta($product_id, '_mnswmc_regular_price', $new_currency_price);
```

When changed back to "toman":
```php
delete_post_meta($product_id, '_mnswmc_active');
```

**Analysis:** This is a direct write to another plugin's data model without going through Navasan's API (if one exists). If Navasan has validation, side effects, or hooks triggered by its meta changes, those are bypassed.

**Mitigating factor (updated 2026-12-28):** Navasan Lite's own save handlers (`woocommerce_admin_process_product_object`, `woocommerce_save_product_variation`) write the **same** meta keys using the same direct `update_post_meta()` / `update_meta_data()` pattern. The direct write by Torob Scraper's POST handler is consistent with how Navasan Lite itself writes these keys. However, Navasan Lite's save handlers also trigger the Toman price recalculation (via `ani_navasan_reprice_queue()`), which Torob Scraper's POST handler does **not** do. This means a product whose currency price is changed via Torob Scraper's dashboard will not have its Toman price recalculated until the next rate change or manual repricing.

**Note:** This handler is reachable without authentication (SEC-014). The integration concern is secondary to the security concern.

---

### INT-10: Toman-Only Operation Works Without Navasan

| Field | Value |
|-------|-------|
| **Severity** | Informational (positive finding) |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All apply/display paths |

**Evidence:** The Toman pricing path is fully independent of the currency plugin:

| Component | Toman-Only Behavior |
|-----------|-------------------|
| Price detection | `_mnswmc_active` is not `'yes'` → Toman path |
| Fallback min price | `torob_scraper_get_fallback_min_price()` uses `get_regular_price()` — no currency meta |
| Price application | `set_regular_price()` + `save()` — standard WooCommerce |
| Price display | `get_regular_price()` — standard WooCommerce |
| Guard condition | `cheapest >= 0.8 * min` — no currency involvement |
| Logging | `torob_scraper_log_apply()` — no currency involvement |

**Conclusion:** The plugin can operate in Toman-only mode without Navasan/Navasan Lite. This is consistent with decision P03 ("Neither is required for Toman-only operation"). The only Toman-only degradation is the persistent admin warning (INT-07).

---

### INT-11: Torob Scraper Does Not Respond to Navasan Lite Rate-Change Event

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All source files (absence confirmed) |
| **Cross-reference** | H-04 (Hooks Audit — zero `do_action`/`apply_filters` calls) |

**Evidence:** The plugin makes **zero** `do_action()` or `apply_filters()` calls. There is no extensibility point for the currency plugin to:
- Intercept or modify the price calculation.
- Provide feedback on whether the Toman sync was successful.
- Override the currency rate source.
- Add validation before `_mnswmc_regular_price` is written.

**Integration architecture (verified 2026-12-28):** The integration between Torob Scraper and Navasan Lite is a **reciprocal metadata dependency**. Navasan Lite emits an action on rate change; Torob Scraper does not subscribe to it:

| Mechanism | Type | Verified? |
|-----------|------|-----------|
| Torob Scraper writes `_mnswmc_regular_price` (currency price) | Metadata write | ✅ Static code |
| Navasan Lite reads `_mnswmc_regular_price`, writes `_torob_scraper_min_price` (Toman min price sync) | Metadata read/write | ✅ Navasan Lite source |
| Navasan Lite emits `do_action('ani_navasan_lite_recalc_currency', ...)` on rate change | Action emission (not directed at any specific plugin) | ✅ Navasan Lite source |
| Torob Scraper registers a listener for `ani_navasan_lite_recalc_currency` | Action subscription | ❌ **Absent** — no `add_action('ani_navasan_lite_recalc_currency', ...)` in any source file |
| Torob Scraper emits any action | Action emission | ❌ **Absent** — zero `do_action()` calls |

**The integration gap:** Navasan Lite's rate-change action is a general broadcast, not a message addressed to Torob Scraper. The gap is that Torob Scraper does not subscribe to this action (or any equivalent) to recalculate its stored currency prices when the rate changes.

**Potential stale currency price impact (verified from source):**

When a currency rate changes, the following sequence occurs:

1. Admin updates the rate on the `mnswmc` currency post.
2. Navasan Lite emits `ani_navasan_lite_recalc_currency` → triggers batch repricing.
3. `ani_navasan_reprice_product()` reads the **stored** `_mnswmc_regular_price` (set by Torob Scraper's last apply) and calculates: `$price_tmn = round_to_thousand($price_currency × $new_rate)`.
4. The product's Toman price is set to this value.

The stored `_mnswmc_regular_price` was calculated by Torob Scraper as `round(suggested_toman / $old_rate, 2)`. After the rate change, Navasan Lite computes:

```
Actual Toman price = round_to_thousand(round(suggested_toman / old_rate, 2) × new_rate)
Expected Toman price = suggested_toman
```

A rate change **can** cause a Toman-price deviation, but the existence and magnitude of any deviation depend on the specific values of `old_rate`, `new_rate`, `suggested_toman`, and the two rounding operations (2-decimal rounding on the currency price, nearest-1000 rounding on the Toman price). Small rate changes may produce no visible deviation due to the nearest-1000 rounding. Larger rate changes are more likely to produce a measurable deviation. No guaranteed deviation or exact maximum percentage can be stated without specific input values.

**Impact assessment:**
- **Transient:** The condition self-corrects on the next Torob Scraper apply (cron frequency determines duration).
- **Conditional:** A deviation is possible but not guaranteed; it depends on the rate change magnitude and rounding.
- **Scope:** Affects currency products between a rate change and the next Torob Scraper apply.
- **No data corruption:** The stored values are internally consistent; any inconsistency is in the derived Toman price.

**Severity justification (Low):** A potential pricing deviation exists after rate changes, but it is conditional (not guaranteed), transient (self-correcting), and bounded by the rounding behavior. It does not cause data loss or security issues.

**Recommendation:** Torob Scraper should subscribe to `ani_navasan_lite_recalc_currency` (or an equivalent hook) and recalculate `_mnswmc_regular_price` for its products when the rate changes. Alternatively, document this as a known limitation with the expected correction window (next cron run).


---

## 5. Compatibility Findings

### COMPAT-01: No `Requires at least` or `WC requires at least` in Plugin Header

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `torob-scraper.php:1-7` |

**Evidence:** The plugin header contains only:
```
Plugin Name: Torob Scraper
Description: استخراج کمترین قیمت از سایت ترب برای محصولات ووکامرس و بروزرسانی خودکار قیمت فروش.
Version: 1.0.0
Author: Ramin Naeemi
```

Missing standard headers:
| Header | Purpose |
|--------|---------|
| `Requires at least` | Minimum WordPress version |
| `WC requires at least` | Minimum WooCommerce version (WooCommerce-specific) |
| `WC tested up to` | Maximum tested WooCommerce version (WooCommerce-specific) |
| `Text Domain` | i18n text domain |
| `License` | License identifier |

> **Note:** `Requires PHP` is covered separately in COMPAT-03, which provides the detailed PHP syntax analysis.

**Impact:**
- WordPress.org plugin directory: The only mandatory header is `Plugin Name` (which the plugin has). The missing headers are **recommended** but not required for publication. However, their absence means the directory cannot display compatibility information to users.
- WooCommerce's compatibility checker: Cannot validate the plugin without `WC requires at least` and `WC tested up to`.
- Users have no guidance on minimum requirements.
- `WC requires at least` and `WC tested up to` are WooCommerce-specific headers, not part of the standard WordPress plugin header specification.

**Recommendation:** Add all standard headers. The following values are **provisional hypotheses** derived from static code analysis — they are not verified compatibility claims:

| Header | Provisional Value | Basis | Type |
|--------|-------------------|-------|------|
| `Requires at least` | 4.4 | `register_rest_route()` introduced in WP 4.4.0; all other APIs used are available since earlier versions | API-based lower bound |
| `Requires PHP` | 7.0 | Null coalescing operator `??` (PHP 7.0); no PHP 7.1+ syntax detected | Syntax-based lower bound |
| `WC requires at least` | 3.0 | `wc_get_product()`, `set_regular_price()`, `get_available_variations()` stable since WC 3.0 | API-based lower bound |
| `WC tested up to` | *(do not set)* | No live testing performed. Do not declare a tested-up-to version without verification. | — |

**Note:** These values represent minimum syntax/API compatibility, not tested compatibility. Before publishing, the plugin must be tested against the declared minimum versions and the tested-up-to version must reflect actual testing.

---

### COMPAT-02: No HPOS Compatibility Declaration

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `torob-scraper.php:1-7` (absence) |

**Severity justification (Low):** The plugin uses no order-related APIs. HPOS affects order storage, not product storage. There is no functional impact. The only consequence is that WooCommerce's compatibility checker flags the plugin as "untested," which may produce a warning in the WooCommerce status page. This is a cosmetic/administrative gap, not a functional risk.

**Evidence:** No HPOS (High-Performance Order Storage) compatibility declaration exists in the plugin. WooCommerce's documented mechanism for declaring HPOS compatibility is the `FeaturesUtil::declare_compatibility()` method, called on the `before_woocommerce_init` hook.

**Analysis:** The plugin uses **only product-related** WooCommerce APIs:
- `wc_get_product()`, `set_regular_price()`, `get_regular_price()`
- `get_children()`, `is_type()`, `get_type()`
- `get_available_variations()`, `get_default_attributes()`
- `is_in_stock()`, `save()`

It does **not** use any order-related APIs (`wc_get_order()`, `WC_Order`, `WC_Order_Item`, etc.). HPOS affects order storage, not product storage.

**Impact:** The plugin is **not functionally affected** by HPOS. However, without the declaration, WooCommerce's HPOS compatibility checker will flag it as "untested," which may cause warnings in the WooCommerce status page.

**Recommendation (future implementation, not to be done in this audit):** Add the following to the plugin's main file:

```php
add_action(
    'before_woocommerce_init',
    function() {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'custom_order_tables',
                __FILE__,
                true
            );
        }
    }
);
```

This is the mechanism documented in the official WooCommerce HPOS recipe book: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/

The feature identifier `'custom_order_tables'` is confirmed by Navasan Lite's main file (`ani-navasan-lite.php`), which uses the identical declaration.

**Note:** Declaring compatibility should only be done after confirming the plugin does not interact with order data in any way (including indirect interactions via hooks or filters). The static analysis above supports this conclusion, but a runtime verification is recommended before declaring compatibility in production.

---

### COMPAT-03: PHP Version Not Declared

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `torob-scraper.php:1-7` (absence) |

**Evidence:** No `Requires PHP` in the plugin header. Static code analysis:

| Feature | PHP Version | Present? |
|---------|-------------|----------|
| Null coalescing operator `??` | 7.0 | Yes |
| Arrow functions `fn()` | 7.4 | No |
| Null coalescing assignment `??=` | 7.4 | No |
| Spread operator in arrays `...` | 7.4 | No |
| Typed properties | 7.4 | No |
| Match expression | 8.0 | No |
| Named arguments | 8.0 | No |
| Constructor property promotion | 8.0 | No |

**Conclusion:** The minimum PHP version is **7.0** based on static code inference (syntax-based lower bound). No officially declared minimum exists. No live testing has been performed to verify compatibility with PHP 7.0 or any other version.

**Recommendation:** Add `Requires PHP: 7.0` to the plugin header. This value represents a syntax-based lower bound, not a tested minimum. Before publishing, verify the plugin functions correctly on PHP 7.0.

---

### COMPAT-04: WooCommerce API Usage — Stable Methods Only

| Field | Value |
|-------|-------|
| **Severity** | Informational (positive finding) |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All files using WooCommerce APIs |

**Evidence:** Complete inventory of WooCommerce API calls:

| Method | File(s) | Status |
|--------|---------|--------|
| `wc_get_product()` | `functions-cron.php`, `ajax-handler.php`, `meta-box.php`, `dashboard-page.php`, `dashboard-products-table.php`, `variation-row-renderer.php`, `updater.php` | Stable |
| `WC_Product::set_regular_price()` | `functions-cron.php`, `ajax-handler.php`, `meta-box.php` | Stable |
| `WC_Product::get_regular_price()` | `functions-cron.php`, `ajax-handler.php`, `meta-box.php`, `dashboard-page.php`, `dashboard-products-table.php`, `variation-row-renderer.php` | Stable |
| `WC_Product::get_children()` | `meta-box.php`, `dashboard-products-table.php` | Stable |
| `WC_Product::is_type()` | `functions-cron.php`, `ajax-handler.php`, `dashboard-page.php`, `dashboard-products-table.php` | Stable |
| `WC_Product::get_type()` | `dashboard-products-table.php` | Stable |
| `WC_Product::is_in_stock()` | `meta-box.php`, `dashboard-products-table.php`, `variation-row-renderer.php` | Stable |
| `WC_Product::get_default_attributes()` | `dashboard-products-table.php` | Stable |
| `WC_Product::get_available_variations()` | `dashboard-products-table.php` | Stable |
| `WC_Product::get_attributes()` | `variation-row-renderer.php` | Stable |
| `WC_Product::get_formatted_name()` | `meta-box.php` | Stable |
| `WC_Product::save()` | `functions-cron.php`, `ajax-handler.php`, `meta-box.php` | Stable |
| `wc_price()` | `meta-box.php` | Stable |
| `woocommerce_wp_text_input()` | `meta-box.php` | Stable |
| `woocommerce_product_data_tabs` (filter) | `meta-box.php` | Stable |
| `woocommerce_product_data_panels` (action) | `meta-box.php` | Stable |
| `woocommerce_process_product_meta` (action) | `meta-box.php` | Stable |

**No deprecated methods found.** No beta or experimental API usage.


---

### COMPAT-05: WordPress API Usage — Standard Hooks and APIs

| Field | Value |
|-------|-------|
| **Severity** | Informational (positive finding) |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All 17 PHP files |

**Evidence:** The plugin uses standard WordPress APIs:

| API Category | Functions Used | Status |
|-------------|---------------|--------|
| Options API | `get_option()`, `update_option()`, `register_setting()` | Stable |
| Post Meta API | `get_post_meta()`, `update_post_meta()`, `delete_post_meta()` | Stable |
| Cron API | `wp_schedule_event()`, `wp_unschedule_event()`, `wp_next_scheduled()`, `wp_clear_scheduled_hook()` | Stable |
| REST API | `register_rest_route()` | Stable (WP 4.4+) |
| AJAX API | `wp_ajax_` hooks, `check_ajax_referer()`, `wp_send_json_success()` | Stable |
| CPT Registration | `register_post_type()` | Stable |
| Settings API | `add_settings_section()`, `add_settings_field()` | Stable |
| Enqueue API | `wp_enqueue_script()`, `wp_enqueue_style()`, `wp_localize_script()` | Stable |
| Admin Menu | `add_menu_page()` | Stable |
| Activation/Deactivation | `register_activation_hook()`, `register_deactivation_hook()` | Stable |

**No deprecated WordPress functions found.**

**Conclusion:** The plugin is compatible with current WordPress versions.

---

### COMPAT-06: `get_available_variations()` Performance Concern

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `dashboard-products-table.php:10` |

**Evidence:** `get_available_variations()` is called for every variable product in the dashboard table. This method loads all variations into memory and filters by stock status. For products with many variations (100+), this can be slow. The function is called once per variable product, and the table can display up to 50 products per page.

**Impact:** Performance concern for stores with many variable products. Not a compatibility issue.

**Recommendation:** Consider using `get_children()` + `wc_get_product()` for the specific data needed instead of loading all variation data.

---

### COMPAT-07: `admin_footer_text` and `update_footer` Filters Modify Global Admin Footer

| Field | Value |
|-------|-------|
| **Severity** | Low |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `torob-scraper.php:159-160` |

**Evidence:**
```php
add_filter('admin_footer_text', function() { return ''; });
add_filter('update_footer', function() { return ''; });
```

These filters remove the WordPress footer text on **all admin pages**, not just the plugin's pages.

**Impact:** Unusual behavior for a price scraper plugin. May conflict with other plugins that modify the footer.

**Recommendation:** Remove these filters or scope them to the plugin's pages only.

---

### COMPAT-08: jQuery Dependency

| Field | Value |
|-------|-------|
| **Severity** | Informational |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `assets/js/admin-scripts.js`, `assets/js/dashboard.js` |

**Evidence:** Both JS files use jQuery (`jQuery(document).ready()`, `$.post()`, DOM manipulation). jQuery is loaded by WordPress by default in the admin area. The plugin does not declare `jquery` as an explicit dependency in `wp_enqueue_script()`.

**Impact:** No current compatibility concern. Future risk if WordPress removes jQuery from default admin load.


---

### COMPAT-09: No `woocommerce_product_set_price` Hook Usage

| Field | Value |
|-------|-------|
| **Severity** | Informational |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | All apply paths |

**Evidence:** The plugin does not use the `woocommerce_product_set_price` hook or any other price-related WooCommerce hooks. Price changes are made directly via `set_regular_price()` + `save()`.

**Impact:** Other plugins that listen for price changes via hooks will not be notified. Minor extensibility gap.

**Assessment:** Acceptable for the current scope.

---

### COMPAT-10: `min-prices.php` Loaded Despite Being Commented Out in Bootstrap

| Field | Value |
|-------|-------|
| **Severity** | Informational |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `torob-scraper.php:20` (commented out) vs. `ajax-handler.php:763` (`require_once`) |
| **Cross-reference** | P02 (Decisions — file must be preserved) |

**Evidence:** The bootstrap has `min-prices.php` commented out, but `ajax-handler.php` loads it via `require_once` at line 763. The file IS active. The commented-out line in the bootstrap is misleading.

**Recommendation:** Remove the commented-out line from the bootstrap to avoid confusion.

---

## 6. Cross-Audit Intersections

| This Audit | Other Audit | Intersection |
|------------|-------------|-------------|
| INT-01 (No plugin detection) | SEC-014 (Unauthenticated POST) | The unauthenticated POST handler can set `_mnswmc_active = 'yes'` without Navasan installed. Combined with INT-01, an attacker can put products into a "currency limbo" state. |
| INT-04 (Three rate sources) | BL-05 (Currency rate from 3 sources) | Same finding, different perspective. |
| INT-05 (Currency ID inconsistency) | BL-01 (Discount fallback mismatch) | Both are display/apply mismatches. |
| INT-06 (Bypasses WC API) | BL-07 (No logging for currency) | Same root cause: currency path skips WC API and plugin logging. |
| INT-07 (Admin notice on all pages) | H-04 (admin_notices on every page) | Same finding. Integration perspective: notice is about Navasan detection. |

---

## 7. Findings Summary

| ID | Severity | Finding | Location(s) |
|----|----------|---------|-------------|
| **INT-01** | **Medium** | No plugin detection for Navasan/Navasan Lite | All 17 PHP files (absence) |
| **INT-02** | **Medium** | No distinct Navasan Lite handling. Compatibility **confirmed** (2026-12-28) | All source files (absence) |
| **INT-03** | **Medium** | Currency detection relies on single meta key without plugin-active guard | `functions-cron.php:45`, `ajax-handler.php:83` |
| **INT-04** | **Medium** | Currency rate read from 3 different sources | `functions-cron.php:47`, `min-prices.php:10`, `variation-row-renderer.php:58-60` |
| **INT-05** | **Medium** | Currency ID resolution inconsistent between apply and display paths | `functions-cron.php:46` vs. `variation-row-renderer.php:52-54` |
| **INT-06** | **Medium** | Currency price application bypasses WooCommerce API and logging | `functions-cron.php:49-51`, `ajax-handler.php:86-88` |
| **INT-07** | **Low** | Admin notice queries `mnswmc` CPT on every admin page | `ajax-handler.php:4-27` |
| **INT-08** | **Low** | Dashboard general tab queries `mnswmc` CPT. Empty dropdowns when absent | `dashboard-general-tab.php:34-53` |
| **INT-09** | **Low** | POST handler writes `_mnswmc_*` meta directly | `dashboard-page.php:157-211` |
| **INT-10** | **Info** | Toman-only operation works without Navasan (positive) | All apply/display paths |
| **INT-11** | **Low** | Torob Scraper does not respond to Navasan Lite rate-change event. Potential stale currency price | All source files (absence) |
| **COMPAT-01** | **Medium** | No version declarations in plugin header | `torob-scraper.php:1-7` |
| **COMPAT-02** | **Low** | No HPOS compatibility declaration (no functional impact) | `torob-scraper.php:1-7` (absence) |
| **COMPAT-03** | **Low** | PHP version not declared. Minimum: 7.0 | `torob-scraper.php:1-7` (absence) |
| **COMPAT-04** | **Info** | All WooCommerce API usage is stable (positive) | All files |
| **COMPAT-05** | **Info** | All WordPress API usage is standard (positive) | All 17 PHP files |
| **COMPAT-06** | **Low** | `get_available_variations()` performance concern | `dashboard-products-table.php:10` |
| **COMPAT-07** | **Low** | Global admin footer modification | `torob-scraper.php:159-160` |
| **COMPAT-08** | **Info** | jQuery dependency not explicitly declared | `torob-scraper.php:26`, `meta-box.php:160` |
| **COMPAT-09** | **Info** | No `woocommerce_product_set_price` hook usage | All apply paths |
| **COMPAT-10** | **Info** | `min-prices.php` commented out in bootstrap but loaded elsewhere | `torob-scraper.php:20`, `ajax-handler.php:763` |

---

## 8. Recommendations

### Priority 1 — Integration Correctness

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R1 | **Add plugin detection.** Use `post_type_exists('mnswmc')` or `is_plugin_active()` to detect Navasan/Navasan Lite. When absent, fall back to Toman pricing for all products and suppress the currency warning. | INT-01, INT-03, INT-07 |
| R2 | **Unify currency rate source.** Create a single helper `torob_scraper_get_currency_rate($currency_id)` with a consistent fallback chain. All paths must use it. | INT-04 |
| R3 | **Unify currency ID resolution.** Either both apply and display paths use the `torob_scraper_default_currency_id` fallback, or neither does. | INT-05 |

### Priority 2 — Compatibility Headers

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R4 | **Add plugin header declarations:** `Requires at least: 4.4`, `Requires PHP: 7.0`, `WC requires at least: 3.0`, `Text Domain: torob-scraper`. Do NOT set `WC tested up to` without actual testing. For HPOS, use `FeaturesUtil::declare_compatibility()` on the `before_woocommerce_init` hook (see COMPAT-02). All version values are provisional hypotheses pending live verification. | COMPAT-01, COMPAT-02, COMPAT-03 |

### Priority 3 — Robustness

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R5 | **Add logging for currency price changes.** At minimum, call `torob_scraper_log_apply()` (or an equivalent) when `_mnswmc_regular_price` is updated. | INT-06 |
| R6 | **Scope admin notice to plugin pages.** Check `get_current_screen()` to limit the `mnswmc` query and notice to the Torob Scraper dashboard. | INT-07 |
| R7 | **Remove global footer filters** or scope them to plugin pages. | COMPAT-07 |

### Priority 4 — Code Quality

| # | Recommendation | Addresses |
|---|---------------|-----------|
| R8 | **Remove commented-out `min-prices.php` line** from bootstrap. | COMPAT-10 |
| R9 | **Add `jquery` as explicit dependency** in `wp_enqueue_script()` calls. | COMPAT-08 |

---

## 9. Evidence and Provenance

All findings in this audit are based on **static code reading** of the plugin source files. No live-site testing, HTTP requests, or database queries were performed.

| Evidence Type | Files Read |
|---------------|-----------|
| PHP source (17 files) | `torob-scraper.php`, `includes/functions-cron.php`, `includes/scraper.php`, `includes/updater.php`, `includes/meta-box.php`, `includes/pricing-helpers.php`, `includes/rest-api.php`, `includes/lists-post-type.php`, `includes/min-prices.php`, `admin/ajax-handler.php`, `admin/dashboard-page.php`, `admin/dashboard-crawler-tab.php`, `admin/dashboard-general-tab.php`, `admin/dashboard-help-tab.php`, `admin/dashboard-logs-tab.php`, `admin/dashboard-products-table.php`, `admin/variation-row-renderer.php` |
| JS source (2 files) | `assets/js/admin-scripts.js`, `assets/js/dashboard.js` |
| Navasan source (readable) | `mns-woocommerce-rate-based-products.php`, `includes/Admin/Core.php`, `includes/Admin/PostTypes.php`, `includes/Admin/MetaBoxes.php`, `includes/Admin/Options.php`, `includes/Autoloader.php`, `includes/Requirements.php` |
| Navasan source (encrypted) | `includes/Admin/WooCommerce.php`, `includes/Helpers.php`, `includes/Admin/Settings.php` — ionCube-protected, not inspectable |
| Navasan Lite source (all) | `ani-navasan-lite.php`, `includes/init.php`, `includes/functions.php`, `includes/repricing.php`, `includes/hooks.php`, `includes/currencies-cpt.php`, `includes/currencies-metabox.php`, `includes/ajax.php`, `admin/admin.php`, `admin/metabox.php` |
| Cross-referenced audits | `reports/audits/2026-12-27-security-audit.md`, `reports/audits/2026-12-27-business-logic-audit.md`, `reports/audits/2026-12-27-hooks-api-cron-audit.md`, `reports/audits/2026-12-27-source-inventory.md` |
| Grep verification | `is_plugin_active`, `file_exists.*plugin`, `plugin_basename`, `navasan_lite`, `navasan-lite`, `ani-navasan-lite`, `نوسان لایت`, `Navasan Lite`, `mnswmc`, `_mnswmc_`, `wc_get_product`, `set_regular_price`, `get_children`, `is_type`, `get_available_variations`, `get_default_attributes`, `wc_get_order`, `WC_Order`, `HPOS`, `Requires at least`, `WC requires at least`, `WC tested up to`, `Requires PHP` |

**Prohibitions observed:**
- No log file contents were read, searched, or inspected.
- No HTTP requests were made to the production site.
- No database queries were executed.
- No exploitation or proof-of-concept testing was performed.

---

## 10. Verification Status

| Item | Status |
|------|--------|
| All `_mnswmc_*` meta key usages identified | ✅ Verified via regex search + manual reading |
| Plugin detection absence confirmed | ✅ Verified via regex search (zero hits) |
| Navasan Lite identifier absence confirmed | ✅ Verified via regex search (zero hits in source) |
| Currency rate sources mapped | ✅ Verified by reading all `get_post_meta` / `get_option` calls |
| WooCommerce API inventory complete | ✅ Verified by reading all `wc_get_product` / `WC_Product` method calls |
| PHP version inference | ✅ Verified by scanning for version-specific syntax |
| HPOS relevance assessed | ✅ Verified — no order-related API usage |
| Navasan Lite compatibility | ✅ **VERIFIED** (2026-12-28) — source inspected; same CPT and meta keys confirmed |
| Main Navasan product meta keys | ⚠️ **INFERRED** — `WooCommerce.php` is ionCube-encrypted; inferred from Navasan Lite contract + Torob Scraper usage |
| Stale currency price after rate change | ✅ **VERIFIED** (2026-12-28) — traced through `ani_navasan_reprice_product()` source |
| `mnswmc_currency_rates` option population | ⚠️ `[UNVERIFIED]` — not used by Navasan Lite; main Navasan's usage is in encrypted code |
| Live-site behavior | ⚠️ `[UNVERIFIED]` — no live testing performed |