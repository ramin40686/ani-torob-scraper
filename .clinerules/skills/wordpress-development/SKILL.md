---
name: wordpress-development
description: Ensures all WordPress/WooCommerce code for the Ani Torob Scraper plugin follows coding standards, security practices, and project-specific conventions. Use when generating or modifying any PHP code in this plugin.
---

# WordPress Development — Ani Torob Scraper

## Purpose
Ensure all code changes to the Torob Scraper plugin follow WordPress coding standards, WooCommerce patterns, and this project's specific conventions.

## Active Rule Files
- `project-rules.md` — mandatory execution rules, security, loop prevention
- `technical-conventions.md` — naming, data storage, AJAX/REST/cron conventions
- `systemPatterns.md` (memory-bank) — verified architecture and data flows
- `decisions.md` — active technical decisions

## Coding Standards

- Follow WordPress PHP Coding Standards (WPCS).
- All files: `if ( ! defined( 'ABSPATH' ) ) { exit; }` at the top.
- PHP 7.0+ syntax (static-code inference). Do NOT add `declare(strict_types=1)`.
- Use WordPress i18n functions for user-facing strings.
- Prefix all functions with `torob_scraper_` (or `torob_` for legacy compatibility).
- Use `TOROB_SCRAPER_PATH` and `TOROB_SCRAPER_URL` constants for file paths.

## Security (Mandatory)

### AJAX Handlers
- **Every** `wp_ajax_` handler MUST have:
  1. `check_ajax_referer($nonce_action, $field)` — verify nonce.
  2. `current_user_can($capability)` — verify capability.
- Sanitize all `$_POST`/`$_GET` input: `intval()`, `floatval()`, `sanitize_text_field()`, `array_map('intval', ...)`.
- Use `wp_unslash()` before sanitization on raw superglobals.
- Respond with `wp_send_json_success()` / `wp_send_json_error()`.

### REST API
- Every route MUST have `permission_callback`.
- Sanitize input from `$request->get_json_params()` / `$request->get_param()`.
- Use `esc_url_raw()` for URL inputs, `intval()` for IDs.
- Return `rest_ensure_response()` or `WP_Error` with appropriate status.

### Output Escaping
- `esc_html()` for text in HTML context.
- `esc_attr()` for HTML attributes.
- `esc_url()` for URLs in HTML.
- `esc_url_raw()` for URLs stored in database.
- `wp_kses_post()` for rich text content.
- **Do NOT use `wp_kses()` for URL validation.** Use `esc_url()` / `wp_http_validate_url()`.

### Database
- Use `$wpdb->prepare()` for any query with dynamic values.
- Current plugin uses only static queries (safe). If adding dynamic queries, use `prepare()`.
- Use `get_post_meta()` / `update_post_meta()` for product data (not raw SQL).

## WooCommerce Patterns

### Simple Products
- `wc_get_product($id)` → `WC_Product_Simple`
- Price: `$product->set_regular_price($float)` → `$product->save()`
- Read price: `$product->get_regular_price()` (returns string)

### Variable Products
- `wc_get_product($id)` → `WC_Product_Variable`
- Children: `$product->get_children()` → array of variation post IDs
- Each variation: `wc_get_product($variation_id)` → `WC_Product_Variation`
- Update variation price: `$variation->set_regular_price($float)` → `$variation->save()`
- **Important:** Torob price is per-parent; min/discount are per-variation.

### Product Metadata
- Use `get_post_meta($id, '_torob_scraper_{key}', true)` for reading.
- Use `update_post_meta($id, '_torob_scraper_{key}', $value)` for writing.
- Prices stored as integers (Toman) or 2-decimal strings (currency).
- Never store floating-point prices directly — use `intval()` or `number_format($x, 2, '.', '')`.

## Currency and Price Calculations

- All internal prices are **Toman (integer)**.
- Currency conversion: `currency = round(toman / rate, 2)`.
- Reverse: `toman = round(currency * rate, -3)` (rounded to thousands for min prices).
- Rate source: `_mnswmc_currency_value` meta on the currency post.
- Always check `rate > 0` before dividing.
- Use `round()` explicitly — never rely on implicit float behavior.

## Cron Scheduling

- Use `wp_schedule_event()` / `wp_schedule_single_event()` for scheduling.
- Use `wp_clear_scheduled_hook()` / `wp_unschedule_event()` for unscheduling.
- Register custom intervals via `cron_schedules` filter.
- Cron callbacks must be idempotent (safe to run multiple times).
- Avoid `sleep()` in cron handlers (current code has a 10s sleep — known issue).
- Log cron execution with timestamps.

## Error Handling and Logging

- Use `is_wp_error()` to check HTTP request results.
- Log errors to the plugin's log file (tab-separated format).
- Use `torob_scraper_log_debug_*()` functions for debug-mode logging.
- Do NOT use `error_log()` for production logging (use the plugin's file-based logging).
- Wrap external HTTP calls in timeout handling (current: 15s).

## Minimal, Reviewable Changes

- Change only what the task requires.
- Do not refactor unrelated code.
- Do not rename existing functions, options, or meta keys without explicit authorization.
- Keep diffs small and focused.
- Add comments only for non-obvious logic.

## Regression Testing

- After modifying pricing logic: verify simple, variable, and standalone variation paths.
- After modifying AJAX: verify nonce + capability + input sanitization.
- After modifying cron: verify scheduling, execution, and unscheduling.
- After modifying currency logic: verify both Toman and currency-based paths.
- Check that existing meta keys are not broken or renamed.
