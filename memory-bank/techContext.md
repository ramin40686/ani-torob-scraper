# Technical Context

**Last verified:** 2026-12-26

## Verified Technical Environment

| Item | Value | Status |
|------|-------|--------|
| Platform | Linux | VERIFIED |
| IDE | VS Code | VERIFIED |
| Git repository | `https://github.com/ramin40686/ani-torob-scraper` | VERIFIED |
| Workspace path | `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project` | VERIFIED |
| Production admin URL | `https://torobbaza.ir/wp-admin` | VERIFIED (owner-confirmed) |
| PHP version | NOT VERIFIED | — |
| WordPress version | 7.2 | VERIFIED (via Novamira diagnostic, 2026-12-26) |
| WooCommerce version | NOT VERIFIED | — |
| Active theme | NOT VERIFIED | — |
| WordPress Studio | Configured, availability NOT verified | — |

## Novamira CLI — Verified Connection

**Verified:** 2026-12-26 via `novamira doctor --json`

| Item | Value | Type |
|------|-------|------|
| Novamira CLI version | 1.5.0 | Verified |
| Node.js | v24.22.1 | Verified |
| WordPress | 7.2 | Verified |
| Novamira WordPress plugin | 2.0.5 | Verified |
| REST API contract | v1 | Verified |
| OAuth authentication | Valid at verification time | Runtime (renewable) |
| REST abilities available | 125 | Runtime (may change) |
| Agent context skills | 6 | Runtime (may change) |
| Site management permission | Confirmed | Verified |
| PKCE + device authorization | Supported | Verified |
| Credential storage | Owner-only file fallback; storage is not OS-encrypted | Verified (warning) |

**Distinctions:**
- **Verified facts:** CLI version, Node.js version, WordPress version, plugin version, REST API contract version, PKCE/device auth support, credential storage method.
- **Runtime information (may change):** Token validity, number of available abilities, loaded skills.
- **Capabilities requiring discovery:** Individual ability names, parameters, and behavior must be discovered before use. Do not assume ability interfaces.

**Credential storage warning:** The CLI uses an owner-only file fallback for credential storage. Storage is not OS-encrypted. This is a known limitation in headless environments. Do not record the path or contents of the credential file.

## Production Environment

- **Type:** Production (NOT Local, NOT Staging, NOT isolated).
- **State:** Payment gateway disabled; website operating in a test-like state.
- **Test fixtures:** Product IDs 13143 and 17028 (owner-confirmed, authorized for testing and data modification).
- **Authorization boundary:** Testing and modification is restricted to the two specified product IDs only.
- **Credential security:** No credentials may be stored in project files, `.clinerules`, Memory Bank, reports, source code, Git commits, or GitHub issues.
- **Precautions:** Do not perform bulk operations, site-wide changes, or configuration modifications without separate explicit authorization.

## Dependencies

| Dependency | Type | Required? | Evidence |
|------------|------|-----------|----------|
| WordPress | Core | Yes | All WP functions used |
| WooCommerce | Plugin | Yes | `wc_get_product()`, product data tabs |
| Navasan Currency (mnswmc) or Navasan Lite | Plugin | For currency features (alternative) | `post_type='mnswmc'`, `_mnswmc_*` meta |
| Proxy service(s) | External HTTP | For price fetching | Configurable via option |
| jQuery | JS library | Yes (admin) | WP admin dependency |

## Currency Integration Contract

**When neither currency plugin is installed:**
- Toman-priced products must continue working normally.
- The scraper must not require either currency plugin for Toman functionality.
- Currency-specific functionality is unavailable.

**When either currency plugin is installed (Navasan or Navasan Lite):**
- Currency-priced products must be supported.
- Torob Scraper calculates the competitive price and updates the product's foreign-currency price.
- Subsequent Toman synchronization is expected to be handled by the active currency plugin, but this behavior has not been independently verified.
- Torob Scraper must not independently assume responsibility for applying the converted Toman price.

**Notes:**
- Navasan and Navasan Lite are alternative integrations (not simultaneous).
- Both plugins use identical or similar metadata.
- Technical compatibility with both plugins remains to be verified during the source-code audit.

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
- Navasan/Navasan Lite: reads `_mnswmc_*` meta keys and `mnswmc` post type.
- WordPress: uses standard hooks, options API, transients API, cron API.

## Development & Testing Procedures

- **Static analysis:** Read source code, verify logic, check for errors.
- **Syntax check:** `php -l <file>` for PHP syntax validation.
- **Runtime testing:** Requires the Production site at `https://torobbaza.ir` (test-like state, payment gateway disabled).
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
