# Ani Torob Scraper — Project Context

## What This Plugin Does

Torob Scraper is a WooCommerce plugin that:
1. Fetches the lowest price for a product from Torob.com (a Persian price-comparison site) via a configurable proxy service.
2. Calculates a suggested selling price based on the Torob price, a competitive discount, and a minimum price floor.
3. Applies the suggested price to WooCommerce products (simple, variable, or individual variations).
4. Supports currency-based products via integration with the Navasan (mnswmc) currency plugin.
5. Provides scheduled (cron) automation for periodic price checking and applying.
6. Offers a WordPress admin dashboard for managing products, scrap lists, cron jobs, and crawler services.

## User Workflows

1. **Manual check:** Admin opens a product → Torob Scraper tab → clicks "Check Torob" → price is fetched and displayed.
2. **Manual apply:** Admin sets min price and discount → clicks "Apply Suggested Price" → price is updated.
3. **Bulk operations:** Admin uses the dashboard Products tab to select multiple products → Check or Apply in bulk.
4. **Scrap lists:** Admin creates named lists of products → assigns them to cron jobs for automated periodic updates.
5. **Cron automation:** Admin configures cron jobs (interval, action type, scrap list) → jobs run automatically via WP-Cron.
6. **Currency products:** Admin marks a product as currency-based → min price is stored in both Toman and currency units → price updates respect the exchange rate.

## Key Constraints

- All prices are in **Toman** (integer) internally. Currency conversion is derived.
- The proxy service is an external dependency — if it's down, no prices can be fetched.
- The 0.8× minimum price guard prevents catastrophic price drops.
- Variable products: the Torob price is per-parent, but min/discount are per-variation.
- The plugin does NOT modify product names, descriptions, images, or any non-price data.

## Non-Goals

- Not a general price monitoring tool (Torob-specific).
- Not a frontend plugin (no storefront-facing code).
- Not a replacement for WooCommerce pricing (works alongside it).
- Does not handle inventory, stock, or order management.
