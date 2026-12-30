# Architecture and Remediation Plan

**Date:** 2026-12-27 (drafted) / 2026-12-29 (source-code verified)
**Branch:** `chore/technical-audit-roadmap`
**Status:** DRAFT — source-code verified (Section 19), awaiting owner review
**Scope:** Architecture and remediation plan derived from 83 Phase 2 audit findings.
**Method:** Static code analysis. No live-site testing. No log file contents inspected.

---

## 1. Executive Summary

This document presents the architecture and remediation plan for the Ani Torob Scraper plugin, derived from the 83 findings identified during the Phase 2 technical audit (6 stages, 20 source files, 4,796 lines).

**The single most urgent action** is closing the unauthenticated POST handler in `dashboard-page.php` (SEC-014, Critical). This vulnerability allows any visitor to modify product pricing and currency metadata without authentication, nonce, or capability verification.

**The plan is organized into 4 priority tiers:**

| Tier | Focus | Findings | Estimated Effort |
|------|-------|----------|-----------------|
| **Tier 1** | Security Critical | SEC-014, SEC-001, SEC-002 | ~3 hours |
| **Tier 2** | Security High + Functional | SEC-003, SEC-004, H-01, H-02, H-03, P-12, P-13 | ~8 hours |
| **Tier 3** | Performance + Code Quality | P-01 through P-11, P-14, P-17–P-22, H-04, H-05, H-08, BL-01–BL-07 | ~20 hours |
| **Tier 4** | Code Quality + Informational | Remaining Low/Info findings, COMPAT-01/02, INT-01/02 | ~10 hours |

**Key architectural decisions proposed:**

1. **Extract a single shared pricing engine** — one function that all 14 formula locations call, with unified guard conditions, discount sourcing, and currency handling.
2. **Extract a shared currency rate helper** — one function that all 8 rate-reading locations call.
3. **Move the dashboard POST handler** into a proper `admin_post_` hook or AJAX handler with full security checks.
4. **Remove dead code** — 5 unhandled AJAX actions, 1 unhooked cron callback, 1 duplicate function definition.
5. **Add batch limits** to all HTTP call loops to prevent timeout.
6. **Add plugin detection** for Navasan/Navasan Lite to enable graceful degradation.

**Mandatory constraints preserved:**
- `includes/min-prices.php` is preserved (decision P02).
- Navasan and Navasan Lite remain alternative integrations; neither is mandatory for Toman-only operation (decision P03).
- All prices remain in Toman (integer) internally.
- The plugin does not modify product names, descriptions, images, or non-price data.

**What this plan does NOT do:**
- Does not propose an OOP refactoring (out of scope for this phase).
- Does not add extensibility points (`do_action`/`apply_filters`) — deferred to a future phase.
- Does not modify Navasan or Navasan Lite source code.
- Does not change the proxy service architecture.

---

## 2. Phase 2 Evidence Baseline

### 2.1 Finding Distribution

| Stage | Report | Findings | Critical | High | Medium | Low | Info |
|-------|--------|----------|----------|------|--------|-----|------|
| 2.1 Source Inventory | `2026-12-27-source-inventory.md` | — (reference) | — | — | — | — | — |
| 2.2 Security | `2026-12-27-security-audit.md` | 14 | 1 | 3 | 4 | 4 | 2 |
| 2.3 Business Logic | `2026-12-27-business-logic-audit.md` | 15 | 0 | 3 | 4 | 6 | 2 |
| 2.4 Hooks/API/Cron | `2026-12-27-hooks-api-cron-audit.md` | 11 | 0 | 3 | 4 | 2 | 2 |
| 2.5 Integrations/Compat | `2026-12-27-integrations-compatibility-audit.md` | 21 | 0 | 0 | 7 | 8 | 6 |
| 2.6 Performance/Quality | `2026-12-27-performance-quality-audit.md` | 22 | 0 | 2 | 12 | 6 | 2 |
| **Total** | | **83** | **1** | **11** | **31** | **26** | **14** |

### 2.2 Critical and High Severity Findings

| ID | Severity | Finding | Location |
|----|----------|---------|----------|
| SEC-014 | **Critical** | Unauthenticated POST handler modifies 9 pricing/currency meta keys | `dashboard-page.php:5–215` |
| SEC-001 | High | Missing nonce and capability on `torob_test_scraper_ajax` | `ajax-handler.php:531–545` |
| SEC-002 | High | Stored XSS via "Load More" JS (innerHTML injection) | `dashboard-logs-tab.php:100–128` |
| SEC-003 | High | 6 AJAX handlers missing `current_user_can()` | `ajax-handler.php:548,595,675,768,783,798` |
| BL-01 | High | Apply paths don't fall back to global discount; display paths do | `functions-cron.php`, `ajax-handler.php` |
| BL-02 | High | Meta-box display uses inverted guard logic vs. apply paths | `meta-box.php:68–71, 95–99` |
| BL-03 | High | Dashboard table guard compares `cheapest` against parent's `get_regular_price()` | `dashboard-products-table.php:351` |
| H-01 | High | Legacy cron `torob_scraper_cron_event` has no registered callback | `torob-scraper.php:48`, `updater.php:10` |
| H-02 | High | 5 AJAX actions have no server-side handler (dead UI buttons) | `admin-scripts.js`, `dashboard-products-table.php` |
| H-03 | High | `sleep(10)` in `check_apply` cron path blocks PHP process | `torob-scraper.php:122` |
| P-12 | High | Unbounded HTTP calls in `check_prices_for_ids()` (15s timeout per product) | `functions-cron.php:215–233` |
| P-13 | High | Unbounded HTTP calls in `run_auto_update()` (loads all products) | `updater.php:10–28` |

### 2.3 Key Architectural Themes

| Theme | Findings | Impact |
|-------|----------|--------|
| **Pricing formula duplication** | BL-01–BL-15, P-02, P-03 | 14 formula locations with inconsistent guards, discount sourcing, and fallback behavior |
| **Currency rate duplication** | BL-05, P-02, INT-04 | 8 rate-reading locations with 3 different sources |
| **Security gaps** | SEC-001–SEC-014 | 1 Critical, 3 High, 4 Medium findings |
| **Dead code** | H-01, H-02, P-01 | Unhooked cron, 5 unhandled AJAX actions, duplicate function |
| **No plugin detection** | INT-01, INT-03 | Navasan integration is purely meta-key-based with no detection |
| **Performance** | P-06, P-08, P-12, P-13 | N+1 queries, unbounded HTTP, O(n log n) sort with repeated loads |
| **No version declarations** | COMPAT-01, COMPAT-03 | Plugin header lacks `Requires at least`, `WC requires at least`, `Requires PHP` |
| **No HPOS declaration** | COMPAT-02 | WooCommerce HPOS compatibility not declared |
| **Malformed HTML** | P-04 | Duplicate form tags, select elements, list elements in `dashboard-products-table.php` |
| **No extensibility** | (architectural) | Zero `do_action`/`apply_filters` calls |

### 2.4 Source Code Baseline

| Metric | Value |
|--------|-------|
| Total source files | 20 (17 PHP + 2 JS + 1 CSS) |
| Total lines | 4,796 |
| OOP structure | None (procedural) |
| Autoloader | None |
| `do_action`/`apply_filters` calls | 0 |
| `add_action` calls | 29 (28 static + 1 dynamic) |
| `add_filter` calls | 4 |
| REST routes | 1 (`POST /torob/v1/check`) |
| AJAX handlers | 15 registered, 5 JS actions unhandled |
| Cron events | 1 legacy (dead) + N custom jobs |
| Raw `$wpdb` queries | 6 (all static SQL, no injection) |
| PHP minimum (inferred) | 7.0+ (null coalescing operator) |

---

## 3. Design Principles

The following principles govern all remediation work in this plan:

### 3.1 Security First

Security requirements are defined per entry-point type. The blanket statement "every entry point must verify both nonce and capability" is **not** applicable to all entry points — the correct policy is:

| Entry-Point Type | Authentication | Nonce | Capability | Rationale |
|-----------------|---------------|-------|------------|-----------|
| Admin form POST | `is_admin()` + logged-in user | `check_admin_referer()` | `manage_options` | User-initiated state change; nonce prevents CSRF, capability prevents privilege escalation. |
| Authenticated AJAX (`wp_ajax_`) | Logged-in user (WordPress session) | `check_ajax_referer()` | `manage_options` or `edit_products` | User-initiated state change; nonce prevents CSRF, capability prevents privilege escalation. |
| Public AJAX (`wp_ajax_nopriv_`) | None | `check_ajax_referer()` | N/A (no user) | **Not used in this plugin.** If added in the future, nonce is mandatory; capability is not applicable. |
| REST API | Cookie auth (WordPress session) | N/A (REST uses `permission_callback`) | `edit_products` or `manage_options` | REST API uses `permission_callback` instead of nonce. The callback must check capability. |
| Cron callbacks | `DOING_CRON` constant | N/A | N/A (system context) | Cron runs in a system context with no user session. `DOING_CRON` is a **context indicator**, not authentication or authorization. The callback must be registered only for valid, owner-configured jobs. No nonce is applicable because there is no user request. |
| Internal function calls | N/A | N/A | N/A | Internal calls between plugin functions do not require nonce or capability checks. The security boundary is at the entry point. |

**Key clarifications:**

- `DOING_CRON` is **not** authentication or authorization by itself. It is a constant that indicates the current execution context is a WP-Cron run. The security model for cron relies on: (1) the callback being registered only for valid jobs, (2) the job data being stored in a protected option, and (3) the cron event being scheduled only by authorized admin actions.
- Nonce requirements do **not** apply to cron callbacks or internal function calls.
- The unauthenticated POST handler (SEC-014) is the highest priority — it must be fixed before any other work.
- Defense in depth: even if a nonce is available, the capability check is mandatory for all user-initiated entry points.

### 3.2 Single Source of Truth

- The pricing formula must exist in **one** shared function. All 14 current locations must call it.
- The currency rate must be read from **one** shared helper. All 8 current locations must call it.
- Guard conditions must be identical between apply and display paths.
- Discount sourcing must be identical between apply and display paths.

### 3.3 Minimal Change

- Fix the identified issues without refactoring beyond what is necessary.
- Do not introduce OOP, autoloading, or service layers in this phase.
- Preserve existing function names, meta keys, option names, and hook names unless explicitly changing them as part of a fix.
- `includes/min-prices.php` is preserved (decision P02).

### 3.4 Backward Compatibility

- All existing post meta keys remain unchanged.
- All existing option names remain unchanged.
- All existing AJAX action names remain unchanged (unless removing dead code).
- Navasan/Navasan Lite meta key integration remains compatible.
- Existing cron job data in `torob_scraper_cron_jobs` option remains valid.
- The plugin must continue to work in Toman-only mode without Navasan installed.

### 3.5 Verifiable

- Every change must be verifiable by reading the code (static evidence).
- Security fixes are verified by confirming the presence of nonce + capability checks.
- Pricing fixes are verified by confirming all paths call the same shared function.
- Performance fixes are verified by confirming batch limits exist.

### 3.6 No Scope Creep

- This plan addresses the 83 audit findings. It does not add new features.
- Extensibility points (`do_action`/`apply_filters`) are deferred to a future phase.
- OOP refactoring is deferred to a future phase.
- Proxy service architecture changes are out of scope.

---

## 4. Root-Cause Analysis

The 83 findings trace back to 8 structural root causes:

### 4.1 No Shared Pricing Engine

**Root cause:** The pricing formula was implemented independently in each code path without a shared function.

**Consequences:** 14 formula locations with divergent guard conditions (BL-02, BL-03, BL-06), inconsistent discount sourcing (BL-01), inconsistent parent fallback (BL-04), display ≠ apply.

**Fix:** Extract `torob_scraper_calculate_suggested_price()` — one function for guard, formula, discount sourcing, and fallback.

### 4.2 No Shared Currency Rate Helper

**Root cause:** Currency rate is read from 3 different sources across 8 locations without a shared helper.

**Consequences:** Different paths may get different rate values (BL-05). No single place for validation or caching.

**Fix:** Extract `torob_scraper_get_currency_rate($currency_id)` — one helper for all paths.

### 4.3 Top-Level POST Handler in an Included File

**Root cause:** `dashboard-page.php` is unconditionally included on every request. It contains a top-level POST handler with no access control.

**Consequences:** SEC-014 (Critical) — unauthenticated modification of 9 meta keys. SEC-005 (Medium) — no nonce.

**Fix:** Move handler into `admin_post_` hook or wrap in `is_admin()` + nonce + capability.

### 4.4 No Capability Checks on AJAX Handlers

**Root cause:** 7 of 15 AJAX handlers lack `current_user_can()`. Nonce was the sole security control.

**Consequences:** SEC-001 (High) — no nonce AND no capability. SEC-003 (High) — 6 handlers missing capability.

**Fix:** Add `current_user_can('manage_options')` to all handlers. Add nonce to `torob_test_scraper_ajax`.

### 4.5 Dead Code from Incomplete Migration

**Root cause:** Product edit page was partially migrated to dashboard; old JS not cleaned up. Legacy cron superseded by custom jobs but scheduling not removed.

**Consequences:** H-02 (High) — 5 dead AJAX actions. H-01 (High) — legacy cron fires into void. P-01 (Medium) — duplicate function. H-11 (Medium) — nonce mismatch.

**Fix:** Remove dead JS, remove or hook legacy cron, remove duplicate function.

### 4.6 No Batch Limits on HTTP Loops

**Root cause:** Cron functions iterate all product IDs making HTTP calls per product without batch limits.

**Consequences:** P-12 (High), P-13 (High), H-03 (High) — PHP timeout kills jobs mid-execution, leaving partial updates.

**Fix:** Add batch limits (10 products per run) with `wp_schedule_single_event()` for continuation.

### 4.7 No Plugin Detection for Navasan

**Root cause:** Integration is purely meta-key-based without checking if Navasan is installed.

**Consequences:** INT-01 (Medium) — writes `_mnswmc_*` meta even if Navasan absent. INT-03 (Medium) — no graceful degradation.

**Fix:** Add `torob_scraper_is_navasan_active()` helper. Conditionally enable currency features.

### 4.8 No Version Declarations

**Root cause:** Plugin header not updated with version requirements.

**Consequences:** COMPAT-01/02/03 (Medium) — WooCommerce flags plugin as untested, no HPOS declaration.

**Fix:** Add `Requires at least`, `WC requires at least`, `WC tested up to`, `Requires PHP`, HPOS declaration.

---

## 5. Target Architecture

### 5.1 File Structure (Post-Remediation)

The file structure remains the same. No files are added or removed except:
- `includes/updater.php` — removed if legacy cron is removed (H-01 decision).
- `includes/pricing-helpers.php` — expanded to include the shared pricing engine and currency rate helper.

### 5.2 New Shared Functions

| Function | File | Purpose |
|----------|------|---------|
| `torob_scraper_calculate_suggested_price($product_id, $context)` | `includes/pricing-helpers.php` | Single pricing engine: guard + formula + discount sourcing + fallback. Returns `['suggested' => int, 'applied' => bool, 'reason' => string]`. |
| `torob_scraper_get_currency_rate($currency_id)` | `includes/pricing-helpers.php` | Single currency rate reader. Returns `float` or `0`. |
| `torob_scraper_is_navasan_active()` | `includes/pricing-helpers.php` | Plugin detection for Navasan/Navasan Lite. Returns `bool`. |
| `torob_scraper_get_discount($product_id)` | `includes/pricing-helpers.php` | Unified discount sourcing: per-product meta with global option fallback. Distinguishes absent meta from explicit zero. |

### 5.3 Pricing Engine Contract

```
torob_scraper_calculate_suggested_price($product_id, $context)

Parameters:
  $product_id  int    — Product or variation ID
  $context     string — 'apply' | 'display'

Returns:
  array {
    'suggested' => int|float  — Suggested price (Toman for Toman products, currency units for currency products)
    'applied'   => bool       — Whether the price would be changed (true) or stays the same (false)
    'reason'    => string     — 'no_data' | 'guard_fail' | 'no_change' | 'calculated'
    'currency'  => bool       — Whether this is a currency product
  }

Internal logic:
  1. Read cheapest from _torob_scraper_cheapest_price (parent for variations)
  2. Read min_price from _torob_scraper_min_price (or fallback)
  3. Read discount via torob_scraper_get_discount() (unified sourcing)
  4. Read current price (regular_price for simple, variation price for variation)
  5. Guard: cheapest > 0 && cheapest != current && cheapest >= 0.8 * min
  6. If guard passes: suggested = max(min, cheapest - discount)
  7. If guard fails: suggested = current (apply) or null (display)
  8. If currency product: convert suggested to currency units
```

### 5.4 Security Architecture

The following table summarizes the security controls for each entry-point type. This table is consistent with the per-entry-point policy defined in Section 3.1.

| Entry Point | Authentication | Nonce | Capability |
|-------------|---------------|-------|------------|
| Dashboard form POST | `is_admin()` | `check_admin_referer('torob-scraper-dashboard', 'nonce')` | `manage_options` |
| All 15 AJAX handlers | `wp_ajax_` (logged-in) | `check_ajax_referer()` | `manage_options` or `edit_products` |
| REST `POST /torob/v1/check` | Cookie auth | N/A (REST uses `permission_callback`) | `edit_products` |
| Cron callbacks | `DOING_CRON` (context indicator, not authentication) | N/A (no user request) | N/A (system context) |

**Note:** `DOING_CRON` is a context indicator, not an authentication or authorization mechanism. The security model for cron relies on the callback being registered only for valid, owner-configured jobs (see Section 3.1 for the full policy).

### 5.5 Cron Architecture (Post-Remediation)

```
Custom Job System (primary):
  torob_scraper_run_job_{id}
    → Batch limit: 10 products per run
    → If more remain: wp_schedule_single_event(time() + 5, same_hook)
    → Action types: check | apply | check_apply
    → check_apply: check batch → apply batch (no sleep)

Legacy Daily Update (removed or hooked):
  Option A: Remove entirely (recommended — superseded by custom jobs)
  Option B: Hook torob_scraper_run_auto_update() with batch limits
```

### 5.6 Navasan Integration Architecture

```
Detection:
  torob_scraper_is_navasan_active()
    → Checks for mns-woocommerce-rate-based-products/mns-woocommerce-rate-based-products.php
    → OR mns-woocommerce-rate-based-products-lite/mns-woocommerce-rate-based-products-lite.php
    → Returns bool

Usage:
  - Currency features (min price currency, _mnswmc_* writes) are conditional on detection
  - Toman-only operation works without Navasan
  - admin_notices scoped to plugin pages only (H-04)
  - If Navasan is deactivated after currency products exist: admin notice warns
```

---

## 6. Pricing/Currency

### 6.1 Unified Pricing Engine

**Addresses:** BL-01, BL-02, BL-03, BL-04, BL-06, BL-08, P-02, P-03

A single function `torob_scraper_calculate_suggested_price()` in `includes/pricing-helpers.php` replaces all 14 inline formula expressions.

**Unified guard condition** (same for all paths):
```php
$guard_passes = ($cheapest > 0) && ($cheapest != $current_price) && ($cheapest >= 0.8 * $min_price);
```

**Unified discount sourcing** (same for all paths):
```php
$raw_discount = get_post_meta($product_id, '_torob_scraper_discount', true);
$discount = ($raw_discount === '' || $raw_discount === null)
    ? (float) get_option('torob_scraper_competitive_discount', 10000)
    : (float) $raw_discount;
```
This distinguishes **absent meta** (fall back to global) from **explicit zero** (respect as "no discount").

**Unified parent fallback** (same for all paths):
- If a variable product has no valid variations to update, apply to parent.
- This is **enabled** in both cron and AJAX paths (resolves BL-04).

**Unified `suggested > 0` check:**
- Applied in all paths (resolves the asymmetry documented in BL-08).

**Display vs. Apply behavior:**
- `context = 'apply'`: If guard fails, return current price (no change).
- `context = 'display'`: If guard fails, return `null` (show empty or "no change").
- Both use the **same guard** and **same formula** — only the "guard fail" return value differs.

### 6.2 Currency Rate Helper

**Addresses:** BL-05, P-02, INT-04

A single function `torob_scraper_get_currency_rate($currency_id)` in `includes/pricing-helpers.php`:

```php
function torob_scraper_get_currency_rate($currency_id) {
    if (empty($currency_id)) {
        return 0;
    }
    // Primary source: _mnswmc_currency_value meta
    $rate = get_post_meta($currency_id, '_mnswmc_currency_value', true);
    if ($rate && (float) $rate > 0) {
        return (float) $rate;
    }
    // Fallback: _mnswmc_rate meta
    $rate = get_post_meta($currency_id, '_mnswmc_rate', true);
    if ($rate && (float) $rate > 0) {
        return (float) $rate;
    }
    // Final fallback: mnswmc_currency_rates option (serialized array)
    $rates = get_option('mnswmc_currency_rates', []);
    if (is_array($rates) && isset($rates[$currency_id]) && (float) $rates[$currency_id] > 0) {
        return (float) $rates[$currency_id];
    }
    return 0;
}
```

All 8 current rate-reading locations are replaced with calls to this function.

### 6.3 Currency Product Handling

**Addresses:** BL-07, INT-06, INT-11

- Currency product detection: `_mnswmc_active === 'yes'` AND `_mnswmc_currency_id` non-empty AND `torob_scraper_is_navasan_active()`.
- Price application for currency products:
  1. Calculate suggested in Toman (same formula).
  2. Convert: `$currency_price = round($suggested / $rate, 2)`.
  3. Update `_mnswmc_regular_price` meta.
  4. **Add production log entry** (resolves BL-07 — currently missing for currency products).
  5. Do NOT call `set_regular_price()` or `save()` (Navasan is expected to handle Toman sync per P03; this mechanism is UNVERIFIED — Navasan source is encrypted).
- If Navasan is not active: skip currency products entirely, log a warning.

### 6.4 Rounding Standardization

**Addresses:** BL-08

| Operation | Standard |
|-----------|----------|
| Toman prices | `intval(round($value))` |
| Currency prices | `round($value, 2)` |
| Fallback min price | `intval(round($current_price * $percent / 100))` |
| Bulk min price (Toman) | `intval(round($pct / 100 * $regular_price))` |
| Bulk min price (currency) | `intval(round($mnswmc_price * $pct / 100))` |
| Currency → Toman conversion | `intval(round($currency_price * $rate))` |

The `round($val, -3)` (nearest 1000) in `dashboard-page.php` is **removed** — it is too coarse for a minimum price floor.

### 6.5 Global Discount Option

**Addresses:** BL-14

The global option `torob_scraper_competitive_discount` is:
- **Read** by the unified discount helper (as fallback when per-product meta is absent).
- **Written** only from the General Settings tab (not from individual product saves).
- The `meta-box.php` line 130 that overwrites the global option on every product save is **removed**.
- Per-product discount is stored in `_torob_scraper_discount` meta only.

---

## 7. Security

### 7.1 Tier 1 — Immediate (Critical + High)

| # | Finding | Action | File |
|---|---------|--------|------|
| 1 | SEC-014 | Wrap the POST handler in `is_admin()` + `check_admin_referer('torob-scraper-dashboard', 'nonce')` + `current_user_can('manage_options')`. Add `wp_nonce_field('torob-scraper-dashboard', 'nonce')` to the form. | `dashboard-page.php` |
| 2 | SEC-001 | Add `check_ajax_referer('torob-scraper-nonce', 'nonce')` + `current_user_can('manage_options')` + `esc_url_raw(wp_unslash($_POST['test_url']))` + `wp_http_validate_url()` to `torob_test_scraper_ajax`. | `ajax-handler.php:531` |
| 3 | SEC-002 | Replace innerHTML template in "Load More" JS with DOM API (`document.createElement()`, `.textContent`). Use `json_encode($data, JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_QUOT \| JSON_HEX_AMP)` for the initial log data. | `dashboard-logs-tab.php:100–128` |

### 7.2 Tier 2 — High Priority

| # | Finding | Action | File |
|---|---------|--------|------|
| 4 | SEC-003 | Add `if (!current_user_can('manage_options')) { wp_send_json_error('Unauthorized'); }` to handlers at lines 548, 595, 675, 768, 783, 798. | `ajax-handler.php` |
| 5 | SEC-004 | Add `check_ajax_referer('torob_cron_nonce', 'nonce')` to `torob_scraper_delete_cron_job`. Update JS caller to send the nonce. | `ajax-handler.php:724`, `dashboard.js:279` |
| 6 | SEC-005 | Add `wp_nonce_field('torob-scraper-dashboard', 'nonce')` to the dashboard products form. (Covered by SEC-014 fix.) | `dashboard-page.php` |

### 7.3 Tier 3 — Medium Priority

| # | Finding | Action | File |
|---|---------|--------|------|
| 7 | SEC-006 | Add `admin/.htaccess` with `Require all denied`. Or move log files to `WP_CONTENT_DIR . '/torob-scraper/'`. | `admin/` |
| 8 | SEC-007 | Wrap `$service['name']` and `$service['url']` with `esc_attr()` in crawler tab rendering. | `dashboard-crawler-tab.php:44–45` |
| 9 | SEC-008 | Add `wp_http_validate_url()` check to REST API `torob_url` parameter. | `rest-api.php:14` |

### 7.4 Tier 4 — Low Priority

| # | Finding | Action | File |
|---|---------|--------|------|
| 10 | SEC-009 | Add `wp_unslash()` before `$_POST` access in all 5 affected files. | Multiple |
| 11 | SEC-010 | Add `$wpdb->prepare()` to the 6 raw queries for consistency (no injection risk, but best practice). | `min-prices.php`, `ajax-handler.php`, `dashboard-general-tab.php` |
| 12 | SEC-011 | Add `esc_attr()`/`esc_url()` to remaining unescaped attributes in table rendering. | `dashboard-products-table.php`, `variation-row-renderer.php` |
| 13 | SEC-012 | Add `wp_http_validate_url()` to proxy service URL validation on save. | `dashboard-crawler-tab.php:22` |
| 14 | SEC-013 | Scope `admin_notices` handler to plugin pages only (check `$hook` or `get_current_screen()`). | `ajax-handler.php:4–27` |

### 7.5 Security Verification Checklist

After all security fixes are applied, verify:
- [ ] No top-level POST handler exists in any included file without `is_admin()` + nonce + capability.
- [ ] All 15 AJAX handlers have both `check_ajax_referer()` and `current_user_can()`.
- [ ] No `innerHTML` or `.append(html_string)` in any JavaScript.
- [ ] All dynamic output uses `esc_html()`, `esc_attr()`, or `esc_url()`.
- [ ] All `$_POST`/`$_GET` access is preceded by `wp_unslash()`.
- [ ] All URLs passed to HTTP functions are validated with `wp_http_validate_url()`.
- [ ] Log files are not web-accessible (`.htaccess` or moved location).

---

## 8. Integration/Compatibility

### 8.1 Navasan Plugin Detection

**Addresses:** INT-01, INT-03

Add `torob_scraper_is_navasan_active()` to `includes/pricing-helpers.php`:

```php
function torob_scraper_is_navasan_active() {
    // Check for Navasan main plugin
    if (file_exists(WP_PLUGIN_DIR . '/mns-woocommerce-rate-based-products/mns-woocommerce-rate-based-products.php')) {
        return is_plugin_active('mns-woocommerce-rate-based-products/mns-woocommerce-rate-based-products.php');
    }
    // Check for Navasan Lite
    if (file_exists(WP_PLUGIN_DIR . '/mns-woocommerce-rate-based-products-lite/mns-woocommerce-rate-based-products-lite.php')) {
        return is_plugin_active('mns-woocommerce-rate-based-products-lite/mns-woocommerce-rate-based-products-lite.php');
    }
    return false;
}
```

**Usage points:**
- Currency product detection in the pricing engine.
- `admin_notices` handler (only show currency notice if Navasan is active).
- Dashboard General tab (show/hide currency settings).
- Dashboard form save (only write `_mnswmc_*` meta if Navasan is active).

### 8.2 Navasan Lite Handling

**Addresses:** INT-02

Navasan Lite uses the same meta key namespace (`_mnswmc_*`). The detection function checks for both plugins. No distinct handling is needed — the integration is identical for both.

### 8.3 Toman-Only Operation

**Addresses:** INT-10

When Navasan is not installed:
- All currency features are hidden/disabled.
- Products are treated as Toman-only.
- `_mnswmc_*` meta keys are not written.
- The `admin_notices` currency notice is not shown.
- The plugin functions normally for Toman pricing.

### 8.4 Version Declarations

**Addresses:** COMPAT-01, COMPAT-03

Add to plugin header in `torob-scraper.php`:
```
Requires at least: 6.0
WC requires at least: 8.0
WC tested up to: 9.0
Requires PHP: 7.0
```

> **Note:** Exact version numbers require owner confirmation. The values above are conservative minimums based on the WordPress/WooCommerce APIs used.

### 8.5 HPOS Compatibility

**Addresses:** COMPAT-02

**Source-verified assessment (2026-12-29 — SV-003 WITHDRAWN):** The plugin uses standard WooCommerce product APIs (`wc_get_product()`, `set_regular_price()`, `get_children()`, `is_type()`) and standard WordPress post-meta functions (`get_post_meta()` / `update_post_meta()`) for its own `_torob_scraper_*` keys. The plugin does not use HPOS-specific APIs, custom order tables, or any HPOS-specific data structures.

**Assessment:** The absence of an HPOS compatibility declaration in the plugin header is a documentation/compatibility-declaration gap, not evidence of incompatibility. The plugin's use of standard WooCommerce product APIs is consistent with HPOS-compatible operation. Whether the plugin functions correctly under HPOS requires runtime verification in a staging environment with HPOS enabled.

**Revised action:**
1. Declare HPOS compatibility using the documented WooCommerce API (not a manual header edit).
2. Verify HPOS behavior in a staging environment with HPOS enabled before declaring compatibility.
3. If a Navasan integration compatibility check is still relevant, describe it as a separate product-metadata integration check, not an HPOS storage requirement.

**Task impact:** Task 3.18 (Declare HPOS compatibility using the documented WooCommerce API) is correctly scoped. No meta access migration is required as part of this task.

### 8.6 jQuery Dependency

**Addresses:** COMPAT-08

The plugin uses jQuery (loaded by WordPress admin). No action needed — WordPress admin always loads jQuery. The dependency is declared in `wp_enqueue_script()`.

### 8.7 `woocommerce_product_set_price` Hook

**Addresses:** COMPAT-09

The plugin does not use the `woocommerce_product_set_price` filter. It calls `set_regular_price()` directly. This is acceptable — the filter is for modifying prices set by other plugins, not for the plugin's own price setting. No action needed.

### 8.8 Global Admin Footer Modification

**Addresses:** COMPAT-07

The plugin removes the WordPress admin footer text (`admin_footer_text` and `update_footer` filters). This is a site-wide modification that affects all plugins.

**Recommendation:** Remove these two filters. They are not related to the plugin's functionality and modify the admin experience for all plugins. If the owner wants to keep them, document this as an intentional side effect.

---

## 9. Data/Hooks/AJAX/REST/Cron

### 9.1 Dead Code Removal

**Addresses:** H-01, H-02, P-01, H-11

| # | Action | Detail |
|---|--------|--------|
| 1 | Remove legacy cron (H-01) | **Recommended:** Remove `torob_scraper_cron_event` scheduling from `torob-scraper.php` (lines 48–61), remove the deactivation cleanup (line 44), and remove `includes/updater.php`. The custom job system supersedes the legacy cron. **Alternative:** Hook `torob_scraper_run_auto_update()` to `torob_scraper_cron_event` with batch limits. |
| 2 | Remove dead JS (H-02) | Remove the 4 dead AJAX calls from `admin-scripts.js` (lines 16, 91, 131, 239) and the 1 from `dashboard-products-table.php` (line 872). Or implement the missing handlers if the functionality is needed. |
| 3 | Remove duplicate function (P-01) | Remove `torob_scraper_get_variable_product_price()` from `dashboard-products-table.php`. Keep the version in `dashboard-page.php` (it wins via load order and is the one actually used). |
| 4 | Fix nonce mismatch (H-11) | Change `dashboard-products-table.php:887` to use `torobScraper.nonce` instead of `torobScraper.list_nonce` when calling `torob_scraper_bulk_action`. |

### 9.2 Cron Fixes

**Addresses:** H-03, H-05, H-06, H-08

| # | Finding | Action |
|---|---------|--------|
| 1 | H-03: `sleep(10)` | Remove `sleep(10)` from `torob-scraper.php:122`. If a delay is needed for proxy caching, use a transient-based flag: the check job sets `set_transient('torob_scraper_check_done_{job_id}', true, 30)`, the apply job checks for it. Or simply remove the sleep if the proxy does not require a delay. |
| 2 | H-05: Cron callbacks on every request | Wrap the cron job callback registration in `torob-scraper.php:76–143` with `if (defined('DOING_CRON') && DOING_CRON)`. |
| 3 | H-06: Deactivation doesn't clear custom jobs | Add to the deactivation handler: iterate `torob_scraper_cron_jobs` option and call `wp_clear_scheduled_hook('torob_scraper_run_job_{id}')` for each job. |
| 4 | H-08: `cron_schedules` reads all jobs | Cache the cron jobs in a static variable within the filter callback to avoid repeated option reads within the same request. |

### 9.3 AJAX Handler Fixes

**Addresses:** H-02, H-07, H-11

| # | Finding | Action |
|---|---------|--------|
| 1 | H-02: 5 missing handlers | Either implement the handlers or remove the dead JS (see 9.1). The 4 in `admin-scripts.js` are from the old product edit page — remove them. The 1 in `dashboard-products-table.php` (`torob_scraper_bulk_apply_prices`) is a duplicate of `torob_scraper_bulk_action` — remove the duplicate call. |
| 2 | H-07: REST `product_id` unused | Remove the `product_id` parameter from the REST route or use it for logging. **Recommended:** Remove it — the price fetch depends solely on `torob_url`. |
| 3 | H-11: Nonce mismatch | Fix in `dashboard-products-table.php:887` (see 9.1). |

### 9.4 REST API

**Addresses:** H-07, SEC-008

- Remove unused `product_id` parameter (H-07).
- Add `wp_http_validate_url()` to `torob_url` (SEC-008).
- Keep `permission_callback` with `current_user_can('edit_products')` (already correct).

### 9.5 `admin_notices` Scoping

**Addresses:** H-04, SEC-013

Scope the `admin_notices` handler in `ajax-handler.php:4–27` to plugin pages only:
```php
add_action('admin_notices', function () {
    $screen = get_current_screen();
    if (!$screen || strpos($screen->id, 'torob') === false) {
        return;
    }
    // ... existing notice code ...
});
```

### 9.6 `min-prices.php` Loading

**Addresses:** COMPAT-10

The file is loaded via `require_once` in `ajax-handler.php:763` but the bootstrap line is commented out. This is confusing but functional.

**Action:** Add a comment in `torob-scraper.php` explaining that `min-prices.php` is loaded by `ajax-handler.php`. Do NOT uncomment the bootstrap line (would cause a double-include, though `require_once` prevents actual double-loading). The file is preserved per decision P02.

---

## 10. Performance

### 10.1 Batch Limits for HTTP Calls

**Addresses:** P-12, P-13, H-03

| Function | Current | Target |
|----------|---------|--------|
| `torob_scraper_check_prices_for_ids()` | Processes all IDs in one run | Process 10 per run. If more remain, `wp_schedule_single_event(time() + 5, $hook_name, $remaining_ids)`. |
| `torob_scraper_apply_prices_for_ids()` | Processes all IDs in one run | Process 10 per run. Same continuation pattern. |
| `torob_scraper_run_auto_update()` | Loads ALL products (`posts_per_page => -1`) | **Remove** (if legacy cron is removed) or add pagination (50 per batch). |

**Batch continuation pattern:**
```php
$batch_size = 10;
$batch = array_slice($product_ids, 0, $batch_size);
$remaining = array_slice($product_ids, $batch_size);

// Process $batch...

if (!empty($remaining)) {
    wp_schedule_single_event(time() + 5, $hook_name, [$remaining, $job_id]);
}
```

### 10.2 N+1 Query Fix in Table Rendering

**Addresses:** P-08

The dashboard products table (`dashboard-products-table.php`) calls `get_post_meta()` for each product in the loop. For a table with 100 products, this is 100+ individual meta queries.

**Fix:** Use a single `WP_Query` with `meta_query` to pre-load the needed meta values, or use `get_posts()` with `meta_key`/`meta_value` parameters. Alternatively, use a single `$wpdb` query with `IN` clause to fetch all needed meta in one query.

### 10.3 Sort Performance

**Addresses:** P-06, P-07

The table sort callback calls `wc_get_product()` for each product during sorting (O(n log n) product loads).

**Fix:** Pre-load all products before sorting. Use `wc_get_products()` with `limit => -1` and the relevant `meta_key`/`orderby` parameters, or pre-load into an array and sort the array.

### 10.4 File Write Locking

**Addresses:** P-10

Add `LOCK_EX` to all `file_put_contents()` calls in `scraper.php`:
```php
file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);
```

### 10.5 Atomic Log Trimming

**Addresses:** P-11

Replace the current trim (read all lines, slice, write back) with:
1. Write trimmed content to a temporary file.
2. `rename()` the temp file over the original (atomic on most filesystems).

### 10.6 JS Bulk Operations

**Addresses:** P-09

Replace sequential AJAX calls in `dashboard.js` bulk operations with `Promise.all()` with a concurrency limit (e.g., 5 concurrent requests).

### 10.7 `ajaxurl` Global

**Addresses:** P-19, P-20

Replace `window.ajaxurl` usage with the localized `torobScraper.ajax_url` variable (already available via `wp_localize_script`).

### 10.8 Lazy Category Loading

**Addresses:** P-21

Load product categories in `dashboard-products-table.php` only when the category filter is actually used (not on every page load).

### 10.9 Unregistered Options

**Addresses:** P-14

Register `torob_scraper_minimum_toman_percent` and `torob_scraper_minimum_currency_percent` via `register_setting()` to make them appear in the Settings API and be properly sanitized.

---

## 11. Backward Compatibility

### 11.1 Meta Key Compatibility

All existing post meta keys remain unchanged:

| Meta Key | Status |
|----------|--------|
| `_torob_scraper_link` | Unchanged |
| `_torob_scraper_cheapest_price` | Unchanged |
| `_torob_scraper_min_price` | Unchanged |
| `_torob_scraper_min_price_currency` | Unchanged |
| `_torob_scraper_discount` | Unchanged |
| `_torob_price_type` | Unchanged |
| `_mnswmc_active` | Unchanged (written only if Navasan active) |
| `_mnswmc_currency_id` | Unchanged |
| `_mnswmc_currency_value` | Unchanged (read-only) |
| `_mnswmc_regular_price` | Unchanged (written only if Navasan active) |
| `_mnswmc_dependence_type` | Unchanged |

### 11.2 Option Compatibility

All existing option names remain unchanged:

| Option | Status |
|--------|--------|
| `torob_scraper_cron_jobs` | Unchanged (existing job data remains valid) |
| `torob_scraper_crawl_services` | Unchanged |
| `torob_scraper_enable_daily_update` | Unchanged (if legacy cron is removed, this option becomes inert) |
| `torob_scraper_fallback_min_percent` | Unchanged |
| `torob_scraper_default_currency_id` | Unchanged |
| `torob_scraper_default_dependence_type` | Unchanged |
| `torob_scraper_competitive_discount` | Unchanged (now actually used by apply paths) |
| `torob_scraper_last_rate` | Unchanged |
| `torob_scraper_last_update` | Unchanged |
| `torob_scraper_debug_mode` | Unchanged (standardized to `=== 'yes'`) |

### 11.3 AJAX Action Compatibility

| Action | Status |
|--------|--------|
| `torob_scraper_bulk_action` | Unchanged |
| `torob_scraper_add_to_scrap_list` | Unchanged |
| `torob_scraper_get_scrap_list_products` | Unchanged |
| `torob_scraper_remove_products_from_list` | Unchanged |
| `torob_scraper_rename_scrap_list` | Unchanged |
| `torob_scraper_delete_scrap_list` | Unchanged |
| `torob_scraper_get_scrap_lists` | Unchanged |
| `torob_test_scraper_ajax` | Unchanged (security checks added) |
| `torob_scraper_add_cron_job` | Unchanged |
| `torob_scraper_toggle_cron_status` | Unchanged |
| `torob_scraper_get_cron_jobs` | Unchanged |
| `torob_scraper_delete_cron_job` | Unchanged (nonce added) |
| `torob_apply_min_price_toman_bulk` | Unchanged |
| `torob_apply_min_price_currency_bulk` | Unchanged |
| `torob_update_min_price_toman_currency` | Unchanged |
| `torob_scraper_check_price` | **Removed** (dead code) |
| `torob_scraper_apply_variation_prices` | **Removed** (dead code) |
| `torob_scraper_fetch_products` | **Removed** (dead code) |
| `torob_scraper_apply_price_ajax` | **Removed** (dead code) |
| `torob_scraper_bulk_apply_prices` | **Removed** (dead code, duplicate of `torob_scraper_bulk_action`) |

### 11.4 Cron Compatibility

- Existing custom cron jobs in `torob_scraper_cron_jobs` option remain valid.
- The `torob_custom_{job_id}` schedule key and `torob_scraper_run_job_{id}` hook name are unchanged.
- If the legacy cron is removed, the `torob_scraper_enable_daily_update` option becomes inert (no error, no effect).

### 11.5 Navasan Compatibility

- The `_mnswmc_*` meta key namespace is unchanged.
- The plugin reads and writes the same meta keys as before.
- If Navasan is not installed, the plugin does not write `_mnswmc_*` meta (new behavior — previously it would write regardless).
- Existing products with `_mnswmc_*` meta set continue to work when Navasan is reinstalled.

### 11.6 REST API Compatibility

- `POST /torob/v1/check` route remains available.
- The `product_id` parameter is removed (it was unused). Clients sending it will not break — the parameter is simply ignored.
- The `torob_url` parameter remains required.

### 11.7 Behavioral Changes (Intentional)

| Change | Before | After | Impact |
|--------|--------|-------|--------|
| Discount fallback | Apply paths: no fallback. Display paths: global option fallback. | All paths: global option fallback when per-product meta is absent. | Apply paths now use the global discount when per-product is unset. This is the **intended** behavior (resolves BL-01). |
| Parent fallback | Cron: disabled. AJAX: enabled. | Both: enabled. | Cron now applies to parent when no valid variations exist (resolves BL-04). |
| Guard condition | Different per path. | Unified across all paths. | Display now matches apply (resolves BL-02, BL-03). |
| Currency logging | No production log for currency products. | Production log added. | Currency price changes are now auditable (resolves BL-07). |
| Global discount write | Overwritten on every product save. | Written only from General Settings. | Per-product saves no longer affect the global default (resolves BL-14). |
| `round($val, -3)` | Used in dashboard form save. | Removed. | Minimum prices are no longer rounded to nearest 1000 (resolves BL-08). |

---

## 12. Prioritized Backlog

### Tier 1 — Critical (Do First)

| # | Task | Findings | Effort |
|---|------|----------|--------|
| 1.1 | Add auth/nonce/capability to dashboard form POST | SEC-014, SEC-005 | S |
| 1.2 | Add nonce + capability to `torob_test_scraper_ajax` | SEC-001 | S |
| 1.3 | Replace innerHTML with DOM API in logs tab | SEC-002 | M |
| 1.4 | Add capability checks to 6 AJAX handlers | SEC-003 | S |
| 1.5 | Add nonce to `torob_scraper_delete_cron_job` | SEC-004 | S |

### Tier 2 — High (Do Next)

| # | Task | Findings | Effort |
|---|------|----------|--------|
| 2.1 | Create `torob_scraper_calculate_suggested_price()` | BL-01–BL-04, BL-06, BL-08, P-02, P-03 | L |
| 2.2 | Create `torob_scraper_get_currency_rate()` | BL-05, P-02, INT-04 | S |
| 2.3 | Create `torob_scraper_get_discount()` | BL-01, BL-14 | S |
| 2.4 | Create `torob_scraper_is_navasan_active()` | INT-01, INT-03 | S |
| 2.5 | Migrate all 14 pricing locations to shared function | BL-01–BL-08 | L |
| 2.6 | Migrate all 8 rate-reading locations to shared function | BL-05, P-02 | M |
| 2.7 | Add currency product logging | BL-07 | S |
| 2.8 | Remove `round($val, -3)` | BL-08 | S |
| 2.9 | Remove global discount overwrite in meta-box | BL-14 | S |
| 2.10 | Fix malformed HTML in products table | P-04 | M |
| 2.11 | Fix nonce mismatch in bulk action | H-11 | S |
| 2.12 | Remove legacy cron or hook it | H-01 | M |
| 2.13 | Remove dead JS (5 AJAX calls) | H-02 | S |
| 2.14 | Remove duplicate function | P-01 | S |
| 2.15 | Remove `sleep(10)` from cron | H-03 | S |
| 2.16 | Scope `admin_notices` to plugin pages | H-04, SEC-013 | S |
| 2.17 | Wrap cron callbacks in `DOING_CRON` | H-05 | S |
| 2.18 | Clear custom jobs on deactivation | H-06 | S |
| 2.19 | Add `LOCK_EX` to file writes | P-10 | S |
| 2.20 | Add `.htaccess` to `admin/` | SEC-006 | S |

### Tier 3 — Medium (Do After)

| # | Task | Findings | Effort |
|---|------|----------|--------|
| 3.1 | Add batch limits to cron check/apply | P-12, P-13 | M |
| 3.2 | Fix N+1 queries in table rendering | P-08 | M |
| 3.3 | Fix sort performance | P-06, P-07 | M |
| 3.4 | Atomic log trimming | P-11 | S |
| 3.5 | JS bulk operations with concurrency | P-09 | M |
| 3.6 | Replace `window.ajaxurl` with localized | P-19, P-20 | S |
| 3.7 | Lazy category loading | P-21 | S |
| 3.8 | Register unregistered options | P-14 | S |
| 3.9 | Add `wp_http_validate_url()` to REST | SEC-008 | S |
| 3.10 | Add `esc_attr()` to crawler tab | SEC-007 | S |
| 3.11 | Add `wp_unslash()` to all `$_POST` access | SEC-009 | M |
| 3.12 | Add `$wpdb->prepare()` to raw queries | SEC-010 | S |
| 3.13 | Add `esc_attr()`/`esc_url()` to table attributes | SEC-011 | S |
| 3.14 | Add `wp_http_validate_url()` to proxy URL | SEC-012 | S |
| 3.15 | Remove unused REST `product_id` param | H-07 | S |
| 3.16 | Cache `cron_schedules` option read | H-08 | S |
| 3.17 | Add version declarations to plugin header | COMPAT-01, COMPAT-03 | S |
| 3.18 | Declare HPOS compatibility using the documented WooCommerce API | COMPAT-02 | S |
| 3.19 | Remove global admin footer modification | COMPAT-07 | S |
| 3.20 | Add `min-prices.php` loading comment | COMPAT-10 | S |

**SSRF Evidence Boundary (Tasks 3.9, 3.14):**

The Stage 2.2 security audit (SEC-008, SEC-012) distinguishes two categories of SSRF risk:

1. **WordPress-side direct SSRF:** Architecturally **not possible** in this plugin. The plugin does not make direct HTTP requests to user-supplied URLs. All HTTP requests go through the proxy service.
2. **Proxy-side SSRF:** **UNVERIFIED**. The proxy service is a third-party service whose source code is not available. It is unknown whether the proxy service validates the target URL before making the request.

`wp_http_validate_url()` on the WordPress side validates the URL format and blocks certain schemes (e.g., `file://`, `gopher://`), but it does **not** resolve the unverified proxy-side risk. The validation is a defense-in-depth measure that:
- Prevents malformed or unexpected URL schemes from reaching the proxy.
- Provides a WordPress-side audit trail of what URLs were submitted.
- Does **not** guarantee that the proxy service will not make requests to internal network addresses.

Tasks 3.9 and 3.14 should be understood as WordPress-side validation only. The proxy-side SSRF risk remains unverified and is out of scope for this remediation plan.

### Tier 4 — Low (Do Last)

| # | Task | Findings | Effort |
|---|------|----------|--------|
| 4.1 | Standardize debug mode check | P-05 | S |
| 4.2 | Standardize log format | Optional Improvement — No supporting audit finding | S |
| 4.3 | Standardize log trimming | P-11 | S |
| 4.4 | Standardize log file path | P-22 | S |
| 4.5 | Add `wp_http_validate_url()` to all HTTP calls | SEC-001 (extended) | M |
| 4.6 | Add `wp_unslash()` to `$_GET` access | SEC-009 (extended) | S |
| 4.7 | Add `esc_html()` to remaining unescaped output | SEC-011 (extended) | M |
| 4.8 | Add `wp_kses_post()` to rich text output | SEC-011 (extended) | S |
| 4.9 | Add `sanitize_text_field()` to all text inputs | SEC-009 (extended) | M |
| 4.10 | Add `intval()` to all numeric inputs | SEC-009 (extended) | S |

**SSRF Evidence Boundary (Task 4.5):**

Task 4.5 extends the `wp_http_validate_url()` validation to all HTTP call sites, including the `torob_test_scraper_ajax` handler (SEC-001). The same evidence boundary applies as documented for Tasks 3.9 and 3.14: this is WordPress-side validation only and does not resolve the unverified proxy-side SSRF risk.

---

## 13. Implementation Sequence

### Phase A: Security (Tier 1)

**Goal:** Close all critical and high-priority security gaps.

| Step | Task | Files |
|------|------|-------|
| A1 | Add auth/nonce/capability to dashboard form POST | `dashboard-page.php` |
| A2 | Add nonce + capability to `torob_test_scraper_ajax` | `ajax-handler.php` |
| A3 | Replace innerHTML with DOM API in logs tab | `dashboard-logs-tab.php` |
| A4 | Add capability checks to 6 AJAX handlers | `ajax-handler.php` |
| A5 | Add nonce to `torob_scraper_delete_cron_job` | `ajax-handler.php`, `dashboard.js` |

**Verification:** Security checklist (Section 7.5) — items 1–5.

### Phase B: Shared Functions (Tier 2, Steps 1–4)

**Goal:** Create the shared pricing engine and helpers.

| Step | Task | Files |
|------|------|-------|
| B1 | Create `torob_scraper_calculate_suggested_price()` | `includes/pricing-helpers.php` |
| B2 | Create `torob_scraper_get_currency_rate()` | `includes/pricing-helpers.php` |
| B3 | Create `torob_scraper_get_discount()` | `includes/pricing-helpers.php` |
| B4 | Create `torob_scraper_is_navasan_active()` | `includes/pricing-helpers.php` |

**Verification:** Unit test each function with known inputs/outputs.

### Phase C: Migration (Tier 2, Steps 5–9)

**Goal:** Replace all inline pricing/rate code with shared function calls.

| Step | Task | Files |
|------|------|-------|
| C1 | Migrate 14 pricing locations | `dashboard-page.php`, `ajax-handler.php`, `dashboard-products-table.php`, `variation-row-renderer.php`, `meta-box.php`, `includes/pricing-helpers.php` |
| C2 | Migrate 8 rate-reading locations | Same files |
| C3 | Add currency product logging | `ajax-handler.php` |
| C4 | Remove `round($val, -3)` | `dashboard-page.php` |
| C5 | Remove global discount overwrite | `meta-box.php` |

**Verification:** Compare pricing output before/after for test products 13143 and 17028.

### Phase D: Bug Fixes (Tier 2, Steps 10–20)

**Goal:** Fix remaining high-priority bugs.

| Step | Task | Files |
|------|------|-------|
| D1 | Fix malformed HTML in products table | `dashboard-products-table.php` |
| D2 | Fix nonce mismatch in bulk action | `dashboard-products-table.php` |
| D3 | Remove legacy cron or hook it | `torob-scraper.php`, `includes/updater.php` |
| D4 | Remove dead JS (5 AJAX calls) | `admin-scripts.js`, `dashboard-products-table.php` |
| D5 | Remove duplicate function | `dashboard-products-table.php` |
| D6 | Remove `sleep(10)` from cron | `torob-scraper.php` |
| D7 | Scope `admin_notices` to plugin pages | `ajax-handler.php` |
| D8 | Wrap cron callbacks in `DOING_CRON` | `torob-scraper.php` |
| D9 | Clear custom jobs on deactivation | `torob-scraper.php` |
| D10 | Add `LOCK_EX` to file writes | `scraper.php` |
| D11 | Add `.htaccess` to `admin/` | `admin/.htaccess` |

**Verification:** Functional testing of all affected features.

### Phase E: Performance (Tier 3)

**Goal:** Address performance issues.

| Step | Task | Files |
|------|------|-------|
| E1 | Add batch limits to cron check/apply | `torob-scraper.php` |
| E2 | Fix N+1 queries in table rendering | `dashboard-products-table.php` |
| E3 | Fix sort performance | `dashboard-products-table.php` |
| E4 | Atomic log trimming | `scraper.php` |
| E5 | JS bulk operations with concurrency | `dashboard.js` |
| E6 | Replace `window.ajaxurl` with localized | `admin-scripts.js`, `dashboard.js` |
| E7 | Lazy category loading | `dashboard-products-table.php` |
| E8 | Register unregistered options | `dashboard-general-tab.php` |

**Verification:** Performance testing with large product sets.

### Phase F: Compatibility & Polish (Tier 3–4)

**Goal:** Address compatibility and remaining low-priority items.

| Step | Task | Files |
|------|------|-------|
| F1 | Add version declarations to plugin header | `torob-scraper.php` |
| F2 | Declare HPOS compatibility using the documented WooCommerce API | `torob-scraper.php` |
| F3 | Remove global admin footer modification | `torob-scraper.php` |
| F4 | Add `min-prices.php` loading comment | `torob-scraper.php` |
| F5 | Standardize debug mode check | `scraper.php` |
| F6 | Standardize log format | `scraper.php` |
| F7 | Standardize log trimming | `scraper.php` |
| F8 | Standardize log file path | `scraper.php` |
| F9 | Remaining security hardening | Multiple |

**Verification:** Full regression test.

---

## 14. Verification Strategy

### 14.1 Static Verification

| Check | Method |
|-------|--------|
| No unauthenticated POST handlers | Grep for `$_POST` in all PHP files; verify each is inside a function with auth checks |
| All AJAX handlers have nonce + capability | Grep for `wp_ajax_` in `ajax-handler.php`; verify each handler has `check_ajax_referer` and `current_user_can` |
| No `innerHTML` in JS | Grep for `innerHTML` in all JS files |
| All dynamic output escaped | Grep for `echo $` and `print $` in all PHP files; verify each uses `esc_*` |
| All `$_POST`/`$_GET` preceded by `wp_unslash` | Grep for `$_POST` and `$_GET` in all PHP files |
| All URLs validated | Grep for `wp_remote_get` and `wp_remote_post`; verify each URL is validated |
| No `sleep()` in cron | Grep for `sleep(` in all PHP files |
| No `posts_per_page => -1` | Grep for `posts_per_page` in all PHP files |
| No duplicate function definitions | Grep for `function torob_scraper_` and verify no duplicates |
| No dead AJAX actions | Cross-reference `wp_ajax_` hooks with JS `action:` parameters |

### 14.2 Functional Verification (Test Products)

Using authorized test products 13143 (simple) and 17028 (variable):

| Test | Expected Result |
|------|----------------|
| Check Torob price for 13143 | Price fetched and displayed in meta box |
| Apply suggested price for 13143 | Price updated, log entry written |
| Check Torob price for 17028 | Price fetched for parent, displayed per variation |
| Apply suggested price for 17028 | Variation prices updated, log entry written |
| Set min price for 13143 | Min price saved, suggested price respects floor |
| Set discount for 13143 | Discount saved, suggested price reflects discount |
| Bulk check for 13143 + 17028 | Both prices fetched |
| Bulk apply for 13143 + 17028 | Both prices updated |
| Add to scrap list | Product added to list |
| Create cron job | Job created, scheduled |
| Run cron job | Products checked/applied per job config |
| Delete cron job | Job removed, hook cleared |
| Dashboard form save | Settings saved, no unauthenticated access |
| Test scraper service | Service tested, result displayed |

### 14.3 Security Verification

| Test | Expected Result |
|------|----------------|
| POST to dashboard form without nonce | 403 or redirect, no data modified |
| POST to dashboard form without capability | 403, no data modified |
| AJAX call without nonce | `wp_send_json_error` |
| AJAX call without capability | `wp_send_json_error` |
| AJAX call with valid nonce but wrong capability | `wp_send_json_error` |
| Access log file via URL | 403 Forbidden |
| REST API call without auth | 401 Unauthorized |
| REST API call with valid auth but no capability | 403 Forbidden |

### 14.4 Pricing Consistency Verification

| Test | Expected Result |
|------|----------------|
| Display suggested price for 13143 | Matches apply suggested price (same formula) |
| Apply suggested price for 13143 | Same value as displayed |
| Display suggested price for 17028 variation | Matches apply suggested price |
| Guard fail (cheapest < 0.8 × min) | Display: "no change". Apply: no change. |
| Guard pass (cheapest > current) | Display: suggested price. Apply: price updated. |
| No Torob data | Display: empty. Apply: no change. |
| Currency product (if Navasan active) | Price in currency units, log entry written |

### 14.5 Regression Verification

| Test | Expected Result |
|------|----------------|
| Existing cron jobs still work | Jobs run, products updated |
| Existing scrap lists still work | Lists display, products can be added/removed |
| Existing meta data preserved | All `_torob_scraper_*` and `_mnswmc_*` meta unchanged |
| Existing options preserved | All `torob_scraper_*` options unchanged |
| Plugin activation/deactivation | No errors, cron hooks properly managed |
| Navasan not installed | Plugin works in Toman-only mode, no errors |
| Navasan installed | Currency features available, no errors |

---

## 15. Unresolved Risks/Owner Decisions

### 15.1 Navasan Toman Sync Mechanism

**Status:** `[UNVERIFIED]`

The Navasan main plugin contains encrypted source code. The mechanism by which Navasan syncs Toman prices from `_mnswmc_regular_price` is not documented or verifiable.

**Risk:** If the sync mechanism changes or is removed in a future Navasan update, currency product prices may not sync to Toman.

**Mitigation:**
- Monitor Navasan plugin updates.
- Test currency product price sync after each Navasan update.
- Document the expected behavior in the plugin's README.

### 15.2 Proxy Service Reliability

**Status:** `[UNVERIFIED]`

The proxy service is an external dependency. Its reliability, rate limits, and response format are not documented.

**Risk:** If the proxy service changes its API or becomes unavailable, price fetching will fail.

**Mitigation:**
- Add error handling and logging for proxy failures.
- Add a timeout to all HTTP requests (currently not set).
- Document the expected proxy API format.

### 15.3 WordPress/WooCommerce Version Compatibility

**Status:** `[UNVERIFIED]`

The exact WordPress and WooCommerce versions on the production site are not confirmed.

**Risk:** The plugin may use APIs that are deprecated or removed in newer versions.

**Mitigation:**
- Confirm the production WordPress and WooCommerce versions.
- Add version declarations to the plugin header.
- Test against the confirmed versions.

### 15.4 HPOS Compatibility Declaration

**Status:** `[UNVERIFIED]`

The production site may or may not have HPOS enabled.

**Risk:** If HPOS is enabled, the plugin's use of standard WooCommerce product APIs should work, but this needs runtime verification.

**Mitigation:**
- Confirm whether HPOS is enabled on the production site.
- Test the plugin with HPOS enabled in a staging environment.
- Declare HPOS compatibility using the documented WooCommerce API (not a manual header edit).

### 15.5 PHP Version

**Status:** `[UNVERIFIED]`

The PHP version on the production server is not confirmed.

**Risk:** The plugin uses PHP 7.0+ features (null coalescing operator). If the server runs PHP 5.x, the plugin will fail.

**Mitigation:**
- Confirm the production PHP version.
- Add `Requires PHP: 7.0` to the plugin header.

### 15.6 Cron Reliability

**Status:** `[UNVERIFIED]`

WP-Cron relies on site traffic to trigger. If the site has low traffic, cron jobs may not run on schedule.

**Risk:** Scheduled price updates may be delayed or not run at all.

**Mitigation:**
- Document the WP-Cron limitation.
- Consider a real cron job (server-level) for production.
- Add a "last run" timestamp to each cron job for monitoring.

### 15.7 Log File Growth

**Status:** `[UNVERIFIED]`

The log file is trimmed at 5000 lines, but the trimming is not atomic and may fail under concurrent writes.

**Risk:** Log file may grow unbounded if trimming fails, or data may be lost if trimming is not atomic.

**Mitigation:**
- Implement atomic log trimming (Section 10.5).
- Add `LOCK_EX` to file writes (Section 10.4).
- Monitor log file size.

### 15.8 Owner Decisions Required

| # | Decision | Options | Impact |
|---|----------|---------|--------|
| 1 | Legacy cron: remove or hook? | A: Remove entirely. B: Hook with batch limits. | A is cleaner. B preserves backward compatibility. |
| 2 | Global admin footer: keep or remove? | A: Remove (recommended). B: Keep. | A is cleaner. B preserves current behavior. |
| 3 | Version numbers for plugin header | Owner to confirm exact WP/WC/PHP versions. | Required for COMPAT-01, COMPAT-03. |
| 4 | Batch size for cron | 10 (recommended) or other. | Affects cron execution time. |
| 5 | `min-prices.php` future use | Owner to confirm intended use. | File is preserved per P02 but purpose is unclear. |
| 6 | Price update policy | A: Current behavior (guard `cheapest >= 0.8 × min` blocks all updates when Torob price is too low; no separate toggle). B: Add explicit price-update policy controls. C: Add a configurable guard percentage (currently hardcoded 0.8). | Affects pricing engine design (Section 6.1). Current behavior is the de facto policy with no owner-documented intent. |

---

## 16. Exit Criteria

The remediation is considered complete when all of the following are met:

### 16.1 Security

- [ ] All 14 SEC findings are resolved.
- [ ] Security verification checklist (Section 7.5) passes.
- [ ] No unauthenticated POST handlers exist.
- [ ] All AJAX handlers have nonce + capability checks.
- [ ] No `innerHTML` in JavaScript.
- [ ] Log files are not web-accessible.

### 16.2 Pricing Consistency

- [ ] All 14 pricing locations use `torob_scraper_calculate_suggested_price()`.
- [ ] All 8 rate-reading locations use `torob_scraper_get_currency_rate()`.
- [ ] All 14 discount-reading locations use `torob_scraper_get_discount()`.
- [ ] Display and apply paths produce identical results for the same input.
- [ ] Currency products are logged in the production log.
- [ ] `round($val, -3)` is removed.
- [ ] Global discount is not overwritten on product save.

### 16.3 Bug Fixes

- [ ] Malformed HTML in products table is fixed.
- [ ] Nonce mismatch in bulk action is fixed.
- [ ] Legacy cron is removed or hooked.
- [ ] Dead JS (5 AJAX calls) is removed.
- [ ] Duplicate function is removed.
- [ ] `sleep(10)` is removed from cron.
- [ ] `admin_notices` is scoped to plugin pages.
- [ ] Cron callbacks are wrapped in `DOING_CRON`.
- [ ] Custom jobs are cleared on deactivation.
- [ ] File writes use `LOCK_EX`.

### 16.4 Performance

- [ ] Cron check/apply has batch limits.
- [ ] N+1 queries in table rendering are fixed.
- [ ] Sort performance is improved.
- [ ] Log trimming is atomic.
- [ ] JS bulk operations use concurrency.
- [ ] `window.ajaxurl` is replaced with localized variable.

### 16.5 Compatibility

- [ ] Version declarations added to plugin header.
- [ ] HPOS compatibility declared using the documented WooCommerce API.
- [ ] Global admin footer modification removed (or documented).
- [ ] `min-prices.php` loading is documented.
- [ ] Navasan detection function is in place.
- [ ] Toman-only operation works without Navasan.

### 16.6 Verification

- [ ] Static verification (Section 14.1) passes.
- [ ] Functional verification (Section 14.2) passes for test products 13143 and 17028.
- [ ] Security verification (Section 14.3) passes.
- [ ] Pricing consistency verification (Section 14.4) passes.
- [ ] Regression verification (Section 14.5) passes.

### 16.7 Documentation

- [ ] This document is committed to the repository.
- [ ] `PROJECT-ROADMAP.md` is updated with remediation status.
- [ ] Memory Bank files are updated.
- [ ] All owner decisions (Section 15.8) are recorded in `.clinerules/decisions.md`.

---

## 17. Out-of-Scope

The following items are explicitly **out of scope** for this remediation plan:

### 17.1 Feature Development

- New features (e.g., price history, price alerts, email notifications).
- Frontend/storefront changes.
- New admin pages or tabs.
- New REST API endpoints.
- New AJAX actions.

### 17.2 Refactoring

- Converting the plugin to OOP (class-based architecture).
- Splitting `ajax-handler.php` (800+ lines) into multiple files.
- Splitting `dashboard-page.php` (500+ lines) into multiple files.
- Renaming functions or meta keys.
- Changing the plugin's file structure.

### 17.3 Testing Infrastructure

- Setting up a test environment (WordPress Studio, Docker, etc.).
- Writing unit tests (PHPUnit).
- Writing integration tests.
- Setting up CI/CD pipelines.

### 17.4 External Dependencies

- Modifying the Navasan plugin.
- Modifying the proxy service.
- Modifying the Torob.com website.
- Modifying the WordPress core.
- Modifying the WooCommerce core.

### 17.5 Production Operations

- Deploying changes to the production site.
- Modifying production data.
- Running bulk operations on production.
- Changing production configuration.

### 17.6 Documentation

- Writing user documentation (README, help pages).
- Writing API documentation.
- Writing changelog entries.
- Translating the plugin to additional languages.

### 17.7 Design

- Redesigning the admin UI.
- Changing the color scheme or layout.
- Adding new visual elements.
- Improving accessibility (WCAG compliance).

### 17.8 Performance (Beyond Scope)

- Database indexing optimization.
- Caching layer implementation (Redis, Memcached).
- CDN configuration.
- Image optimization.
- Minification of CSS/JS.

### 17.9 Security (Beyond Scope)

- Penetration testing.
- Security audit by a third party.
- Implementing a Web Application Firewall (WAF).
- Rate limiting for API endpoints.
- Two-factor authentication for admin access.

---

## 18. Validation Record

**Date:** 2026-12-29
**Validator:** Cline
**Scope:** Cross-reference of all 55 backlog tasks against the 6 Stage 2 audit reports.

**Task Classification Summary:** Of the 55 backlog tasks, 54 are audit-driven remediation tasks (mapped to one or more Stage 2 findings) and 1 is an optional code-quality improvement with no supporting audit finding (Task 4.2). The total backlog count remains 55; the audit-driven remediation count is 54.

### 18.1 Task Reference Corrections

The following task-to-finding reference errors were identified and corrected during validation:

| Task | Original Reference | Corrected Reference | Reason |
|------|-------------------|---------------------|--------|
| 2.10 | H-09 | P-04 | H-09 is about `admin_enqueue_scripts` registered in two files. P-04 is the correct finding for malformed HTML in `dashboard-products-table.php`. |
| 4.1 | P-15 | P-05 | P-15 is about redundant ABSPATH check in `min-prices.php`. P-05 is the correct finding for debug mode checked with three different truthiness patterns. |
| 4.2 | P-16 | Optional Improvement — No supporting audit finding | P-16 is about four ABSPATH checks in `dashboard-products-table.php`. No Stage 2 audit finding specifically addresses "log format" inconsistency. Task reclassified as an optional, independent code-quality improvement. It is not a remediation of any identified Stage 2 finding and is excluded from the count of audit-driven remediation tasks. |
| 4.3 | P-17 | P-11 | P-17 is about `$_POST` without `wp_unslash()` (category filter). P-11 is the correct finding for non-atomic log trimming. |
| 4.4 | P-18 | P-22 | P-18 is about `$_POST` without `wp_unslash()` (search term). P-22 is the correct finding for log files in `admin/` and `includes/` directories. |

### 18.2 Security Policy Consistency

Section 3.1 originally stated: "Every entry point (AJAX, REST, form POST, cron) must verify **both** nonce and capability." This was inconsistent with Section 5.4, which listed Cron callbacks with "N/A" for both nonce and capability.

**Resolution:** Section 3.1 was revised to define security requirements per entry-point type. The new policy distinguishes:
- Admin form POST: nonce + capability required
- Authenticated AJAX: nonce + capability required
- Public AJAX: nonce required, capability N/A (not used in this plugin)
- REST API: `permission_callback` with capability check (no nonce)
- Cron callbacks: `DOING_CRON` is a context indicator, not authentication; no nonce or capability required
- Internal function calls: no nonce or capability required

Section 5.4 was updated to be consistent with the revised Section 3.1.

### 18.3 SSRF Evidence Boundary

Tasks 3.9, 3.14, and 4.5 involve `wp_http_validate_url()` validation. The Stage 2.2 security audit (SEC-008, SEC-012) distinguishes:
- **WordPress-side direct SSRF:** Architecturally not possible (plugin does not make direct HTTP requests to user-supplied URLs).
- **Proxy-side SSRF:** UNVERIFIED (third-party service, source not available).

Clarification notes were added to Section 12 (Tier 3 and Tier 4) to make explicit that `wp_http_validate_url()` is a WordPress-side defense-in-depth measure that does not resolve the unverified proxy-side SSRF risk.

### 18.4 Finding Count Verification

The finding distribution in Section 2.1 was verified against the 6 Stage 2 audit reports:

| Stage | Findings | Critical | High | Medium | Low | Info | Verified |
|-------|----------|----------|------|--------|-----|------|----------|
| 2.2 Security | 14 | 1 | 3 | 4 | 4 | 2 | ✓ |
| 2.3 Business Logic | 15 | 0 | 3 | 4 | 6 | 2 | ✓ |
| 2.4 Hooks/API/Cron | 11 | 0 | 3 | 4 | 2 | 2 | ✓ |
| 2.5 Integrations/Compat | 21 | 0 | 0 | 7 | 8 | 6 | ✓ |
| 2.6 Performance/Quality | 22 | 0 | 2 | 12 | 6 | 2 | ✓ |
| **Total** | **83** | **1** | **11** | **31** | **26** | **14** | ✓ |

All counts match the authoritative audit reports.

### 18.5 Owner Decisions Preserved

The following 6 owner decisions remain explicitly unresolved and are not addressed by this validation:

1. Legacy cron: remove or hook? (Section 15.8, Item 1)
2. Global admin footer: keep or remove? (Section 15.8, Item 2)
3. Version numbers for plugin header (Section 15.8, Item 3)
4. Batch size for cron (Section 15.8, Item 4)
5. `min-prices.php` future use (Section 15.8, Item 5)
6. Price update policy (Section 15.8, Item 6)

### 18.6 Validation Checklist

| # | Check | Status |
|---|-------|--------|
| 1 | All 55 tasks cross-referenced against audit reports | ✓ |
| 2 | Task 2.10 reference corrected (H-09 → P-04) | ✓ |
| 3 | Task 4.1 reference corrected (P-15 → P-05) | ✓ |
| 4 | Task 4.2 reclassified as Optional Improvement (no supporting audit finding) | ✓ |
| 5 | Task 4.3 reference corrected (P-17 → P-11) | ✓ |
| 6 | Task 4.4 reference corrected (P-18 → P-22) | ✓ |
| 7 | Section 3.1 security policy revised for consistency with Section 5.4 | ✓ |
| 8 | Section 5.4 updated to be consistent with revised Section 3.1 | ✓ |
| 9 | SSRF evidence boundary clarified for Tasks 3.9, 3.14, 4.5 | ✓ |
| 10 | Finding counts verified against all 6 audit reports | ✓ |
| 11 | 5 owner decisions remain explicitly unresolved | ✓ |
| 12 | No code changes made (documentation only) | ✓ |

---

## 19. Source Code Verification Record

**Date:** 2026-12-29
**Method:** Static source-code inspection of all 12 plugin PHP files against 15 plan claims.
**Scope:** Verification only. No code changes, no production access, no log file inspection.

This section documents the source-code verification of 15 specific claims in this plan. Each entry records the claim, the source-code evidence, and the verdict.

### 19.1 Verification Summary

| # | Claim Area | Plan Section | Verdict | Action Taken |
|---|-----------|-------------|---------|-------------|
| 1 | Navasan detection | §8.1 | CONFIRMED — no detection exists | No correction needed |
| 2 | Currency sync contract | §6.3 | CONFIRMED — no sync in this plugin | No correction needed |
| 3 | Rate retrieval (dual sources) | §6.2 | CONFIRMED — two active sources | No correction needed |
| 4 | Pricing units (Toman) | §6.1 | CONFIRMED — all Toman, no Rial | No correction needed |
| 5 | Price update policy | §6.1 | NEW FINDING — guard is de facto policy | Added as Owner Decision #6 (§15.8) |
| 6 | Variable products | §6.1 | CONFIRMED — `get_children()` + per-variation meta | No correction needed |
| 7 | Cron batch continuation | §10.1 | CONFIRMED — `posts_per_page => -1`, no batching | No correction needed |
| 8 | Cron lifecycle (dead hook) | §9.2 | CONFIRMED — no callback for `torob_scraper_cron_event` | No correction needed |
| 9 | Performance (N+1, memory, sleep) | §10 | CONFIRMED — all three issues present | No correction needed |
| 10 | Task overlap (no mutex) | — | NEW FINDING — concurrent execution risk | Documented in §19.3 |
| 11 | Log file protection | §7.3 | CONFIRMED — no `.htaccess` in `admin/` | No correction needed |
| 12 | XSS/URL validation (missing nonce) | §7.1 | CONFIRMED — `esc_url_raw()` used, no nonce | No correction needed |
| 13 | AJAX capabilities | §7.2 | CONFIRMED — bulk action OK, 5 dead actions | No correction needed |
| 14 | HPOS compatibility | §8.5 | **CORRECTED** — SV-003 withdrawn; plugin uses standard WooCommerce APIs, no HPOS-specific code | §8.5 rewritten |
| 15 | Min version declarations | §8.4 | CONFIRMED — no `Requires at least` headers | No correction needed |

### 19.2 Detailed Verification Notes

#### 19.2.1 Navasan Detection (§8.1)

**Plan claim:** No plugin detection for Navasan/Navasan Lite exists.

**Source evidence:**
- No `is_plugin_active()` call anywhere in the plugin.
- `min-prices.php` reads `mnswmc_currency_rates` option directly.
- The bootstrap `require_once` for `min-prices.php` in `torob-scraper.php` line 24 is **commented out**.
- However, `min-prices.php` IS loaded via `require_once` in `ajax-handler.php` line 763.
- Active code in `ajax-handler.php` admin notice reads `_mnswmc_currency_value` post meta directly.

**Verdict:** CONFIRMED. The plan's proposed `torob_scraper_is_navasan_active()` helper is still needed.

#### 19.2.2 Currency Sync Contract (§6.3)

**Plan claim:** Torob Scraper updates foreign-currency price; Navasan handles Toman sync (P03).

**Source evidence:**
- No `set_regular_price()` call on Toman price in this plugin.
- No `save()` call that would trigger Navasan's Toman sync.
- Rate is read from `mnswmc_currency_rates` option (serialized array, `end()` of valid values).
- No sync/refresh mechanism in this plugin — relies entirely on Navasan.

**Verdict:** CONFIRMED.

#### 19.2.3 Rate Retrieval — Dual Sources (§6.2)

**Plan claim:** Currency rate is read from 3 different sources.

**Source evidence:**
- `min-prices.php`: `torob_get_current_rate()` reads `mnswmc_currency_rates` option.
- `ajax-handler.php` admin notice: reads `_mnswmc_currency_value` post meta.
- `dashboard-page.php` inline JS: reads rate from localized data (sourced from post meta).
- `min-prices.php` rate function is not called from active code paths (dead code in practice).

**Verdict:** CONFIRMED. Two active sources + one dead source. Plan's unified rate helper (Task 2.2) correctly addresses this.

#### 19.2.4 Pricing Units (§6.1)

**Plan claim:** All prices in Toman (integer) internally.

**Source evidence:**
- Meta field names: `_torob_scraper_min_price`, `_torob_scraper_discount`, `_torob_scraper_cheapest_price` — all Toman.
- Default discount: 10000 (Toman). No Rial conversion in active code.

**Verdict:** CONFIRMED.

#### 19.2.5 Price Update Policy (§6.1) — NEW FINDING

**Plan claim:** Guard condition `cheapest >= 0.8 * $min` blocks price updates when the Torob price falls below 80% of the minimum price.

**Source evidence:**
- If `cheapest < 0.8 * $min`, no price is applied (suggested = null).
- If `cheapest >= 0.8 * $min`, suggested price = `cheapest - discount` (floored at `min`).
- No separate price-update policy toggle exists.
- The 0.8 multiplier is hardcoded in multiple locations.

**Verdict:** NEW FINDING. De facto business policy with no owner-documented intent. Added as Owner Decision #6.

#### 19.2.6 Variable Products (§6.1)

**Plan claim:** Variable products use `get_children()` + per-variation meta.

**Source evidence:**
- `functions-cron.php`: checks `is_type('simple')` explicitly; variable path uses `get_children()`.
- `variation-row-renderer.php`: renders per-variation rows.
- No HPOS compatibility code.

**Verdict:** CONFIRMED.

#### 19.2.7 Cron Batch Continuation (§10.1)

**Plan claim:** No batching or continuation mechanism exists.

**Source evidence:**
- `updater.php`: `posts_per_page => -1`, single loop, no batch token.
- `functions-cron.php`: `sleep(10)` between iterations.

**Verdict:** CONFIRMED.

#### 19.2.8 Cron Lifecycle — Dead Hook (§9.2)

**Plan claim:** `torob_scraper_cron_event` is scheduled but has no callback.

**Source evidence:**
- `wp_schedule_event()` on `init` if option enabled.
- `wp_clear_scheduled_hook()` on deactivation.
- No `add_action('torob_scraper_cron_event', ...)` anywhere.
- List-based jobs have proper registration.

**Verdict:** CONFIRMED. Legacy cron fires into void.

#### 19.2.9 Performance Issues (§10)

**Plan claim:** N+1 queries, full product loading, `sleep(10)` blocking.

**Source evidence:**
- `dashboard-products-table.php`: per-product `get_post_meta()` in loop (N+1).
- `updater.php`: `posts_per_page => -1` loads all products into memory.
- `functions-cron.php`: `sleep(10)` blocks cron process.

**Verdict:** CONFIRMED. All three issues present.

#### 19.2.10 Task Overlap — No Mutex (NEW FINDING)

**Plan claim:** Not explicitly addressed in the plan.

**Source evidence:**
- Cron calls the shared `torob_scraper_apply_prices_for_ids()` function (`functions-cron.php:13`).
- The AJAX price-application path (`ajax-handler.php:43-314`) contains equivalent inline price-application logic. The AJAX path does not directly call the same shared function.
- Both paths write to the same `_torob_scraper_*` and `_mnswmc_*` meta keys.
- No mutex, lock, or transient-based guard prevents concurrent execution.

**Verdict:** NEW FINDING. Concurrency risk. The risk is a last-write-wins race condition on overlapping product IDs, not data corruption. A transient-based lock is not a reliable solution because it is not atomic (check-then-set race). See §19.3.

#### 19.2.11 Log File Protection (§7.3)

**Plan claim:** Log files in `admin/` are potentially web-accessible.

**Source evidence:**
- Log files: `admin/torob-scraper-log.txt`, `admin/torob-scraper-debug.txt`.
- No `.htaccess` in `admin/` directory.

**Verdict:** CONFIRMED. Task 1.6 needed.

#### 19.2.12 XSS/URL Validation — Missing Nonce (§7.1)

**Plan claim:** `dashboard-page.php` POST handler lacks nonce.

**Source evidence:**
- POST handler uses `esc_url_raw()` (correct sanitization) but no `check_admin_referer()`.
- Other forms use nonces correctly.

**Verdict:** CONFIRMED. Task 1.2 needed.

#### 19.2.13 AJAX Capabilities (§7.2)

**Plan claim:** Bulk action has proper checks; other AJAX actions are dead code.

**Source evidence:**
- Bulk action: `check_ajax_referer` + `current_user_can('edit_products')` — correct.
- 5 other AJAX actions in JS have no server handler.

**Verdict:** CONFIRMED. Task 2.11 correct.

#### 19.2.14 HPOS Compatibility (§8.5) — CORRECTED (SV-003 WITHDRAWN)

**Plan claim (original):** All APIs used are HPOS-compatible.

**Source evidence:**
- The plugin uses standard WooCommerce product APIs: `wc_get_product()`, `set_regular_price()`, `get_children()`, `is_type()`.
- The plugin uses standard WordPress post-meta functions: `get_post_meta()` / `update_post_meta()` for `_torob_scraper_*` keys.
- The plugin does not use HPOS-specific APIs, custom order tables, or any HPOS-specific data structures.
- No HPOS compatibility declaration exists in the plugin header.

**Verdict:** **CORRECTED (SV-003 WITHDRAWN).** The original correction (SV-003) claimed that direct `postmeta` access is HPOS-incompatible. This claim is withdrawn: the plugin uses standard WooCommerce product APIs and does not use HPOS-specific APIs. The absence of a compatibility declaration is a documentation gap, not evidence of incompatibility. §8.5 rewritten.

#### 19.2.15 Min Version Declarations (§8.4)

**Plan claim:** No `Requires at least` or `WC requires at least` headers.

**Source evidence:**
- `torob-scraper.php`: has `Version: 1.0.0` but no `Requires at least` or `WC requires at least`.

**Verdict:** CONFIRMED. Task 3.17 needed.

### 19.3 New Findings from Source Verification

| ID | Finding | Severity | Recommendation |
|----|---------|----------|---------------|
| SV-001 | No mutex/lock prevents concurrent execution of price-application logic from AJAX (inline) and cron (shared function). Both paths write to the same meta keys. | Medium (impact) / Low (likelihood) | The risk is a last-write-wins race condition, not data corruption. Severity (MEDIUM) describes potential impact; practical likelihood (LOW) reflects the narrow timing window. A transient-based lock is not a reliable solution (not atomic). Any future locking design requires an atomic acquisition mechanism and a defined stale-lock recovery strategy. Owner decision: implement a suitable locking mechanism or explicitly accept the documented race risk. Fold into Tier 2. |
| SV-002 | Price update policy is de facto (hardcoded 0.8 guard) with no owner-documented intent | Low (business) | Owner Decision #6 (§15.8). Resolve before pricing engine. |
| SV-003 | **WITHDRAWN** — Original claim that direct `postmeta` access is HPOS-incompatible is not supported. The plugin uses standard WooCommerce product APIs and does not use HPOS-specific APIs. The absence of a compatibility declaration is a documentation gap, not evidence of incompatibility. | N/A | §8.5 corrected. Task 3.18 re-scoped to use the documented WooCommerce API. |

### 19.4 Verification Limitations

- Static source-code analysis only. No runtime testing performed.
- `min-prices.php` behavior verified by reading include chain, not by execution.
- HPOS compatibility requires runtime verification in a staging environment with HPOS enabled. The plugin uses standard WooCommerce product APIs; no HPOS-specific code was found.
- Concurrency risk (SV-001) is theoretical — requires simultaneous AJAX and cron execution on overlapping product IDs. The risk is a last-write-wins race condition, not data corruption.

---

*End of document.*
