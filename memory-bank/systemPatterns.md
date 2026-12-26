# System Patterns

**Last verified:** 2026-12-26

## Architecture Overview

The plugin is a monolithic WordPress plugin with no OOP classes. All logic is in procedural functions organized by file.

```
Request → WordPress hooks → Plugin functions → WooCommerce API / HTTP / DB
```

## Component Responsibilities

| Component | File | Responsibility |
|-----------|------|---------------|
| Bootstrap | `torob-scraper.php` | Load files, register hooks, cron scheduling, admin menu |
| Price Fetcher | `includes/scraper.php` | HTTP proxy round-robin, failover, logging |
| Pricing Engine | `includes/functions-cron.php` | Calculate and apply suggested prices |
| Fallback Calc | `includes/pricing-helpers.php` | Default min price when none set |
| Bulk Min Prices | `includes/min-prices.php` | Bulk operations for min price setup |
| Product UI | `includes/meta-box.php` | WooCommerce product data tab |
| REST API | `includes/rest-api.php` | `POST /torob/v1/check` |
| CPT | `includes/lists-post-type.php` | `torob_scrap_list` post type |
| Dashboard | `admin/dashboard-page.php` | Main admin page (5 tabs) |
| AJAX Handlers | `admin/ajax-handler.php` | All `wp_ajax_` endpoints |
| Legacy Cron | `includes/updater.php` | Old auto-update (all products, no lists) |

## Data Flow: Price Check

```
User/Cron → torob_scraper_check_prices_for_ids($ids)
  → For each product with _torob_scraper_link:
    → torob_scraper_get_price($url)
      → Round-robin proxy services
      → GET {service}/api/proxy?url={torob_url}
      → Parse JSON response → int (Toman)
    → update_post_meta($id, '_torob_scraper_cheapest_price', $price)
```

## Data Flow: Price Apply

```
User/Cron → torob_scraper_apply_prices_for_ids($ids)
  → For each product:
    → Read: _torob_scraper_min_price, _torob_scraper_discount, _torob_scraper_cheapest_price
    → Guard: cheapest > 0 AND cheapest != current AND cheapest >= 0.8 * min
    → Calculate: suggested = max(min, cheapest - discount)
    → If currency-based (_mnswmc_active === 'yes'):
      → price_in_currency = round(suggested / rate, 2)
      → update_post_meta(_mnswmc_regular_price)
    → Else:
      → $product->set_regular_price($suggested)
      → $product->save()
    → Log to file
```

## Design Patterns

- **Round-robin with failover:** Proxy services tried in rotation; on failure, next service tried.
- **Guard condition:** 0.8× minimum price prevents catastrophic price drops.
- **Fallback minimum:** If no min price set, use percentage of current price.
- **Dual price storage:** Toman (integer) + currency (2-decimal string) kept in sync.
- **File-based logging:** Tab-separated, auto-trimmed at 5000 lines.
- **Option-based configuration:** All settings in WordPress options (no custom DB tables).
- **CPT for lists:** `torob_scrap_list` stores product ID arrays in post meta.

## Known Issues / Technical Debt

| Item | Evidence | Confidence |
|------|----------|-----------|
| Duplicated pricing logic in `functions-cron.php` and `ajax-handler.php` | Source comparison | VERIFIED |
| Missing capability checks in 7 AJAX handlers | Source audit (§2.7) | VERIFIED |
| Missing nonce in `torob_test_scraper_ajax` and `torob_scraper_delete_cron_job` | Source audit | VERIFIED |
| `sleep(10)` in cron `check_apply` action | `torob-scraper.php:122` | VERIFIED |
| `min-prices.php` required by ajax-handler but commented in main file | `torob-scraper.php:24`, `ajax-handler.php:763` | VERIFIED |
| Legacy `updater.php` (all products, no lists) may be dead code | Not referenced by cron system | UNVERIFIED |
| `get_page_by_title()` used for CPT (deprecated pattern) | `ajax-handler.php:340,474` | VERIFIED |
