# Ani Torob Scraper — Technical Conventions

## PHP Compatibility

- **Observed minimum (static-code inference):** PHP 7.0+ (null coalescing operator `??` in use). No arrow functions, `??=`, or spread operators present.
- **No officially declared minimum** in the plugin header.
- **No live-tested version** confirmed.
- **No `declare(strict_types=1)`:** The existing codebase does not use strict types. Do not add it.
- **WordPress compatibility:** Must work with the WordPress version running on the target site (NOT VERIFIED in this workspace).
- **WooCommerce compatibility:** Uses `WC_Product` API (`wc_get_product()`, `set_regular_price()`, `get_children()`, `is_type()`). Must be compatible with the installed WooCommerce version.

## Naming Conventions

| Element | Convention | Example |
|---------|-----------|---------|
| Functions | `torob_scraper_{action}_{detail}()` | `torob_scraper_get_price()` |
| Options | `torob_scraper_{setting}` | `torob_scraper_cron_jobs` |
| Meta keys | `_torob_scraper_{field}` | `_torob_scraper_min_price` |
| AJAX actions | `torob_scraper_{action}` or `torob_{action}` | `torob_scraper_bulk_action` |
| Nonce actions | `apply_prices`, `torob-scraper-nonce`, `torob_cron_nonce` | (existing, preserve) |
| CSS classes | `torob-{component}` | `torob-tab-section` |
| JS variables | `torobScraper` (camelCase, localized) | `torobScraper.nonce` |
| CPT | `torob_scrap_list` | (existing, preserve) |
| REST namespace | `torob/v1` | (existing, preserve) |
| Cron hooks | `torob_scraper_cron_event`, `torob_scraper_run_job_{id}` | (existing, preserve) |

## Data Storage

| Data | Storage | Key/Option |
|------|---------|------------|
| Torob product link | Post meta | `_torob_scraper_link` |
| Cheapest price (Toman) | Post meta | `_torob_scraper_cheapest_price` |
| Minimum price (Toman) | Post meta | `_torob_scraper_min_price` |
| Minimum price (currency) | Post meta | `_torob_scraper_min_price_currency` |
| Competitive discount (Toman) | Post meta | `_torob_scraper_discount` |
| Price type | Post meta | `_torob_price_type` |
| Scrap list products | Post meta (on CPT) | `_torob_scraper_product_ids` |
| Crawl services | Option | `torob_scraper_crawl_services` |
| Cron jobs | Option | `torob_scraper_cron_jobs` |
| Daily update enabled | Option | `torob_scraper_enable_daily_update` |
| Fallback min percent | Option | `torob_scraper_fallback_min_percent` |
| Default currency ID | Option | `torob_scraper_default_currency_id` |
| Default dependence type | Option | `torob_scraper_default_dependence_type` |
| Competitive discount (global) | Option | `torob_scraper_competitive_discount` |
| Last rate | Option | `torob_scraper_last_rate` |
| Last update | Option | `torob_scraper_last_update` |
| Debug mode | Option | `torob_scraper_debug_mode` |
| Log file | File | `admin/torob-scraper-log.txt` |
| Debug file | File | `admin/torob-scraper-debug.txt` |

## Navasan (mnswmc) Integration Meta Keys

| Meta Key | Purpose |
|----------|---------|
| `_mnswmc_active` | `'yes'` if product is currency-based |
| `_mnswmc_currency_id` | Post ID of the currency (post_type `mnswmc`) |
| `_mnswmc_currency_value` | Exchange rate (Toman per unit) |
| `_mnswmc_regular_price` | Price in currency units (2 decimals) |
| `_mnswmc_dependence_type` | `'simple'` or other (from Navasan) |

## AJAX Conventions

- All handlers use `wp_ajax_` prefix (admin-only, no `wp_ajax_nopriv_`).
- Nonce verification: `check_ajax_referer($action, $field)`.
- Capability check: `current_user_can($cap)` — **required for all handlers** (currently missing in several).
- Response: `wp_send_json_success()` / `wp_send_json_error()`.
- Input: `intval()`, `floatval()`, `sanitize_text_field()`, `array_map('intval', ...)`.

## REST API Conventions

- Namespace: `torob/v1`
- Authentication: `permission_callback` with `current_user_can()`.
- Input: `$request->get_json_params()`, sanitized with `esc_url_raw()`, `intval()`.
- Response: `rest_ensure_response()` or `WP_Error`.

## Cron Conventions

- Custom schedules registered via `cron_schedules` filter.
- Schedule key: `torob_custom_{job_id}`.
- Hook name: `torob_scraper_run_job_{job_id}`.
- Job data stored in option `torob_scraper_cron_jobs`.
- `sleep()` calls in cron handlers are a known performance concern (10s in `check_apply`).

## Logging

- Production log: `admin/torob-scraper-log.txt` (tab-separated, max 5000 lines, auto-trimmed to 4000).
- Debug log: `admin/torob-scraper-debug.txt` (only when `torob_scraper_debug_mode` is `'yes'`).
- Log format: `timestamp\toperation\turl_or_product\tservice\tstatus\tprice`
- **Do not inspect log file contents** as part of code analysis tasks.
