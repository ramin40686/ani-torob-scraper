# Product Context

**Last verified:** 2026-12-26

## Business Context

The store sells products in a competitive Persian e-commerce market. Torob.com aggregates prices from multiple sellers. The store owner needs to:
- Know the lowest price competitors are offering (via Torob).
- Set their selling price slightly below the Torob lowest price (competitive discount).
- Never sell below a minimum price floor (profit protection).
- Automate this process for large product catalogs.

## User Roles

- **Store Admin:** Configures the plugin, manages products, sets min prices, creates scrap lists, configures cron jobs.
- **The plugin (automated):** Periodically checks Torob prices and applies suggested prices.

## Plugin Capabilities

| Capability | Description |
|-----------|-------------|
| Price Check | Fetch Torob price for one or more products |
| Price Apply | Calculate and apply suggested price to products |
| Bulk Operations | Check/apply for multiple products at once |
| Scrap Lists | Named groups of products for organized management |
| Cron Jobs | Scheduled automated check/apply with custom intervals |
| Crawler Services | Configure multiple proxy services with round-robin + failover |
| Currency Support | Handle currency-based products via Navasan integration |
| Logging | Tab-separated log of all check/apply operations |
| Debug Mode | Verbose logging for troubleshooting |

## Expected Behavior

- **Check:** Fetches Torob price, stores in `_torob_scraper_cheapest_price`. Does NOT change the selling price.
- **Apply:** Calculates suggested price and updates the WooCommerce regular price (or `_mnswmc_regular_price` for currency products).
- **Guard:** If Torob price is >20% below the minimum price, no change is made (prevents data errors from bad Torob data).
- **No Torob link:** Products without `_torob_scraper_link` are skipped.
- **No active service:** If no proxy service is active, price fetch returns `false` (no change).
- **Currency products:** Price is stored in currency units (2 decimals), not Toman. The Toman equivalent is derived.

## Key User Workflows

1. Admin adds Torob link to a product (product edit → Torob Scraper tab).
2. Admin sets minimum price and competitive discount.
3. Admin clicks "Check Torob" to see the current Torob price.
4. Admin clicks "Apply Suggested Price" to update the selling price.
5. For bulk: Admin uses the dashboard Products tab to select and operate on many products.
6. For automation: Admin creates a scrap list, configures a cron job, and the plugin runs automatically.
