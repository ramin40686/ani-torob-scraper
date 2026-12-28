# Stage 2.4 — Hooks, API, and Cron Audit

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**HEAD:** `8fd6685`
**Scope:** Static audit of all WordPress hooks, AJAX handlers, REST routes, and Cron scheduling in the Ani Torob Scraper plugin.
**Method:** Source-code reading of all 17 PHP files and 2 JS files. No log file contents inspected. No live-site testing.

---

## 1. Executive Summary

The plugin registers **29 `add_action` calls** (28 statically named + 1 dynamically constructed), **4 `add_filter` calls**, **1 REST route**, and **2 lifecycle hooks** (activation/deactivation). It makes **zero `do_action` or `apply_filters` calls** — the plugin is fully closed with no extensibility points for other plugins.

**Key findings:**

| # | Finding | Severity |
|---|---------|----------|
| H-01 | Legacy cron `torob_scraper_cron_event` is scheduled but has **no registered callback** — `torob_scraper_run_auto_update()` is defined but never hooked. The event fires into the void. | High |
| H-02 | **5 AJAX actions** called from JavaScript have **no server-side handler** (4 in `admin-scripts.js`, 1 in `dashboard-products-table.php`). These UI buttons are non-functional. | High |
| H-03 | `sleep(10)` in the `check_apply` cron path blocks the PHP process. Combined with per-product HTTP requests (15s timeout each), total execution time can exceed hosting `max_execution_time`, killing the cron job mid-execution. | High |
| H-04 | `admin_notices` hook fires on **every admin page** with a raw `$wpdb` query to find the first `mnswmc` post. Should be scoped to plugin pages only. | Medium |
| H-05 | Custom cron job callbacks are registered on `init` for **every request**, not just cron requests. `get_option('torob_scraper_cron_jobs')` is read on every page load. | Medium |
| H-06 | Plugin deactivation clears only the legacy cron event. Custom job cron events are **not unscheduled** on deactivation. | Medium |
| H-07 | REST route `POST /torob/v1/check` validates `product_id` but **never uses it** in the callback. The parameter is dead. | Low |
| H-08 | `cron_schedules` filter reads all cron jobs on every request where the filter is applied. | Low |
| H-09 | `admin_enqueue_scripts` is registered in two separate files targeting different hooks. No conflict, but the pattern is fragile. | Informational |
| H-10 | `init` hook is used 3 times across 2 files, all at default priority. | Informational |
| H-11 | `dashboard-products-table.php:887` calls `torob_scraper_bulk_action` with `torobScraper.list_nonce` (action `torob-scraper-nonce`), but the handler at `ajax-handler.php:44` verifies `check_ajax_referer('apply_prices', 'security')`. The nonce mismatch causes the request to fail. The `dashboard.js:64` caller uses the correct nonce. | Medium |

---

## 2. Scope and Methodology

### 2.1 In Scope

| Area | Files Examined |
|------|---------------|
| Hook registration | All 17 PHP files |
| AJAX handlers | `admin/ajax-handler.php` (812 lines) |
| REST API | `includes/rest-api.php` (31 lines) |
| Cron scheduling | `torob-scraper.php`, `admin/ajax-handler.php`, `includes/functions-cron.php`, `includes/updater.php` |
| JS AJAX callers | `assets/js/admin-scripts.js`, `assets/js/dashboard.js`, inline JS in `admin/dashboard-products-table.php`, `admin/dashboard-crawler-tab.php` |
| Lifecycle hooks | `torob-scraper.php` (activation/deactivation) |

### 2.2 Out of Scope

- Log file contents (project rule: absolute restriction)
- Live-site testing or runtime verification
- Third-party proxy service behavior
- Navasan plugin internal hooks

### 2.3 Evidence Standard

| Label | Meaning |
|-------|---------|
| `[STATIC CODE EVIDENCE]` | Finding is based on source-code reading only. |
| `[LIVE-VERIFIED]` | Finding was verified against a running site. (Not used in this audit.) |
| `[UNVERIFIED]` | The finding depends on a condition that could not be confirmed from source code alone. |

---

## 3. Workstream A — Complete Hook Inventory

### 3.1 `add_action` Calls (28 static + 1 dynamic = 29 registrations)

| # | Hook Name | File:Line | Callback | Purpose |
|---|-----------|-----------|----------|---------|
| 1 | `admin_enqueue_scripts` | `torob-scraper.php:26` | Closure | Enqueue dashboard assets on `toplevel_page_torob-scraper` |
| 2 | `init` | `torob-scraper.php:48` | Closure | Schedule legacy daily cron if option enabled |
| 3 | `update_option_torob_scraper_enable_daily_update` | `torob-scraper.php:55` | Closure | Schedule/unschedule legacy cron on option change |
| 4 | `admin_menu` | `torob-scraper.php:64` | Closure | Add "Torob Scraper" submenu under WooCommerce |
| 5 | `init` | `torob-scraper.php:76` | Closure | Register custom cron job callbacks for all jobs |
| 6 | `torob_scraper_run_job_{id}` *(dynamic)* | `torob-scraper.php:84` | Closure | Execute a specific cron job (check/apply/check_apply) |
| 7 | `admin_notices` | `ajax-handler.php:4` | Closure | Display currency rate notice on all admin pages |
| 8 | `wp_ajax_torob_scraper_bulk_action` | `ajax-handler.php:43` | Closure | Bulk check or apply prices for selected products |
| 9 | `wp_ajax_torob_scraper_add_to_scrap_list` | `ajax-handler.php:318` | Closure | Add products to a scrap list |
| 10 | `wp_ajax_torob_scraper_get_scrap_list_products` | `ajax-handler.php:384` | Closure | Get products in a scrap list |
| 11 | `wp_ajax_torob_scraper_remove_products_from_list` | `ajax-handler.php:433` | Closure | Remove products from a scrap list |
| 12 | `wp_ajax_torob_scraper_rename_scrap_list` | `ajax-handler.php:459` | Closure | Rename a scrap list |
| 13 | `wp_ajax_torob_scraper_delete_scrap_list` | `ajax-handler.php:489` | Closure | Delete a scrap list |
| 14 | `wp_ajax_torob_scraper_get_scrap_lists` | `ajax-handler.php:504` | Closure | Get all scrap lists |
| 15 | `wp_ajax_torob_test_scraper_ajax` | `ajax-handler.php:531` | Closure | Test scraper with a URL |
| 16 | `wp_ajax_torob_scraper_add_cron_job` | `ajax-handler.php:548` | Closure | Create a new cron job |
| 17 | `wp_ajax_torob_scraper_toggle_cron_status` | `ajax-handler.php:595` | Closure | Activate/deactivate a cron job |
| 18 | `wp_ajax_torob_scraper_get_cron_jobs` | `ajax-handler.php:675` | Closure | Get all cron jobs for display |
| 19 | `wp_ajax_torob_scraper_delete_cron_job` | `ajax-handler.php:724` | Closure | Delete a cron job |
| 20 | `wp_ajax_torob_apply_min_price_toman_bulk` | `ajax-handler.php:768` | Closure | Bulk apply Toman min price |
| 21 | `wp_ajax_torob_apply_min_price_currency_bulk` | `ajax-handler.php:783` | Closure | Bulk apply currency min price |
| 22 | `wp_ajax_torob_update_min_price_toman_currency` | `ajax-handler.php:798` | Closure | Update Toman min price from currency rate |
| 23 | `woocommerce_product_data_panels` | `meta-box.php:14` | Closure | Render Torob Scraper tab on product edit page |
| 24 | `woocommerce_process_product_meta` | `meta-box.php:125` | Closure | Save Torob Scraper meta on product save |
| 25 | `admin_enqueue_scripts` | `meta-box.php:160` | Closure | Enqueue product edit page assets |
| 26 | `rest_api_init` | `rest-api.php:7` | Closure | Register REST route `POST /torob/v1/check` |
| 27 | `init` | `lists-post-type.php:7` | Closure | Register CPT `torob_scrap_list` |
| 28 | `add_meta_boxes` | `lists-post-type.php:24` | Closure | Add meta box to scrap list CPT |
| 29 | `save_post_torob_scrap_list` | `lists-post-type.php:52` | Closure | Save product IDs on scrap list save |

### 3.2 `add_filter` Calls (4 total)

| # | Filter Name | File:Line | Callback | Purpose |
|---|-------------|-----------|----------|---------|
| 1 | `woocommerce_product_data_tabs` | `meta-box.php:4` | Closure | Add "Torob Scraper" tab to WC product data tabs |
| 2 | `cron_schedules` | `ajax-handler.php:648` | Closure | Register custom cron schedules for all jobs |
| 3 | `admin_footer_text` | `torob-scraper.php:159` | `__return_empty_string` | Remove "Thank you for creating with WordPress" footer |
| 4 | `update_footer` | `torob-scraper.php:160` | `__return_empty_string` (priority 11) | Remove WordPress version from footer |

### 3.3 `do_action` / `apply_filters` Calls

**None.** The plugin makes zero `do_action()` or `apply_filters()` calls. It is a closed system with no extensibility points for other plugins or themes.

### 3.4 REST Route Registration

| Route | Method | File:Line | Permission |
|-------|--------|-----------|------------|
| `torob/v1/check` | POST | `rest-api.php:8` | `current_user_can('edit_products')` |

### 3.5 Lifecycle Hooks

| Hook | File:Line | Callback | Purpose |
|------|-----------|----------|---------|
| `register_activation_hook` | `torob-scraper.php:152` | `torob_scraper_activate()` | Set default `torob_scraper_enable_daily_update` to `'no'` |
| `register_deactivation_hook` | `torob-scraper.php:43` | Closure | Clear legacy `torob_scraper_cron_event` |

### 3.6 Hook Distribution by File

| File | `add_action` | `add_filter` | Total |
|------|-------------|-------------|-------|
| `torob-scraper.php` | 6 | 2 | 8 |
| `admin/ajax-handler.php` | 16 | 1 | 17 |
| `includes/meta-box.php` | 3 | 1 | 4 |
| `includes/rest-api.php` | 1 | 0 | 1 |
| `includes/lists-post-type.php` | 3 | 0 | 3 |
| All other files | 0 | 0 | 0 |
| **Total** | **29** | **4** | **33** |

> Note: `torob-scraper.php:84` is a dynamic `add_action` inside a closure — the hook name is constructed at runtime as `torob_scraper_run_job_{id}`. It is counted once in the table above but executes once per cron job at runtime.


---

## 4. Workstream B — AJAX Handler Map

### 4.1 JS-Called Actions → PHP Handler Pairing

| # | JS Action Name | JS Caller (File:Line) | PHP Handler (File:Line) | Status |
|---|---------------|----------------------|------------------------|--------|
| 1 | `torob_scraper_check_price` | `admin-scripts.js:16, 190` | — | **NO HANDLER** |
| 2 | `torob_scraper_apply_variation_prices` | `admin-scripts.js:91` | — | **NO HANDLER** |
| 3 | `torob_scraper_fetch_products` | `admin-scripts.js:131` | — | **NO HANDLER** |
| 4 | `torob_scraper_apply_price_ajax` | `admin-scripts.js:239` | — | **NO HANDLER** |
| 5 | `torob_scraper_bulk_action` | `dashboard.js:63`, `dashboard-products-table.php:886` | `ajax-handler.php:43` | OK |
| 6 | `torob_scraper_get_cron_jobs` | `dashboard.js:154` | `ajax-handler.php:675` | OK |
| 7 | `torob_scraper_add_cron_job` | `dashboard.js:207` | `ajax-handler.php:548` | OK |
| 8 | `torob_scraper_toggle_cron_status` | `dashboard.js:257` | `ajax-handler.php:595` | OK |
| 9 | `torob_scraper_delete_cron_job` | `dashboard.js:280` | `ajax-handler.php:724` | OK |
| 10 | `torob_apply_min_price_toman_bulk` | `dashboard.js:307` | `ajax-handler.php:768` | OK |
| 11 | `torob_apply_min_price_currency_bulk` | `dashboard.js:316` | `ajax-handler.php:783` | OK |
| 12 | `torob_update_min_price_toman_currency` | `dashboard.js:325` | `ajax-handler.php:798` | OK |
| 13 | `torob_scraper_get_scrap_lists` | `dashboard-products-table.php:633, 697` | `ajax-handler.php:504` | OK |
| 14 | `torob_scraper_add_to_scrap_list` | `dashboard-products-table.php:679` | `ajax-handler.php:318` | OK |
| 15 | `torob_scraper_delete_scrap_list` | `dashboard-products-table.php:730` | `ajax-handler.php:489` | OK |
| 16 | `torob_scraper_rename_scrap_list` | `dashboard-products-table.php:760` | `ajax-handler.php:459` | OK |
| 17 | `torob_scraper_get_scrap_list_products` | `dashboard-products-table.php:784` | `ajax-handler.php:384` | OK |
| 18 | `torob_scraper_remove_products_from_list` | `dashboard-products-table.php:917` | `ajax-handler.php:433` | OK |
| 19 | `torob_scraper_bulk_apply_prices` | `dashboard-products-table.php:872` | — | **NO HANDLER** |
| 20 | `torob_test_scraper_ajax` | `dashboard-crawler-tab.php` (inline) | `ajax-handler.php:531` | OK |

### 4.2 Missing Handlers (5 total)

| # | Action Name | JS Caller | Impact |
|---|------------|-----------|--------|
| 1 | `torob_scraper_check_price` | `admin-scripts.js:16` (product edit tab), `admin-scripts.js:190` (dashboard product row) | "بررسی ترب" button on product edit page and "بررسی" button on dashboard product rows are non-functional. Clicking them sends an AJAX request that WordPress cannot route to any handler. |
| 2 | `torob_scraper_apply_variation_prices` | `admin-scripts.js:91` | "اعمال قیمت پیشنهادی متغیرهای انتخاب‌شده" button on product edit page is non-functional. |
| 3 | `torob_scraper_fetch_products` | `admin-scripts.js:131` | The "اسکرپ محصولات" tab product table never loads. The `loadTorobProducts()` function is called on page load but the AJAX request fails silently. |
| 4 | `torob_scraper_apply_price_ajax` | `admin-scripts.js:239` | "اعمال" button on dashboard product rows is non-functional. |
| 5 | `torob_scraper_bulk_apply_prices` | `dashboard-products-table.php:872` | The "اعمال قیمت‌ها" button in the products table (when `action === 'apply_prices'`) is non-functional. Note: this is a **different** action name from `torob_scraper_bulk_action` (which does have a handler). |

### 4.3 Nonce Usage in AJAX

**Nonce definitions** (`torob-scraper.php:30-35`):

| Localized Variable | Nonce Action | Created By |
|-------------------|-------------|------------|
| `torobScraper.nonce` | `apply_prices` | `wp_create_nonce('apply_prices')` |
| `torobScraper.list_nonce` | `torob-scraper-nonce` | `wp_create_nonce('torob-scraper-nonce')` |
| `torobScraper.cron_nonce` | `torob_cron_nonce` | `wp_create_nonce('torob_cron_nonce')` |

**AJAX caller → handler nonce verification:**

| JS Caller | Action Sent | Nonce Variable Used | Nonce Action Value | Handler Verification | Match? |
|-----------|------------|--------------------|--------------------|--------------------|--------|
| `dashboard.js:64` | `torob_scraper_bulk_action` | `torobScraper.nonce` | `apply_prices` | `check_ajax_referer('apply_prices', 'security')` at `ajax-handler.php:44` | ✅ |
| `dashboard-products-table.php:887` | `torob_scraper_bulk_action` | `torobScraper.list_nonce` | `torob-scraper-nonce` | `check_ajax_referer('apply_prices', 'security')` at `ajax-handler.php:44` | ❌ **MISMATCH** |
| `dashboard.js` (cron) | `torob_scraper_add_cron_job`, etc. | `torobScraper.cron_nonce` | `torob_cron_nonce` | `check_ajax_referer('torob_cron_nonce', '_ajax_nonce')` in cron handlers | ✅ |
| `dashboard-products-table.php` (scrap list) | `torob_scraper_get_scrap_lists`, etc. | `torobScraper.list_nonce` | `torob-scraper-nonce` | `check_ajax_referer('torob-scraper-nonce', 'security')` in scrap list handlers | ✅ |
| `dashboard-products-table.php` (delete cron) | `torob_scraper_delete_cron_job` | **None** | — | **No nonce verification** at `ajax-handler.php:724` | N/A |

> **Finding H-11 — Nonce Mismatch in `dashboard-products-table.php` [STATIC CODE EVIDENCE]**
>
> The inline JS at `dashboard-products-table.php:886-887` calls `torob_scraper_bulk_action` using `torobScraper.list_nonce` (nonce action `torob-scraper-nonce`). However, the handler at `ajax-handler.php:44` verifies `check_ajax_referer('apply_prices', 'security')`, which expects a nonce created with action `apply_prices`.
>
> Because the nonce action values differ, `check_ajax_referer()` will fail and the AJAX request will be rejected with a `-1` (nonce verification failed) response.
>
> The `dashboard.js:64` caller uses `torobScraper.nonce` (nonce action `apply_prices`), which correctly matches the handler.
>
> **Impact:** The "بررسی" (check) button in the products table (the `else` branch at `dashboard-products-table.php:884-898`) is non-functional due to the nonce mismatch. This is a separate functional issue from the five missing AJAX handlers (H-02). The `action === 'apply_prices'` branch (line 870) is already non-functional for a different reason — it calls `torob_scraper_bulk_apply_prices` which has no handler (H-02, item 5).
>
> **Note:** This is not a security vulnerability — the nonce check is working correctly and rejecting an invalid nonce. It is a functional bug caused by using the wrong nonce variable.

> **Note:** The `torob_scraper_delete_cron_job` handler (`ajax-handler.php:724`) has a `current_user_can('manage_options')` check but **no nonce verification**. The JS caller (`dashboard.js:279`) also does not send a nonce. This is a CSRF gap (already documented in Stage 2.2 security audit).


---

## 5. Workstream C — REST Route Execution Path

### 5.1 Route Definition

| Property | Value |
|----------|-------|
| Namespace | `torob/v1` |
| Path | `/check` |
| Method | `POST` |
| File | `includes/rest-api.php:7-31` |
| Permission | `current_user_can('edit_products')` |
| Authentication | WordPress cookie auth (admin session) |

### 5.2 Execution Path

```
POST /wp-json/torob/v1/check
  │
  ├─ permission_callback: current_user_can('edit_products')
  │   └─ Fails → 403 Forbidden
  │
  ├─ $params = $request->get_json_params()
  │   ├─ $product_id = intval($params['product_id'] ?? 0)
  │   └─ $torob_url  = esc_url_raw($params['torob_url'] ?? '')
  │
  ├─ Validation: if (! $product_id || ! $torob_url)
  │   └─ Fails → WP_Error('missing_data', 400)
  │
  ├─ $price = torob_scraper_get_price($torob_url)
  │   └─ scraper.php: round-robin proxy fetch with failover
  │       └─ Fails → WP_Error('no_price', 500)
  │
  └─ Success → rest_ensure_response(['price' => $price])
```

### 5.3 Findings

| # | Finding | Detail |
|---|---------|--------|
| H-07 | `product_id` is validated but never used | The parameter is checked for existence (`if (! $product_id)`) but is not passed to `torob_scraper_get_price()` or used anywhere else in the callback. The price fetch depends solely on `torob_url`. The `product_id` parameter is dead. |
| — | No nonce verification | REST API uses cookie-based authentication, not nonces. This is correct for REST API. The `permission_callback` provides the security boundary. |
| — | `torob_url` sanitized but not validated | `esc_url_raw()` sanitizes the URL but does not validate it against `wp_http_validate_url()`. The URL is passed to a third-party proxy. This is a potential SSRF concern (documented in Stage 2.2). |

---

## 6. Workstream D — Legacy Cron Lifecycle (`torob_scraper_cron_event`)

### 6.1 Scheduling

| Event | File:Line | Condition | Action |
|-------|-----------|-----------|--------|
| Plugin activation | `torob-scraper.php:152-155` | Always | Set `torob_scraper_enable_daily_update` to `'no'` if not set |
| `init` hook | `torob-scraper.php:48-52` | Option is `'yes'` AND no scheduled event exists | `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` |
| Option update | `torob-scraper.php:55-61` | New value is `'yes'` | `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` |
| Option update | `torob-scraper.php:55-61` | New value is not `'yes'` | `wp_clear_scheduled_hook('torob_scraper_cron_event')` |
| Plugin deactivation | `torob-scraper.php:43-45` | Always | `wp_clear_scheduled_hook('torob_scraper_cron_event')` |

### 6.2 Callback

| Function | File:Line | Behavior |
|----------|-----------|----------|
| `torob_scraper_run_auto_update()` | `updater.php:10-28` | Queries ALL published products, iterates those with `_torob_scraper_link` meta, calls `torob_scraper_get_price()` for each, updates `_torob_scraper_cheapest_price` meta. |

### 6.3 CRITICAL FINDING: No Callback Registered [STATIC CODE EVIDENCE]

**The function `torob_scraper_run_auto_update()` is defined in `updater.php` but is never hooked to the `torob_scraper_cron_event` action.**

There is no `add_action('torob_scraper_cron_event', 'torob_scraper_run_auto_update')` anywhere in the codebase. A grep for `torob_scraper_cron_event` across all plugin files confirms:

| File:Line | Usage | Type |
|-----------|-------|------|
| `torob-scraper.php:49` | `wp_next_scheduled('torob_scraper_cron_event')` | Check if scheduled |
| `torob-scraper.php:50` | `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` | Schedule |
| `torob-scraper.php:57` | `wp_schedule_event(time(), 'daily', 'torob_scraper_cron_event')` | Schedule |
| `torob-scraper.php:59` | `wp_clear_scheduled_hook('torob_scraper_cron_event')` | Clear |
| `torob-scraper.php:44` | `wp_clear_scheduled_hook('torob_scraper_cron_event')` | Clear on deactivation |

**No `add_action` for this hook exists.**

### 6.4 Impact

- When the `torob_scraper_enable_daily_update` option is set to `'yes'`, WP-Cron schedules a daily event.
- When the event fires, WordPress calls `do_action('torob_scraper_cron_event')`.
- **No callback is registered for this hook**, so the event fires into the void.
- The `torob_scraper_run_auto_update()` function is dead code — it is defined but never called.
- The WP-Cron tick is wasted: the event is stored in the `wp_options` table, fires on schedule, and does nothing.
- This is a **silent failure** — no error is logged, no admin notice is shown.

### 6.5 Lifecycle Diagram

```
Activation ──→ option set to 'no' (default)
                    │
                    ▼
              Admin enables option
                    │
                    ▼
              wp_schedule_event(daily)
                    │
                    ▼
              WP-Cron fires torob_scraper_cron_event
                    │
                    ▼
              do_action('torob_scraper_cron_event')
                    │
                    ▼
              ┌─────────────────────┐
              │  NO CALLBACK        │  ← DEAD END
              │  (nothing happens)  │
              └─────────────────────┘
```


---

## 7. Workstream E — Custom Cron Job Lifecycle

### 7.1 Creation

| Step | Component | Detail |
|------|-----------|--------|
| 1 | Admin fills form | `dashboard-general-tab.php` — name, action type, scrap list, interval |
| 2 | JS sends AJAX | `dashboard.js:198-243` — action `torob_scraper_add_cron_job`, nonce `torob_cron_nonce` |
| 3 | PHP handler | `ajax-handler.php:548-591` |
| 4 | Nonce check | `check_ajax_referer('torob_cron_nonce', '_ajax_nonce')` |
| 5 | Capability check | **MISSING** — no `current_user_can()` call |
| 6 | Job ID | `uniqid('cron_', true)` |
| 7 | Storage | `torob_scraper_cron_jobs` option (array of jobs) |
| 8 | Initial state | `active: false` — job is created but not scheduled |

### 7.2 Activation (Toggle On)

| Step | Component | Detail |
|------|-----------|--------|
| 1 | Admin clicks toggle | `dashboard.js:250-269` — action `torob_scraper_toggle_cron_status` |
| 2 | PHP handler | `ajax-handler.php:595-645` |
| 3 | Nonce check | `check_ajax_referer('torob_cron_nonce', '_ajax_nonce')` |
| 4 | Capability check | **MISSING** — no `current_user_can()` call |
| 5 | Toggle | `$job['active'] = true` |
| 6 | Schedule | `wp_schedule_event(time() + 10, $schedule_key, $hook_name)` |
| 7 | Schedule key | `torob_custom_{job_id}` (registered via `cron_schedules` filter) |
| 8 | Hook name | `torob_scraper_run_job_{job_id}` |

### 7.3 Deactivation (Toggle Off)

| Step | Component | Detail |
|------|-----------|--------|
| 1 | Admin clicks toggle | Same as activation |
| 2 | PHP handler | `ajax-handler.php:595-645` |
| 3 | Toggle | `$job['active'] = false` |
| 4 | Unschedule | `wp_unschedule_event($timestamp, $hook_name, [])` |

### 7.4 Schedule Registration

| Component | File:Line | Detail |
|-----------|-----------|--------|
| `cron_schedules` filter | `ajax-handler.php:648-670` | Reads all jobs from `torob_scraper_cron_jobs` option. For each job, registers `torob_custom_{job_id}` with the parsed interval. |
| Interval parsing | `ajax-handler.php:655-665` | Parses `{value} {unit}` string. Units: `minute` (60s), `hour` (3600s), `day` (86400s). |

> **Performance note (H-08):** This filter runs on every request where `cron_schedules` is applied (which is every WP-Cron tick and every `wp_schedule_event()` call). It reads the `torob_scraper_cron_jobs` option and iterates all jobs on each invocation.

### 7.5 Execution

| Step | Component | Detail |
|------|-----------|--------|
| 1 | WP-Cron fires | `do_action('torob_scraper_run_job_{id}')` |
| 2 | Callback registered | `torob-scraper.php:76-143` — on `init`, for each job in the option, `add_action($hook_name, closure)` |
| 3 | Read product IDs | From all scrap lists assigned to the job |
| 4 | Execute by action type | See table below |
| 5 | Update `last_run` | `date('Y-m-d H:i:s')` stored in job data |

**Action type execution:**

| Action Type | Function Called | File:Line | Detail |
|-------------|----------------|-----------|--------|
| `check` | `torob_scraper_check_prices_for_ids($ids)` | `functions-cron.php:215-233` | Fetch Torob price for each product, update `_torob_scraper_cheapest_price` |
| `apply` | `torob_scraper_apply_prices_for_ids($ids)` | `functions-cron.php:13-212` | Calculate suggested price, update WooCommerce price |
| `check_apply` | Both, with `sleep(10)` between | `torob-scraper.php:119-125` | Check → sleep(10) → Apply |

### 7.6 Deletion

| Step | Component | Detail |
|------|-----------|--------|
| 1 | Admin clicks delete | `dashboard.js:271-292` — action `torob_scraper_delete_cron_job` |
| 2 | PHP handler | `ajax-handler.php:724-756` |
| 3 | Nonce check | **MISSING** — no `check_ajax_referer()` call |
| 4 | Capability check | `current_user_can('manage_options')` |
| 5 | Guard | Job must be `active: false` — deletion blocked if active |
| 6 | Remove from option | `unset($jobs[$cron_id])`, `update_option()` |
| 7 | Cron cleanup | **NONE** — no `wp_unschedule_event()` call |

> **Note:** Because deletion requires the job to be inactive (step 5), and deactivation unschedules the event (7.3), the cron event should already be unscheduled by the time deletion occurs. However, if the job was never activated, no cron event exists, so no cleanup is needed. The missing `wp_unschedule_event()` is a defensive gap, not an active bug in the normal flow.

### 7.7 Deactivation Cleanup

| Hook | File:Line | What It Clears | What It Misses |
|------|-----------|---------------|----------------|
| `register_deactivation_hook` | `torob-scraper.php:43-45` | `torob_scraper_cron_event` (legacy) | **All `torob_scraper_run_job_{id}` events** |

> **Finding H-06:** When the plugin is deactivated, only the legacy cron event is cleared. Any active custom cron jobs remain scheduled in WP-Cron. When the plugin is reactivated, the `init` handler will re-register the callbacks, so the jobs will resume. However, if the plugin is permanently deleted, the orphaned cron events will fire indefinitely with no callback (same pattern as H-01).

### 7.8 Lifecycle Diagram

```
Creation (AJAX)
    │
    ▼
Job stored in option (active: false)
    │
    ▼
Toggle On (AJAX)
    │
    ├──→ wp_schedule_event(time()+10, torob_custom_{id}, torob_scraper_run_job_{id})
    │
    ▼
WP-Cron fires torob_scraper_run_job_{id}
    │
    ├──→ init: add_action(torob_scraper_run_job_{id}, closure)
    │
    ▼
Closure executes:
    ├── check:      torob_scraper_check_prices_for_ids()
    ├── apply:      torob_scraper_apply_prices_for_ids()
    └── check_apply: check → sleep(10) → apply
    │
    ▼
last_run updated
    │
    ▼
Toggle Off (AJAX)
    │
    ├──→ wp_unschedule_event()
    │
    ▼
Deletion (AJAX, requires inactive)
    │
    ├──→ Remove from option
    └──→ No wp_unschedule_event() (defensive gap)
```


---

## 8. Workstream F — `sleep(10)` and Timeout Impact

### 8.1 Location

| File:Line | Context |
|-----------|---------|
| `torob-scraper.php:122` | Inside the `check_apply` case of the cron job execution switch |

```php
case 'check_apply':
    $results_check = torob_scraper_check_prices_for_ids($product_ids);
    torob_scraper_log_debug_cron("...");
    sleep(10);  // ← BLOCKING CALL
    $results_apply = torob_scraper_apply_prices_for_ids($product_ids);
    torob_scraper_log_debug_cron("...");
    break;
```

### 8.2 Execution Time Analysis

Standard WP-Cron dispatches scheduled work through a separate HTTP request to `wp-cron.php`. When a visitor's request triggers a cron tick, WordPress makes an internal HTTP request (via `wp_remote_get()` or `fsockopen()`) to `wp-cron.php`, which runs in its own PHP process with its own `max_execution_time` limit. The visitor's original request does not execute the cron callbacks.

The total execution time for a `check_apply` job within the `wp-cron.php` request is:

| Phase | Time | Detail |
|-------|------|--------|
| Check phase | N × T_product | N = number of products, T_product = time to fetch price for one product (see below) |
| Sleep | 10s | Fixed blocking delay |
| Apply phase | N × T_wc | N = number of products, T_wc = time per WooCommerce price update (fast, ~ms) |
| **Total** | **N × T_product + 10s + N × T_wc** | |

**Per-product HTTP time (T_product):**

The scraper (`scraper.php:42-66`) loops through all active proxy services in round-robin order until one returns a valid price or all are exhausted. Each `wp_remote_get()` call has a 15-second timeout. Therefore:

- **Best case:** The first proxy service returns a valid price → T_product ≈ response time (typically 1-5s).
- **Worst case:** All S active proxy services fail → T_product ≈ S × 15s.
- **General case:** If the K-th service succeeds (after K-1 failures) → T_product ≈ (K-1) × 15s + response time.

With S active proxy services, the maximum time per product is S × 15s, not 15s.

**Example scenarios (S = 2 active proxy services):**

| Products | T_product (avg) | Total Time | Typical `max_execution_time` | Result |
|----------|----------------|------------|------------------------------|--------|
| 5 | 3s | 25s | 30s | Barely fits |
| 10 | 3s | 40s | 30s | **TIMEOUT** |
| 10 | 30s (worst: 2×15s) | 310s | 30s | **TIMEOUT** |
| 50 | 3s | 160s | 30s | **TIMEOUT** |

### 8.3 Impact

1. **PHP timeout kills the job mid-execution:** If `max_execution_time` is exceeded (commonly 30-120s on shared hosting), PHP terminates the `wp-cron.php` process. The `apply` phase may never complete.
2. **Partial product updates persist:** Product price updates are performed incrementally — each product is updated and saved as it is processed. Updates completed before the timeout **do persist** in the database. This means a timeout can leave the product list in a partially updated state: some products have new prices, others retain old prices.
3. **`last_run` metadata may remain stale:** The `last_run` timestamp is updated only after the entire action switch block completes. If the job is killed mid-execution, `last_run` is not updated. The next cron run will retry from scratch, re-processing products that were already updated.
4. **No error logging for timeout:** PHP fatal errors from timeout are not caught by the plugin's logging. The job silently fails.
5. **The `sleep(10)` appears to be a workaround** for a timing issue (possibly waiting for the proxy to cache the result), but it is a blocking operation that makes the cron job unreliable for any list larger than a few products.

### 8.4 Recommendation

Replace `sleep(10)` with a non-blocking approach:
- Split `check_apply` into two separate cron jobs (one for check, one for apply) with a delay between them.
- Or use a transient-based flag: the check job sets a transient, the apply job checks for it.
- Or remove the sleep entirely if the proxy does not require a delay.


---

## 9. Workstream G — Cross-Path Analysis

### 9.1 Price Check (Fetch Torob Price) — 7 Entry Points

| # | Entry Point | File:Line | Path to `torob_scraper_get_price()` | Status |
|---|------------|-----------|-------------------------------------|--------|
| 1 | AJAX bulk (check) | `ajax-handler.php:113-124` (simple), `131-143` (variable) | Direct call | Active |
| 2 | Cron check | `functions-cron.php:215-233` | Direct call | Active |
| 3 | Cron check_apply | `torob-scraper.php:119-120` | Via `torob_scraper_check_prices_for_ids()` | Active |
| 4 | REST API | `rest-api.php:22` | Direct call | Active |
| 5 | Legacy cron | `updater.php:23` | Direct call | **DEAD** — no callback registered (H-01) |
| 6 | Test scraper | `ajax-handler.php:538` | Direct call | Active |
| 7 | Product edit page | `admin-scripts.js:16, 190` | — | **DEAD** — no server handler (H-02) |

All active paths ultimately call `torob_scraper_get_price()` in `scraper.php`, which performs round-robin proxy fetching with failover.

### 9.2 Price Apply (Update WooCommerce Price) — 7 Entry Points

| # | Entry Point | File:Line | Path | Status |
|---|------------|-----------|------|--------|
| 1 | AJAX bulk (apply) | `ajax-handler.php:64-112` (simple), `145-255` (variable), `260-311` (variation) | Inline logic in handler | Active |
| 2 | Cron apply | `functions-cron.php:13-212` | `torob_scraper_apply_prices_for_ids()` | Active |
| 3 | Cron check_apply | `torob-scraper.php:123` | Via `torob_scraper_apply_prices_for_ids()` | Active |
| 4 | Product edit page (POST) | `meta-box.php:125-158` | `woocommerce_process_product_meta` → `set_regular_price()` + `save()` | Active |
| 5 | Product edit page (AJAX) | `admin-scripts.js:239` | — | **DEAD** — no server handler (H-02) |
| 6 | Product edit page (AJAX variations) | `admin-scripts.js:91` | — | **DEAD** — no server handler (H-02) |
| 7 | Dashboard products table (AJAX) | `dashboard-products-table.php:872` | — | **DEAD** — no server handler (H-02) |

### 9.3 Duplicated Logic

The price apply logic is implemented in **two independent code paths** with nearly identical but not identical logic:

| Aspect | AJAX Bulk Handler | Cron Apply Function |
|--------|-------------------|-------------------|
| File | `ajax-handler.php:64-311` | `functions-cron.php:13-212` |
| Simple product | Inline in handler | `torob_scraper_apply_prices_for_ids()` |
| Variable product | Inline in handler | `torob_scraper_apply_prices_for_ids()` |
| Variation product | Inline in handler | `torob_scraper_apply_prices_for_ids()` |
| 0.8× guard | Present (line 72) | Present (line 38) |
| Currency handling | Present | Present |
| Fallback min price | `torob_scraper_get_fallback_min_price()` | `torob_scraper_get_fallback_min_price()` |

> This duplication was already documented in Stage 2.3 (Business Logic & Pricing Audit). The two paths can diverge over time, leading to inconsistent behavior between manual and automated price updates.

### 9.4 Cross-Path Risk Matrix

| Risk | Paths Affected | Detail |
|------|---------------|--------|
| Formula divergence | AJAX bulk vs Cron apply | Two independent implementations of the same price formula. A fix in one path may not be applied to the other. |
| Dead code confusion | 5 dead AJAX actions + 1 dead cron callback | Developers may assume these paths are functional. The dead code increases maintenance burden and misleads debugging. |
| Timeout in cron | Cron check_apply only | The `sleep(10)` + HTTP requests can exceed `max_execution_time`. AJAX bulk operations are not affected (they run in the admin's browser session). |
| No extensibility | All paths | Zero `do_action`/`apply_filters` calls mean other plugins cannot intercept or modify any of these operations. |


---

## 10. Hook Registration and Lifecycle Issues

### 10.1 `admin_notices` Fires on Every Admin Page (H-04)

| Property | Detail |
|----------|--------|
| Hook | `admin_notices` |
| File:Line | `ajax-handler.php:4-27` |
| Scope | **All admin pages** (no hook check) |
| DB Query | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'mnswmc' LIMIT 1` |
| Purpose | Display currency rate notice if Navasan is active |

**Issue:** The handler runs on every admin page load, executing a raw `$wpdb` query to find the first `mnswmc` post. This is wasteful for a plugin that only needs to show a notice on its own pages. The query is lightweight (single row, indexed by `post_type`), but it runs on every admin page for every admin user.

**Recommendation:** Scope the handler to plugin pages only by checking `$hook` or the current screen.

### 10.2 `init` Hook Used 3 Times (H-10)

| # | File:Line | Purpose | Priority |
|---|-----------|---------|----------|
| 1 | `torob-scraper.php:48` | Schedule legacy daily cron | 10 (default) |
| 2 | `torob-scraper.php:76` | Register custom cron job callbacks | 10 (default) |
| 3 | `lists-post-type.php:7` | Register CPT `torob_scrap_list` | 10 (default) |

All three execute at the same priority. The order depends on file load order (bootstrap order). This is not a bug, but it makes the execution order fragile — if file load order changes, the `init` callbacks may execute in a different order.

### 10.3 `admin_enqueue_scripts` Registered Twice (H-09)

| # | File:Line | Target Hook | Purpose |
|---|-----------|-------------|---------|
| 1 | `torob-scraper.php:26` | `toplevel_page_torob-scraper` | Dashboard assets |
| 2 | `meta-box.php:160` | `post.php`, `post-new.php` | Product edit page assets |

No conflict — they target different hooks. However, the pattern of registering `admin_enqueue_scripts` in multiple files is fragile. If a new admin page is added, the developer must remember to add the enqueue handler in the correct file.

### 10.4 Cron Job Callbacks Registered on Every Request (H-05)

The `init` handler at `torob-scraper.php:76-143` does the following on **every request**:

1. `get_option('torob_scraper_cron_jobs', [])` — reads the option from the database
2. Iterates all jobs
3. For each job, calls `add_action($hook_name, closure)`

This means:
- The `torob_scraper_cron_jobs` option is read on every page load (admin and frontend)
- `add_action()` is called for every job on every request
- The closures are created and discarded on every request

**Impact:** For a small number of jobs (1-5), this is negligible. For a large number of jobs, it becomes a performance concern. The option read is cached by WordPress (object cache), so the DB hit is mitigated, but the `add_action()` calls and closure creation still occur.

**Recommendation:** Register the cron job callbacks only when the request is a WP-Cron request (`defined('DOING_CRON') && DOING_CRON`).

### 10.5 `cron_schedules` Filter Reads All Jobs (H-08)

The `cron_schedules` filter at `ajax-handler.php:648-670` reads all cron jobs and registers a schedule for each. This filter is applied by WordPress whenever:
- `wp_schedule_event()` is called
- WP-Cron runs and checks for due events
- Any plugin calls `wp_get_schedules()`

**Impact:** The `torob_scraper_cron_jobs` option is read on every WP-Cron tick and every `wp_schedule_event()` call from any plugin. This is a minor performance concern.

---

## 11. Findings Summary

| ID | Finding | Severity | Workstream |
|----|---------|----------|------------|
| H-01 | Legacy cron `torob_scraper_cron_event` has no registered callback — dead cron job | High | D |
| H-02 | 5 AJAX actions have no server-side handler — dead UI buttons | High | B |
| H-03 | `sleep(10)` in `check_apply` cron path causes timeout risk | High | F |
| H-04 | `admin_notices` fires on every admin page with a DB query | Medium | A/10.1 |
| H-05 | Cron job callbacks registered on every request, not just cron | Medium | E/10.4 |
| H-06 | Plugin deactivation does not clear custom cron job events | Medium | E/7.7 |
| H-07 | REST route `product_id` parameter is validated but never used | Low | C |
| H-08 | `cron_schedules` filter reads all jobs on every applicable request | Low | E/10.5 |
| H-09 | `admin_enqueue_scripts` registered in two files | Informational | 10.3 |
| H-10 | `init` hook used 3 times at same priority | Informational | 10.2 |
| H-11 | Nonce mismatch: `dashboard-products-table.php` uses `list_nonce` for `torob_scraper_bulk_action`, handler expects `apply_prices` nonce | Medium | B/4.3 |


---

## 12. Recommendations

| Priority | Finding | Recommendation |
|----------|---------|----------------|
| 1 | H-01 | Either register `torob_scraper_run_auto_update()` to `torob_scraper_cron_event` (if the legacy cron is still needed) or remove the scheduling code and the `updater.php` file entirely. The legacy cron is superseded by the custom job system. |
| 2 | H-02 | Either implement the 5 missing AJAX handlers or remove the dead JS code. The 4 in `admin-scripts.js` suggest the product edit page was partially migrated to the dashboard but the old JS was not cleaned up. The 1 in `dashboard-products-table.php` (`torob_scraper_bulk_apply_prices`) appears to be a duplicate of `torob_scraper_bulk_action` with a different action name. |
| 3 | H-03 | Remove `sleep(10)` or replace with a non-blocking mechanism. If the delay is needed for proxy caching, use a transient-based approach or split into two cron jobs. |
| 4 | H-11 | Change `dashboard-products-table.php:887` to use `torobScraper.nonce` instead of `torobScraper.list_nonce` when calling `torob_scraper_bulk_action`. Alternatively, change the handler to accept both nonce actions. |
| 5 | H-06 | Add `wp_clear_scheduled_hook()` for all custom job hooks in the deactivation handler. Iterate `torob_scraper_cron_jobs` and clear each `torob_scraper_run_job_{id}` event. |
| 6 | H-04 | Scope the `admin_notices` handler to plugin pages only. Check `get_current_screen()` or the `$hook` parameter. |
| 7 | H-05 | Wrap the cron job callback registration in a `DOING_CRON` check to avoid registering callbacks on non-cron requests. |
| 8 | H-07 | Remove the `product_id` parameter from the REST route or use it (e.g., to log which product was checked). |
| 9 | H-08 | Cache the cron jobs in a transient or static variable to avoid repeated option reads in the `cron_schedules` filter. |

---

## 13. Evidence and Provenance

All findings in this audit are based on **static code reading** of the plugin source files. No live-site testing, HTTP requests, or database queries were performed.

| Evidence Type | Files Read |
|---------------|-----------|
| PHP source (17 files) | `torob-scraper.php`, `includes/functions-cron.php`, `includes/scraper.php`, `includes/updater.php`, `includes/meta-box.php`, `includes/pricing-helpers.php`, `includes/rest-api.php`, `includes/lists-post-type.php`, `includes/min-prices.php`, `admin/ajax-handler.php`, `admin/dashboard-page.php`, `admin/dashboard-crawler-tab.php`, `admin/dashboard-general-tab.php`, `admin/dashboard-help-tab.php`, `admin/dashboard-logs-tab.php`, `admin/dashboard-products-table.php`, `admin/variation-row-renderer.php` |
| JS source (2 files) | `assets/js/admin-scripts.js`, `assets/js/dashboard.js` |
| Inline JS | `admin/dashboard-products-table.php` (lines 620-948), `admin/dashboard-crawler-tab.php` (lines 80-107) |
| Grep verification | `add_action`, `add_filter`, `do_action`, `apply_filters`, `wp_ajax_`, `register_rest_route`, `wp_schedule_event`, `wp_unschedule_event`, `wp_next_scheduled`, `cron_schedules`, `register_activation_hook`, `register_deactivation_hook`, `torob_scraper_cron_event`, `torob_scraper_run_auto_update`, `sleep(` |

**Prohibitions observed:**
- No log file contents were read, searched, or inspected.
- No HTTP requests were made to the production site.
- No database queries were executed.
- No exploitation or proof-of-concept testing was performed.


---

## 14. Appendix — Complete Hook Table (Quick Reference)

### Actions (29)

| Hook | File:Line |
|------|-----------|
| `admin_enqueue_scripts` | `torob-scraper.php:26`, `meta-box.php:160` |
| `init` | `torob-scraper.php:48`, `torob-scraper.php:76`, `lists-post-type.php:7` |
| `update_option_torob_scraper_enable_daily_update` | `torob-scraper.php:55` |
| `admin_menu` | `torob-scraper.php:64` |
| `torob_scraper_run_job_{id}` *(dynamic)* | `torob-scraper.php:84` |
| `admin_notices` | `ajax-handler.php:4` |
| `wp_ajax_torob_scraper_bulk_action` | `ajax-handler.php:43` |
| `wp_ajax_torob_scraper_add_to_scrap_list` | `ajax-handler.php:318` |
| `wp_ajax_torob_scraper_get_scrap_list_products` | `ajax-handler.php:384` |
| `wp_ajax_torob_scraper_remove_products_from_list` | `ajax-handler.php:433` |
| `wp_ajax_torob_scraper_rename_scrap_list` | `ajax-handler.php:459` |
| `wp_ajax_torob_scraper_delete_scrap_list` | `ajax-handler.php:489` |
| `wp_ajax_torob_scraper_get_scrap_lists` | `ajax-handler.php:504` |
| `wp_ajax_torob_test_scraper_ajax` | `ajax-handler.php:531` |
| `wp_ajax_torob_scraper_add_cron_job` | `ajax-handler.php:548` |
| `wp_ajax_torob_scraper_toggle_cron_status` | `ajax-handler.php:595` |
| `wp_ajax_torob_scraper_get_cron_jobs` | `ajax-handler.php:675` |
| `wp_ajax_torob_scraper_delete_cron_job` | `ajax-handler.php:724` |
| `wp_ajax_torob_apply_min_price_toman_bulk` | `ajax-handler.php:768` |
| `wp_ajax_torob_apply_min_price_currency_bulk` | `ajax-handler.php:783` |
| `wp_ajax_torob_update_min_price_toman_currency` | `ajax-handler.php:798` |
| `woocommerce_product_data_panels` | `meta-box.php:14` |
| `woocommerce_process_product_meta` | `meta-box.php:125` |
| `rest_api_init` | `rest-api.php:7` |
| `add_meta_boxes` | `lists-post-type.php:24` |
| `save_post_torob_scrap_list` | `lists-post-type.php:52` |

### Filters (4)

| Filter | File:Line |
|--------|-----------|
| `woocommerce_product_data_tabs` | `meta-box.php:4` |
| `cron_schedules` | `ajax-handler.php:648` |
| `admin_footer_text` | `torob-scraper.php:159` |
| `update_footer` | `torob-scraper.php:160` |

### REST Routes (1)

| Route | Method | File:Line |
|-------|--------|-----------|
| `torob/v1/check` | POST | `rest-api.php:8` |

### Lifecycle Hooks (2)

| Hook | File:Line |
|------|-----------|
| `register_activation_hook` | `torob-scraper.php:152` |
| `register_deactivation_hook` | `torob-scraper.php:43` |

### Dead Code (6)

| Item | File:Line | Reason |
|------|-----------|--------|
| `torob_scraper_run_auto_update()` | `updater.php:10-28` | Defined but never hooked to `torob_scraper_cron_event` |
| `torob_scraper_check_price` (AJAX) | `admin-scripts.js:16, 190` | No server handler |
| `torob_scraper_apply_variation_prices` (AJAX) | `admin-scripts.js:91` | No server handler |
| `torob_scraper_fetch_products` (AJAX) | `admin-scripts.js:131` | No server handler |
| `torob_scraper_apply_price_ajax` (AJAX) | `admin-scripts.js:239` | No server handler |
| `torob_scraper_bulk_apply_prices` (AJAX) | `dashboard-products-table.php:872` | No server handler |

