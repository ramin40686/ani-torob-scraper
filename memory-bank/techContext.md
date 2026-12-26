# Technical Context

**Last verified:** 2026-12-26

## Verified Technical Environment

| Item | Value | Status |
|------|-------|--------|
| Platform | Linux | VERIFIED |
| IDE | VS Code | VERIFIED |
| Git repository | `https://github.com/ramin40686/ani-torob-scraper` | VERIFIED |
| Workspace path | `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project` | VERIFIED |
| PHP version | NOT VERIFIED | — |
| WordPress version | NOT VERIFIED | — |
| WooCommerce version | NOT VERIFIED | — |
| Active theme | NOT VERIFIED | — |
| WordPress Studio | Configured, availability NOT verified | — |
| Running site URL | NOT VERIFIED | — |

## Dependencies

| Dependency | Type | Required? | Evidence |
|------------|------|-----------|----------|
| WordPress | Core | Yes | All WP functions used |
| WooCommerce | Plugin | Yes | `wc_get_product()`, product data tabs |
| Nowsan Currency (mnswmc) | Plugin | For currency features | `post_type='mnswmc'`, `_mnswmc_*` meta |
| Proxy service(s) | External HTTP | For price fetching | Configurable via option |
| jQuery | JS library | Yes (admin) | WP admin dependency |

## APIs Used

| API | Purpose | Source |
|-----|---------|--------|
| `wp_remote_get()` | HTTP requests to proxy services | `scraper.php:54` |
| `wc_get_product()` | WooCommerce product object | Multiple files |
| `WC_Product::set_regular_price()` | Update product price | `functions-cron.php`, `ajax-handler.php` |
| `WC_Product::get_children()` | Get variation IDs | `functions-cron.php:78` |
| `wp_schedule_event()` / `wp_unschedule_event()` | Cron scheduling | `torob-scraper.php`, `ajax-handler.php` |
| `register_rest_route()` | REST API endpoint | `rest-api.php:8` |
| `register_post_type()` | Custom post type | `lists-post-type.php:8` |
| `get_posts()` / `wp_insert_post()` / `wp_update_post()` | CPT CRUD | Multiple files |
| `$wpdb->get_results()` / `$wpdb->get_col()` / `$wpdb->get_row()` | Direct DB queries (static) | `dashboard-general-tab.php`, `ajax-handler.php`, `min-prices.php` |

## Compatibility Requirements

- PHP 7.0+ (static-code inference: null coalescing operator `??` observed; no arrow functions or spread operators).
- No `declare(strict_types=1)` in codebase.
- WooCommerce: uses stable product API (no beta features).
- Nowsan: reads `_mnswmc_*` meta keys and `mnswmc` post type.
- WordPress: uses standard hooks, options API, transients API, cron API.

## Development & Testing Procedures

- **Static analysis:** Read source code, verify logic, check for errors.
- **Syntax check:** `php -l <file>` for PHP syntax validation.
- **Runtime testing:** Requires a running WordPress + WooCommerce site (NOT VERIFIED available).
- **AJAX testing:** Requires browser or WP-CLI with authenticated session.
- **Cron testing:** Requires WP-Cron to be active (real or simulated).
- **Do NOT inspect log file contents** as part of code analysis.

## Proxy Service Protocol

- **Request:** `GET {service_base_url}/api/proxy?url={urlencoded_torob_product_url}`
- **Headers:** `Accept: application/json`, `User-Agent: Mozilla/5.0...`
- **Timeout:** 15 seconds
- **Response (success):** `{"price": 12345}` (price in Toman, integer)
- **Response (failure):** Non-200 status, or JSON without valid `price` field
- **Service configuration:** Option `torob_scraper_crawl_services` (array of `{name, url, active}`)
- **The specific production proxy URL is NOT documented here** (it's a runtime configuration).
