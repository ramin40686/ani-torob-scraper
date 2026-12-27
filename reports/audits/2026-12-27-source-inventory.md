# Stage 2.1 — Source Inventory & Architecture Mapping

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**HEAD:** `ac3bc65`
**Scope:** Complete source inventory and architecture mapping of the Ani Torob Scraper plugin.
**Method:** Static code reading of all 20 source files. No log file contents inspected.

---

## 1. Executive Summary

The Ani Torob Scraper plugin is a **procedural, single-plugin** WooCommerce extension with **20 source files** (17 PHP, 2 JS, 1 CSS) totaling **4,796 lines**. It has no OOP structure, no autoloader, and no service layer. All logic is wired through WordPress hooks (actions/filters) registered at file-load time.

**Key architectural characteristics:**

- **Bootstrap:** `torob-scraper.php` loads 9 files unconditionally (1 commented out). Additionally: `pricing-helpers.php` is loaded via `function_exists` guards from other files; `min-prices.php` is loaded unconditionally via `require_once` in `ajax-handler.php`; 5 dashboard tab files are loaded conditionally via `include_once` from `dashboard-page.php`.
- **Price formula duplicated in 5+ locations** with slightly different guard conditions.
- **4 AJAX actions referenced in `admin-scripts.js` have no server-side handler** — the product edit page's AJAX buttons are non-functional.
- **Legacy daily cron** (`torob_scraper_cron_event`) is scheduled but has **no registered callback** — `torob_scraper_run_auto_update()` is never hooked.
- **`min-prices.php`** is commented out in the bootstrap but **is loaded** via `require_once` in `ajax-handler.php` (line 763). The bootstrap comment is misleading.
- **Debug mode** is checked with three different values (`false`, `'yes'`, `'1'`) across the codebase, causing inconsistent behavior.
- **Log files** are stored inside the plugin's `admin/` directory (shipped with source), not in a writable temp or uploads directory.

---

## 2. File Inventory

### 2.1 Source Files (20)

| # | File | Lines | Type | Responsibility |
|---|------|-------|------|----------------|
| 1 | `torob-scraper.php` | 161 | PHP | Bootstrap: constants, file loading, activation/deactivation, admin menu, asset enqueuing, cron scheduling, job execution |
| 2 | `includes/functions-cron.php` | 232 | PHP | Core price-check and price-apply functions for product ID arrays |
| 3 | `includes/scraper.php` | 210 | PHP | Proxy price fetching (round-robin + failover), production log, debug log |
| 4 | `includes/updater.php` | 28 | PHP | Legacy auto-update: iterate all products and check prices |
| 5 | `includes/meta-box.php` | 185 | PHP | WooCommerce product edit page: data tab, panel rendering, meta save, asset enqueue |
| 6 | `includes/pricing-helpers.php` | 16 | PHP | Fallback min price calculation (percentage of current price) |
| 7 | `includes/rest-api.php` | 31 | PHP | REST endpoint `POST /torob/v1/check` |
| 8 | `includes/lists-post-type.php` | 60 | PHP | CPT `torob_scrap_list` registration, meta box, save handler |
| 9 | `includes/min-prices.php` | 197 | PHP | Bulk min price operations (Toman, currency, rate-based update) |
| 10 | `admin/ajax-handler.php` | 812 | PHP | All AJAX handlers (15 actions), admin currency notice, cron schedule filter, min-price AJAX |
| 11 | `admin/dashboard-page.php` | 378 | PHP | Dashboard page renderer, POST form save handler, tab routing, settings registration |
| 12 | `admin/dashboard-crawler-tab.php` | 107 | PHP | Crawler services tab: service CRUD, inline test form |
| 13 | `admin/dashboard-general-tab.php` | 255 | PHP | General settings tab: currency list, price logic explanation, bulk min price buttons |
| 14 | `admin/dashboard-help-tab.php` | 154 | PHP | Static help/documentation tab (no PHP logic) |
| 15 | `admin/dashboard-logs-tab.php` | 129 | PHP | Log display tab: reads log/debug files, 24h filter, debug mode toggle |
| 16 | `admin/dashboard-products-table.php` | 948 | PHP | Products table tab: product listing, variation sub-rows, bulk action UI, scrap list UI |
| 17 | `admin/variation-row-renderer.php` | 107 | PHP | Server-side variation row rendering with price formula |
| 18 | `assets/js/admin-scripts.js` | 264 | JS | Product edit page: single-product check, variation apply, product table (dashboard) |
| 19 | `assets/js/dashboard.js` | 452 | JS | Dashboard: bulk check/apply, scrap list management, cron job management, min price buttons |
| 20 | `assets/css/admin-style.css` | 70 | CSS | Admin styles: row highlights, input widths, table padding |

**Total: 4,796 lines**

### 2.2 Excluded Files (3 log files)

| File | Reason |
|------|--------|
| `admin/torob-scraper-log.txt` | Log file — restricted by project rules |
| `admin/torob-scraper-debug.txt` | Log file — restricted by project rules |
| `includes/min-price-butt-log.txt` | Log file — restricted by project rules |

### 2.3 File Size Distribution

| Size Class | Files |
|------------|-------|
| > 500 lines | `ajax-handler.php` (812), `dashboard-products-table.php` (948) |
| 100–500 lines | `functions-cron.php` (232), `scraper.php` (210), `meta-box.php` (185), `min-prices.php` (197), `dashboard-page.php` (378), `dashboard-general-tab.php` (255), `admin-scripts.js` (264), `dashboard.js` (452), `dashboard-help-tab.php` (154), `torob-scraper.php` (161), `dashboard-crawler-tab.php` (107), `dashboard-logs-tab.php` (129), `variation-row-renderer.php` (107) |
| < 100 lines | `updater.php` (28), `pricing-helpers.php` (16), `rest-api.php` (31), `lists-post-type.php` (60), `admin-style.css` (70) |

---

## 3. Bootstrap & Loading Order

### 3.1 Unconditional Loading (from `torob-scraper.php`)

| Order | Line | File | Notes |
|-------|------|------|-------|
| 1 | 15 | `includes/functions-cron.php` | Also conditionally loads `pricing-helpers.php` and `scraper.php` via `function_exists` guards |
| 2 | 16 | `admin/ajax-handler.php` | Also conditionally loads `pricing-helpers.php` and `scraper.php` via `function_exists` guards; unconditionally loads `min-prices.php` at line 763 |
| 3 | 17 | `includes/meta-box.php` | Registers WooCommerce product data tab and panel |
| 4 | 18 | `includes/scraper.php` | Already loaded by step 1's guard, but loaded again here (idempotent) |
| 5 | 19 | `includes/updater.php` | Legacy auto-update function |
| 6 | 20 | `admin/dashboard-page.php` | Dashboard page; conditionally includes 5 tab files via `include_once` |
| 7 | 21 | `includes/rest-api.php` | REST endpoint registration |
| 8 | 22 | `admin/variation-row-renderer.php` | Variation row rendering function |
| 9 | 23 | `includes/lists-post-type.php` | CPT registration |
| 10 | 24 | ~~`includes/min-prices.php`~~ | **COMMENTED OUT** — but loaded via `ajax-handler.php` line 763 |

### 3.2 Conditional / Secondary Loading

| File | Loaded By | Mechanism | Condition |
|------|-----------|-----------|-----------|
| `includes/pricing-helpers.php` | `functions-cron.php` (line 4–6) | `require_once` in `function_exists` guard | Only if function not yet defined |
| `includes/pricing-helpers.php` | `ajax-handler.php` (line 30–32) | `require_once` in `function_exists` guard | Redundant if step 1 loaded it |
| `includes/scraper.php` | `functions-cron.php` (line 7–9) | `require_once` in `function_exists` guard | Only if function not yet defined |
| `includes/scraper.php` | `ajax-handler.php` (line 33–35) | `require_once` in `function_exists` guard | Redundant |
| `includes/min-prices.php` | `ajax-handler.php` (line 763) | `require_once` (unconditional) | Always loaded with `ajax-handler.php` |
| `admin/dashboard-products-table.php` | `dashboard-page.php` (line 221) | `include_once` | When Products tab rendered |
| `admin/dashboard-general-tab.php` | `dashboard-page.php` (line 225) | `include_once` | When General tab rendered |
| `admin/dashboard-crawler-tab.php` | `dashboard-page.php` (line 229) | `include_once` | When Crawler tab rendered |
| `admin/dashboard-logs-tab.php` | `dashboard-page.php` (line 233) | `include_once` | When Logs tab rendered |
| `admin/dashboard-help-tab.php` | `dashboard-page.php` (line 237) | `include_once` | When Help tab rendered |

### 3.3 Loading Order Diagram

```
torob-scraper.php (bootstrap)
├── 1. includes/functions-cron.php
│   ├── [guard] includes/pricing-helpers.php
│   └── [guard] includes/scraper.php
├── 2. admin/ajax-handler.php
│   ├── [guard] includes/pricing-helpers.php (redundant)
│   ├── [guard] includes/scraper.php (redundant)
│   └── [unconditional] includes/min-prices.php (line 763)
├── 3. includes/meta-box.php
├── 4. includes/scraper.php (already loaded)
├── 5. includes/updater.php
├── 6. admin/dashboard-page.php
│   ├── [tab:products] admin/dashboard-products-table.php
│   ├── [tab:general]  admin/dashboard-general-tab.php
│   ├── [tab:crawler]  admin/dashboard-crawler-tab.php
│   ├── [tab:logs]     admin/dashboard-logs-tab.php
│   └── [tab:help]     admin/dashboard-help-tab.php
├── 7. includes/rest-api.php
├── 8. admin/variation-row-renderer.php
├── 9. includes/lists-post-type.php
└── 10. ~~includes/min-prices.php~~ (COMMENTED OUT)
```

### 3.4 Constants Defined

| Constant | Value | Defined In |
|----------|-------|------------|
| `TOROB_SCRAPER_VERSION` | `'1.0.0'` | `torob-scraper.php` line 8 |
| `TOROB_SCRAPER_PATH` | `plugin_dir_path(__FILE__)` | `torob-scraper.php` line 9 |
| `TOROB_SCRAPER_URL` | `plugin_dir_url(__FILE__)` | `torob-scraper.php` line 10 |

---

## 4. Function Map

### 4.1 Named Functions

| Function | File | Line | Purpose |
|----------|------|------|---------|
| `torob_scraper_activate()` | `torob-scraper.php` | 26 | Activation: schedule daily cron if enabled |
| `torob_scraper_apply_prices_for_ids($ids)` | `functions-cron.php` | 13 | Apply suggested prices for product ID array (simple, variable, variation) |
| `torob_scraper_check_prices_for_ids($ids)` | `functions-cron.php` | 215 | Check Torob prices for product ID array |
| `torob_scraper_get_price($url, $operation)` | `scraper.php` | 15 | Fetch price from proxy (round-robin + failover) |
| `torob_scraper_log_apply($product_id, $price, $status)` | `scraper.php` | 129 | Append APPLY entry to production log |
| `torob_scraper_log_debug_apply(...)` | `scraper.php` | 169 | Append detailed debug entry for apply |
| `torob_scraper_log_debug_cron($message)` | `scraper.php` | 203 | Append cron debug message |
| `torob_scraper_run_auto_update()` | `updater.php` | 10 | Legacy: iterate all products and check prices |
| `torob_scraper_get_fallback_min_price($product_id)` | `pricing-helpers.php` | 4 | Fallback min price as % of current price |
| `torob_scraper_list_products_box_callback($post)` | `lists-post-type.php` | 35 | Render product list in scrap list meta box |
| `torob_get_current_rate()` | `min-prices.php` | 9 | Get current rate from `mnswmc_currency_rates` |
| `torob_apply_min_price_toman_bulk($percentage)` | `min-prices.php` | 36 | Bulk-apply Toman min price |
| `torob_apply_min_price_currency_bulk($percentage)` | `min-prices.php` | 92 | Bulk-apply currency min price |
| `torob_update_min_price_toman_currency($force)` | `min-prices.php` | 141 | Recalculate Toman min for currency products |
| `torob_generate_service_id()` | `dashboard-crawler-tab.php` | 5 | Generate unique service ID |
| `torob_scraper_render_products_tab()` | `dashboard-page.php` | 219 | Render Products tab |
| `torob_scraper_render_general_tab()` | `dashboard-page.php` | 223 | Render General tab |
| `torob_scraper_render_crawler_tab()` | `dashboard-page.php` | 227 | Render Crawler tab |
| `torob_scraper_render_logs_tab()` | `dashboard-page.php` | 231 | Render Logs tab |
| `torob_scraper_render_help_tab()` | `dashboard-page.php` | 235 | Render Help tab |
| `torob_scraper_get_variable_product_price($product)` | `dashboard-page.php` | 240 | Min/max price range for variable product |
| `torob_scraper_dashboard_page()` | `dashboard-page.php` | 248 | Main dashboard page renderer |
| `torob_scraper_get_variable_product_price($product)` | `dashboard-products-table.php` | 5 | **DUPLICATE** (guarded by `function_exists`) |
| `wcpm_get_price_type($product_id)` | `dashboard-products-table.php` | 14 | Get price type meta (guarded) |
| `torob_scraper_render_variation_row($variation, $parent_id)` | `variation-row-renderer.php` | 5 | Render variation row with price formula |

### 4.2 Anonymous Closures (Hook Callbacks)

| Hook | File | Line | Purpose |
|------|------|------|---------|
| `admin_enqueue_scripts` | `torob-scraper.php` | 33 | Enqueue dashboard assets; dead `toplevel_page` block |
| `register_deactivation_hook` | `torob-scraper.php` | 43 | Clear cron on deactivation |
| `init` | `torob-scraper.php` | 48 | Schedule daily cron if enabled |
| `update_option_torob_scraper_enable_daily_update` | `torob-scraper.php` | 55 | Schedule/unschedule on option change |
| `admin_menu` | `torob-scraper.php` | 64 | Register WooCommerce submenu page |
| `init` | `torob-scraper.php` | 76 | Register cron job execution callbacks |
| `admin_footer_text` | `torob-scraper.php` | 157 | Footer text |
| `update_footer` | `torob-scraper.php` | 160 | Remove WP footer |
| `woocommerce_product_data_tabs` | `meta-box.php` | 4 | Add Torob tab to product data |
| `woocommerce_product_data_panels` | `meta-box.php` | 14 | Render Torob panel |
| `woocommerce_process_product_meta` | `meta-box.php` | 125 | Save Torob meta on product save |
| `admin_enqueue_scripts` | `meta-box.php` | 160 | Enqueue on product edit pages |
| `rest_api_init` | `rest-api.php` | 7 | Register REST endpoint |
| `init` | `lists-post-type.php` | 7 | Register CPT |
| `add_meta_boxes` | `lists-post-type.php` | 24 | Add meta box to CPT |
| `save_post_torob_scrap_list` | `lists-post-type.php` | 52 | Save product IDs |
| `admin_notices` | `ajax-handler.php` | 4 | Currency rate notice |
| `cron_schedules` | `ajax-handler.php` | 648 | Custom cron schedules |
| `admin_init` | `dashboard-page.php` | 15 | Register settings |

### 4.3 AJAX Handler Closures (in `ajax-handler.php`)

| AJAX Action | Line | Nonce | Capability |
|-------------|------|-------|------------|
| `torob_scraper_bulk_action` | 43 | `apply_prices` | `edit_products` |
| `torob_scraper_add_to_scrap_list` | 318 | `torob-scraper-nonce` | `edit_products` |
| `torob_scraper_get_scrap_list_products` | 384 | `torob-scraper-nonce` | `edit_products` |
| `torob_scraper_remove_products_from_list` | 433 | `torob-scraper-nonce` | `edit_products` |
| `torob_scraper_rename_scrap_list` | 459 | `torob-scraper-nonce` | `edit_products` |
| `torob_scraper_delete_scrap_list` | 489 | `torob-scraper-nonce` | `manage_options` |
| `torob_scraper_get_scrap_lists` | 504 | `torob-scraper-nonce` | `edit_products` |
| `torob_test_scraper_ajax` | 531 | **NONE** | **NONE** |
| `torob_scraper_add_cron_job` | 548 | `torob_cron_nonce` | **NONE** |
| `torob_scraper_toggle_cron_status` | 595 | `torob_cron_nonce` | **NONE** |
| `torob_scraper_get_cron_jobs` | 675 | `torob_cron_nonce` | **NONE** |
| `torob_scraper_delete_cron_job` | 724 | **NONE** | `manage_options` |
| `torob_apply_min_price_toman_bulk` | 768 | `apply_prices` | **NONE** |
| `torob_apply_min_price_currency_bulk` | 783 | `apply_prices` | **NONE** |
| `torob_update_min_price_toman_currency` | 798 | `apply_prices` | **NONE** |

---

## 5. REST API Map

| Method | Endpoint | Namespace | Permission | File | Line |
|--------|----------|-----------|------------|------|------|
| POST | `/check` | `torob/v1` | `edit_products` | `rest-api.php` | 8 |

**Request body:** `{ "product_id": int, "torob_url": string }`
**Response:** `{ "price": int }` or `WP_Error`

---

## 6. Data Storage Map

### 6.1 WordPress Options

| Option Key | Purpose | Default | Written By |
|------------|---------|---------|------------|
| `torob_scraper_crawl_services` | Array of proxy services | `[]` | `dashboard-crawler-tab.php` POST handler |
| `torob_scraper_cron_jobs` | Array of cron job definitions | `[]` | `ajax-handler.php` (add/toggle/delete) |
| `torob_scraper_enable_daily_update` | Enable legacy daily cron | not set | `dashboard-general-tab.php` form |
| `torob_scraper_fallback_min_percent` | Fallback min price % | `99` | `dashboard-general-tab.php` form |
| `torob_scraper_default_currency_id` | Default currency post ID | not set | `dashboard-general-tab.php` form |
| `torob_scraper_default_dependence_type` | Default Navasan dependence type | not set | `dashboard-general-tab.php` form |
| `torob_scraper_competitive_discount` | Global competitive discount (Toman) | `10000` | `meta-box.php` product save |
| `torob_scraper_last_rate` | Last known exchange rate | not set | `min-prices.php` |
| `torob_scraper_last_update` | Last currency rate update timestamp | not set | `min-prices.php` |
| `torob_scraper_debug_mode` | Debug mode flag | `false`/`'0'` | `dashboard-logs-tab.php` toggle |
| `torob_scraper_minimum_toman_percent` | Bulk Toman min price % | not set | `dashboard-general-tab.php` form |
| `torob_scraper_minimum_currency_percent` | Bulk currency min price % | not set | `dashboard-general-tab.php` form |
| `torob_scraper_last_service_index` | Round-robin service index (transient) | `0` | `scraper.php` |
| `mnswmc_currency_rates` | Navasan: serialized currency rates | — | **External** (Navasan plugin) |

### 6.2 Post Meta Keys

| Meta Key | Purpose | Applied To |
|----------|---------|------------|
| `_torob_scraper_link` | Torob product URL | product (simple/variable) |
| `_torob_scraper_cheapest_price` | Cheapest price from Torob (Toman) | product (simple/variable) |
| `_torob_scraper_min_price` | Minimum selling price (Toman) | product / variation |
| `_torob_scraper_min_price_currency` | Minimum selling price (currency units) | product / variation |
| `_torob_scraper_discount` | Competitive discount (Toman) | product / variation |
| `_torob_price_type` | Price type (`toman`/`currency`) | product / variation |
| `_torob_scraper_product_ids` | Product IDs in scrap list | `torob_scrap_list` CPT |
| `_mnswmc_active` | Navasan: `'yes'` if currency-based | product / variation |
| `_mnswmc_currency_id` | Navasan: currency post ID | product / variation |
| `_mnswmc_currency_value` | Navasan: exchange rate | `mnswmc` CPT post |
| `_mnswmc_regular_price` | Navasan: price in currency units | product / variation |
| `_mnswmc_dependence_type` | Navasan: dependence type | product / variation |
| `_mnswmc_rate` | Navasan: fallback rate key | product / variation |
| `_regular_price` | WooCommerce: regular price | product / variation |

### 6.3 Custom Post Types

| Post Type | Purpose | Public | UI | Registered In |
|-----------|---------|--------|----|---------------|
| `torob_scrap_list` | Scrap list container | No | No | `lists-post-type.php` |
| `mnswmc` | Navasan currency (external) | — | — | **External** (Navasan plugin) |

### 6.4 File Storage

| File | Purpose | Location | Max Size |
|------|---------|----------|----------|
| `torob-scraper-log.txt` | Production log (tab-separated) | `admin/` (plugin dir) | 5000 lines (trimmed to 4000) |
| `torob-scraper-debug.txt` | Debug log (verbose) | `admin/` (plugin dir) | Unbounded |
| `min-price-butt-log.txt` | Min price button log | `includes/` (plugin dir) | Unbounded |

---

## 7. Execution Paths

### 7.1 Manual Check — Dashboard Products Tab

```
User clicks "بررسی قیمت گروهی"
  → dashboard.js: $.post('torob_scraper_bulk_action', {action:'check', selected_ids:[...]})
    → ajax-handler.php: wp_ajax_torob_scraper_bulk_action
      → For each product: torob_scraper_get_price($url) → update meta
      → wp_send_json_success($response_data)
    → dashboard.js: update row display
```

### 7.2 Manual Apply — Dashboard Products Tab

```
User clicks "اعمال قیمت پیشنهادی گروهی"
  → dashboard.js: $.post('torob_scraper_bulk_action', {action:'apply', selected_ids:[...]})
    → ajax-handler.php: wp_ajax_torob_scraper_bulk_action
      → For each product:
        → Read meta (min, discount, cheapest)
        → If min <= 0: fallback_min_price() → update meta
        → IF cheapest > 0 AND cheapest != price AND cheapest >= 0.8*min:
            suggested = max(min, cheapest - discount)
          ELSE: suggested = current_price
        → If currency-based: update _mnswmc_regular_price
          ELSE: set_regular_price + save + log
      → wp_send_json_success
    → dashboard.js: highlight rows
```

### 7.3 Cron Job Execution (List-Based)

```
WP-Cron: torob_scraper_run_job_{job_id}
  → torob-scraper.php init closure (line 76)
    → Read job from option, get product IDs from scrap list
    → Switch action_type:
      'check'       → torob_scraper_check_prices_for_ids()
      'apply'       → torob_scraper_apply_prices_for_ids()
      'check_apply' → check → sleep(10) → apply
    → Update last_run, log debug
```

### 7.4 Legacy Daily Cron (BROKEN — No Callback)

```
WP-Cron: torob_scraper_cron_event
  → NO CALLBACK REGISTERED
  → torob_scraper_run_auto_update() is NEVER called
```

### 7.5 Form Save — Dashboard Products Tab

```
POST to admin.php?page=torob-scraper-dashboard
  → dashboard-page.php POST handler (line 17)
    → Update link, min_price, discount, price_type per product
    → wp_redirect
```

### 7.6 Product Edit Page — Meta Box Save

```
WooCommerce product save
  → woocommerce_process_product_meta [meta-box.php:125]
    → Update _torob_scraper_link, _torob_scraper_min_price
    → Update torob_scraper_competitive_discount option
    → Per variation: update min/discount, apply suggested price if checked
```

### 7.7 Bulk Min Price Operations

```
User clicks min price button (General tab)
  → dashboard.js: $.post('torob_apply_min_price_*_bulk')
    → ajax-handler.php → min-prices.php functions
      → $wpdb direct query → iterate → update_post_meta
    → wp_send_json_success
```

### 7.8 REST API Check

```
POST /wp-json/torob/v1/check {product_id, torob_url}
  → rest-api.php: permission (edit_products)
    → torob_scraper_get_price() → return {price} or WP_Error
```

---

## 8. Duplicated Code

### 8.1 Price Formula (5+ Locations)

The core calculation `max($min, $cheapest - $discount)` with guard conditions:

| # | File | Lines | Guard | Context |
|---|------|-------|-------|---------|
| 1 | `functions-cron.php` | 34–42, 92–100, 169–177 | `cheapest>0 && cheapest!=price && cheapest>=0.8*min` | Cron apply |
| 2 | `ajax-handler.php` | 72–80, 164–172, 217–225, 270–278 | Same as #1 | AJAX bulk apply |
| 3 | `meta-box.php` | 68–71, 95–99 | `price<=cheapest && cheapest>=0.8*min` → keep; else calc | Edit display |
| 4 | `dashboard-products-table.php` | suggested col | Same as #3 | Dashboard display |
| 5 | `variation-row-renderer.php` | formula | `cheapest>=0.8*min && cheapest!=price` | Variation row |

**Inconsistency:** #3/#4 use `price <= cheapest` (keep current if we're cheaper), while #1/#2/#5 use `cheapest != price` (skip if same). Different behavior when `cheapest < price`.

### 8.2 Currency Rate Lookup (5 Locations)

Pattern: `_mnswmc_active === 'yes'` → `_mnswmc_currency_id` → `_mnswmc_currency_value`

Appears in: `functions-cron.php`, `ajax-handler.php`, `dashboard-page.php`, `dashboard-products-table.php`, `variation-row-renderer.php`

### 8.3 Duplicate Function Definitions

| Function | File A (wins) | File B (dead) | Guard |
|----------|---------------|---------------|-------|
| `torob_scraper_get_variable_product_price()` | `dashboard-page.php:240` | `dashboard-products-table.php:5` | `function_exists` |

### 8.4 Redundant File Loading

| File | Loaded In | Note |
|------|-----------|------|
| `pricing-helpers.php` | `functions-cron.php` + `ajax-handler.php` | Second load is no-op |
| `scraper.php` | `functions-cron.php` + `ajax-handler.php` + bootstrap | Only first executes |

---

## 9. Unreachable / Dead Code

### 9.1 Confirmed Dead Code

| Item | Location | Evidence |
|------|----------|----------|
| `toplevel_page_torob_scraper` enqueue | `torob-scraper.php:37–39` | No page with this hook exists |
| `torob_scraper_run_auto_update()` | `updater.php:10` | Never hooked to `torob_scraper_cron_event` |
| `torob_scraper_cron_event` scheduling | `torob-scraper.php:48–61` | Scheduled but no callback |
| Duplicate `get_variable_product_price` | `dashboard-products-table.php:5` | `function_exists` guard prevents execution |
| CPT meta box | `lists-post-type.php:24–47` | `show_ui => false` — never displayed in normal admin UI |
| CPT save handler (effectively inert) | `lists-post-type.php:52–60` | Hook fires on programmatic post operations (e.g. `wp_insert_post` in `ajax-handler.php:345`), but internal condition `$_POST['torob_scraper_product_ids']` is not met in current code paths. Not structurally unreachable. |

### 9.2 Unhandled AJAX Actions (JS references, no handler)

| AJAX Action | Referenced In | Handler? |
|-------------|---------------|----------|
| `torob_scraper_check_price` | `admin-scripts.js:16,190` | **NO** |
| `torob_scraper_apply_variation_prices` | `admin-scripts.js:91` | **NO** |
| `torob_scraper_fetch_products` | `admin-scripts.js:131` | **NO** |
| `torob_scraper_apply_price_ajax` | `admin-scripts.js:239` | **NO** |

**Impact:** Product edit page AJAX buttons are non-functional.

### 9.3 Commented-Out Code Blocks

| Location | Description |
|----------|-------------|
| `functions-cron.php:133–155` | Parent fallback when no variations updated |
| `functions-cron.php:33,91,168` | Old simpler price formula |
| `meta-box.php:66,91–92` | Old price formula |
| `torob-scraper.php:24` | `min-prices.php` bootstrap include |
| `ajax-handler.php:549,559,578` | `error_log` debug statements |
| `ajax-handler.php:690,711` | Old `date_i18n` formatting |

---

## 10. Technical Uncertainties

| # | Item | Detail | Status |
|---|------|--------|--------|
| U1 | `torob_scraper_debug_mode` value inconsistency | Checked as `false` in `scraper.php:19`, `'yes'` in `scraper.php:204`, `'1'` in `dashboard-logs-tab.php:10` and `dashboard-page.php:100`. Inconsistent behavior depending on value. | `[STATIC CODE EVIDENCE]` |
| U2 | `admin-scripts.js` loaded on two contexts | Product edit (via `meta-box.php`) AND dead `toplevel_page` (via bootstrap). JS contains both product-edit and dashboard-table code; dashboard portion is dead. | `[STATIC CODE EVIDENCE]` |
| U3 | `dashboard-products-table.php` duplicate HTML elements | Duplicate `<form>`, duplicate `#torob-price-type-filter`, duplicate `#torob-list-products-ul`, duplicate `#torob-select-all` handler. | `[STATIC CODE EVIDENCE]` |
| U4 | `wcpm_get_price_type()` naming | Uses `wcpm_` prefix instead of `torob_scraper_` convention. | `[STATIC CODE EVIDENCE]` |
| U5 | `sleep(10)` in cron `check_apply` | `torob-scraper.php:122` — blocks WP-Cron for 10s. | `[STATIC CODE EVIDENCE]` |
| U6 | `min-prices.php` bootstrap comment | Commented out in bootstrap but loaded via `ajax-handler.php:763`. | `[STATIC CODE EVIDENCE]` |
| U7 | `torob_scraper_delete_cron_job` missing nonce | `ajax-handler.php:724` — capability check only, no `check_ajax_referer()`. | `[STATIC CODE EVIDENCE]` |
| U8 | `torob_test_scraper_ajax` missing all security | `ajax-handler.php:531` — no nonce, no capability. | `[STATIC CODE EVIDENCE]` |

---

## 11. Observations for Stage 2.2

### 11.1 Security Observations

| # | Observation | Location |
|---|-------------|----------|
| S1 | 7 AJAX handlers missing capability check | `ajax-handler.php`: test_scraper_ajax (531), add_cron_job (548), toggle_cron_status (595), get_cron_jobs (675), apply_min_price_toman_bulk (768), apply_min_price_currency_bulk (783), update_min_price_toman_currency (798) |
| S2 | 1 AJAX handler missing nonce | `ajax-handler.php:724` (delete_cron_job) |
| S3 | 1 AJAX handler missing both | `ajax-handler.php:531` (test_scraper_ajax) |
| S4 | `$wpdb` queries without `prepare()` | `min-prices.php` (3), `ajax-handler.php:8` (1), `dashboard-general-tab.php` (1) — static SQL, low risk |
| S5 | `$_POST` without `wp_unslash()` | `meta-box.php:126–157`, `ajax-handler.php`, `dashboard-page.php` |
| S6 | Log files in plugin `admin/` dir | Potentially web-accessible |

### 11.2 Architecture Observations

| # | Observation | Detail |
|---|-------------|--------|
| A1 | No OOP | Entirely procedural |
| A2 | No autoloader | Manual `require_once` chain |
| A3 | No service layer | Price calc, proxy, logging all inline |
| A4 | Two JS files, overlapping contexts | `admin-scripts.js` has dead dashboard-table code |
| A5 | `ajax-handler.php` is 812 lines | 15 handlers + notice + cron filter + min-price |
| A6 | `dashboard-products-table.php` is 948 lines | HTML + PHP + inline JS |
| A7 | No i18n on most strings | Persian hardcoded; no `.pot` file |
| A8 | Inconsistent `ABSPATH` guard | Missing in `pricing-helpers.php`, `dashboard-help-tab.php` |

### 11.3 Performance Observations

| # | Observation | Location |
|---|-------------|----------|
| P1 | `sleep(10)` in cron | `torob-scraper.php:122` |
| P2 | `posts_per_page => -1` | `updater.php:13` |
| P3 | Log file read on every price fetch | `scraper.php:112–118` |
| P4 | `admin_notices` DB query on every admin page | `ajax-handler.php:4` |
| P5 | `cron_schedules` reads all jobs per tick | `ajax-handler.php:648` |

---

## 12. Verification Checklist

| Check | Result |
|-------|--------|
| Branch unchanged: `chore/technical-audit-roadmap` | ✅ |
| HEAD unchanged: `ac3bc65` | ✅ |
| Only report file created | ✅ |
| No source files modified | ✅ |
| `min-prices.php` preserved | ✅ |
| No log file contents inspected | ✅ |
| All 20 source files read | ✅ |
| All `.clinerules` files read | ✅ |
| All 6 Memory Bank files read | ✅ |
| `PROJECT-ROADMAP.md` read | ✅ |
| Git tree clean (only new report) | ✅ |

---

*Report generated: 2026-12-27 · Stage 2.1 of Technical Audit Roadmap*







