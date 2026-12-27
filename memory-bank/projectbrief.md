# Project Brief

**Last verified:** 2026-12-26

## Purpose

Build and maintain the Torob Scraper WordPress plugin that automatically extracts the lowest product prices from Torob.com (a Persian price-comparison site) and applies competitive pricing to WooCommerce products.

## Scope

- WooCommerce plugin (admin-only UI, no frontend storefront code).
- Price fetching via configurable proxy service(s).
- Price calculation with minimum price floor and competitive discount.
- Support for simple, variable, and standalone variation products.
- Currency-based product support via Navasan (mnswmc) integration.
- Scheduled automation via WP-Cron (custom intervals).
- Admin dashboard: products, scrap lists, cron jobs, crawler services, logs.
- REST API endpoint for price checking.

## Core Requirements

1. Fetch Torob price for a product URL via proxy.
2. Calculate suggested price: `max(min_price, torob_price - discount)`.
3. Apply suggested price to WooCommerce product (respecting currency mode).
4. Guard: do not apply if Torob price is >20% below minimum price.
5. Support bulk operations (check/apply for multiple products).
6. Support scheduled automation (cron jobs with custom intervals).
7. Maintain scrap lists (named product groups for cron assignment).

## Constraints

- Must remain compatible with Navasan and Navasan Lite plugins.
- All prices in Toman (integer) internally.
- Persian RTL admin UI.
- No JavaScript frameworks (jQuery only).
- No frontend/storefront code.
- Plugin prefix: `torob_scraper_` / `torob-scraper-`.
- PHP 7.0+ (static-code inference; no strict_types).

## Non-Goals

- Not a general price monitoring tool.
- Not a frontend plugin.
- Does not manage inventory, stock, or orders.
- Does not modify product content (names, descriptions, images).
- Not a replacement for WooCommerce pricing system.
