# Consolidated Technical Audit — Final Report

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**Scope:** Consolidation of all 6 audit stages for the Ani Torob Scraper plugin.
**Method:** Static code reading of all 20 source files. No log file contents inspected. No live-site testing.

---

## 1. Executive Summary

The Ani Torob Scraper plugin underwent a comprehensive 6-stage technical audit covering security, business logic, source inventory, hooks/API/cron, integrations/compatibility, and performance/code quality. The audit identified **83 findings** across all stages.

**The most critical finding** is an **unauthenticated modification of product pricing and currency metadata** via a top-level POST handler in `dashboard-page.php` (SEC-014). This handler executes on any POST request without authentication, nonce, or capability check, and modifies nine pricing and currency metadata keys.

**Key themes across all stages:**

1. **Security:** 1 Critical, 3 High, 4 Medium, 4 Low, 2 Informational findings. The most severe is the unauthenticated POST handler. 7 of 15 AJAX handlers lack capability checks.
2. **Business Logic:** 15 findings documenting pricing formula duplication (14 locations), inconsistent guard conditions, inconsistent discount sourcing, and currency rate sourcing from 3 different sources.
3. **Source Inventory:** 20 source files, 4,796 lines, no OOP structure, no autoloader. `min-prices.php` loading is inconsistent.
4. **Hooks/API/Cron:** 11 findings. Legacy cron has no callback. 5 AJAX actions have no server handler. `sleep(10)` in cron path.
5. **Integrations/Compatibility:** 21 findings (11 INT + 10 COMPAT). No plugin detection for Navasan. Navasan Lite compatibility confirmed. No version declarations.
6. **Performance/Code Quality:** 22 findings. Repeated metadata access pattern (N+1) in table rendering. O(n log n) sort callback with repeated product loads. Unbounded HTTP calls. No `LOCK_EX` on file writes.

**Overall risk assessment:** The plugin has **1 Critical** and **11 High** severity findings that should be addressed before production use. The Critical finding (unauthenticated POST handler) is a security vulnerability that could allow any visitor to modify product prices.

---

## 2. Audit Stages & Finding Counts

| Stage | Report | Findings | Critical | High | Medium | Low | Info |
|-------|--------|----------|----------|------|--------|-----|------|
| 2.1 Source Inventory | `2026-12-27-source-inventory.md` | — | — | — | — | — | — |
| 2.2 Security | `2026-12-27-security-audit.md` | 14 | 1 | 3 | 4 | 4 | 2 |
| 2.3 Business Logic | `2026-12-27-business-logic-audit.md` | 15 | 0 | 3 | 4 | 6 | 2 |
| 2.4 Hooks/API/Cron | `2026-12-27-hooks-api-cron-audit.md` | 11 | 0 | 3 | 4 | 2 | 2 |
| 2.5 Integrations/Compat | `2026-12-27-integrations-compatibility-audit.md` | 21 | 0 | 0 | 7 | 8 | 6 |
| 2.6 Performance/Quality | `2026-12-27-performance-quality-audit.md` | 22 | 0 | 2 | 12 | 6 | 2 |
| **Total** | | **83** | **1** | **11** | **31** | **26** | **14** |

> **Note:** Stage 2.1 (Source Inventory) is a reference document, not a findings report. It documents the file inventory, loading order, and architecture. Findings from this stage are incorporated into the other stages.

---

## 3. Critical & High Severity Findings

### 3.1 Critical (1)

| ID | Stage | Finding | Location |
|----|-------|---------|----------|
| SEC-014 | 2.2 Security | Unauthenticated modification of product pricing and currency metadata. A top-level POST handler in `dashboard-page.php` executes on any POST request without authentication, nonce, or capability check, and modifies nine pricing and currency metadata keys. | `dashboard-page.php:5–215` |

### 3.2 High (11)

| ID | Stage | Finding | Location |
|----|-------|---------|----------|
| SEC-001 | 2.2 Security | Missing nonce and capability check on `torob_test_scraper_ajax` | `admin/ajax-handler.php:531–545` |
| SEC-002 | 2.2 Security | Stored XSS via "Load More" JS — HTML attribute/DOM injection | `admin/dashboard-logs-tab.php:100–128` |
| SEC-003 | 2.2 Security | 6 AJAX handlers missing `current_user_can()` | `admin/ajax-handler.php:548,595,675,768,783,798` |
| BL-01 | 2.3 Business Logic | Apply paths do not fall back to global `torob_scraper_competitive_discount` option; display paths do | `functions-cron.php`, `ajax-handler.php` vs. display paths |
| BL-02 | 2.3 Business Logic | Meta-box display uses inverted guard logic vs. apply paths | `meta-box.php` lines 68–71, 95–99 |
| BL-03 | 2.3 Business Logic | Dashboard table guard for variable products compares `cheapest` against parent's `get_regular_price()` | `dashboard-products-table.php:351` |
| H-01 | 2.4 Hooks/Cron | Legacy cron `torob_scraper_cron_event` scheduled but has no registered callback | `torob-scraper.php:48`, `updater.php:10` |
| H-02 | 2.4 Hooks/Cron | 5 AJAX actions called from JavaScript have no server-side handler | `admin-scripts.js`, `dashboard-products-table.php` |
| H-03 | 2.4 Hooks/Cron | `sleep(10)` in `check_apply` cron path blocks PHP process | `torob-scraper.php:122` |
| P-12 | 2.6 Perf/Quality | Unbounded HTTP calls in `check_prices_for_ids()` (15s timeout per product) | `functions-cron.php:215–233` |
| P-13 | 2.6 Perf/Quality | Unbounded HTTP calls in `run_auto_update()` (loads all products) | `updater.php:10–28` |

> **Note:** P-13 is currently unreachable (see H-01), but is rated High because if the legacy cron were activated, it would be catastrophic for large stores.

---

## 4. Cross-Stage Finding Map & Deduplication Methodology

### 4.1 Deduplication Methodology

Each finding ID (SEC-xxx, BL-xx, H-xx, INT-xx, COMPAT-xx, P-xx) represents a **unique finding** with its own description, evidence, and recommendation within its respective stage report.

**Related findings vs. actual duplicates:**

- **Related findings** observe the same underlying code from different audit perspectives (security, business logic, performance, integration). They are distinct because they have: (a) different evidence (different code paths or different aspects of the same code), (b) different impact (e.g., a security vulnerability vs. a performance degradation in the same function), and (c) different remediation requirements (e.g., adding a capability check vs. adding batch limits). Example: SEC-014 (unauthenticated POST handler — security) and INT-09 (direct write to Navasan meta keys — integration) both concern `dashboard-page.php` but require different fixes.
- **Actual duplicates** are two observations with identical evidence, identical impact, and identical remediation. Two such duplicates were identified during the ID collision resolution process (P-02 section 3.3 vs. COMPAT-10; P-22 Executive Summary vs. COMPAT-07). Both were reclassified as cross-references and are **not** separately counted in the 83-finding total. The final set of 83 counted findings contains no unresolved duplicate entries under this methodology. Where two counted findings share the same code location, they differ in at least one of: scope (which code path or which aspect), impact (security vs. performance vs. correctness), or remediation (what must be changed to resolve the finding).

**ID collision resolutions (Stage 2.6):**

Two finding IDs in the Performance & Code Quality report had internal collisions where the same ID was used for different observations in different sections. These were resolved as follows:

| ID | Collision | Resolution | Rationale |
|----|-----------|------------|-----------|
| P-02 | Section 3.3 used P-02 for "min-prices.php loading inconsistency"; Executive Summary and Consolidated Table use P-02 for "currency rate reading block duplicated in 8 locations" | P-02 = currency rate duplication. Section 3.3 observation reclassified as cross-reference to COMPAT-10. | The section 3.3 observation has identical evidence, impact, and remediation as COMPAT-10 (Stage 2.5). It is an actual duplicate, not a related finding. |
| P-22 | Executive Summary used P-22 for "global admin footer modification"; Consolidated Table and Section 10.3 use P-22 for "log files in admin/ directory" | P-22 = log files in admin/ directory (code-quality perspective). Executive Summary corrected. | The admin footer observation is identical to COMPAT-07 (Stage 2.5) — actual duplicate. The log file observation is a related finding to SEC-006 (Stage 2.2) — different impact (code-quality vs. security) and different remediation. |

**No findings were deduplicated from the consolidated count.** The total unique findings is the sum of all findings across all stages: 14 + 15 + 11 + 21 + 22 = **83**.

**Treatment of identified overlaps:**

| Overlap | Type | Treatment |
|---------|------|-----------|
| P-02 (section 3.3) vs. COMPAT-10 | Actual duplicate | Section 3.3 observation reclassified as cross-reference. Not counted as a separate finding. |
| P-22 (Executive Summary) vs. COMPAT-07 | Actual duplicate | Executive Summary corrected to match Consolidated Table. Admin footer is COMPAT-07 only. |
| P-22 (Consolidated Table) vs. SEC-006 | Related finding (not duplicate) | Both counted. P-22 = code-quality perspective (writability, version control). SEC-006 = security perspective (information disclosure). |

### 4.2 Cross-Stage Reference Map

The following table maps findings that span multiple audit stages. These are findings where the same underlying issue is observed from different angles.

| Theme | Security | Business Logic | Hooks/Cron | Integrations | Perf/Quality |
|-------|----------|---------------|------------|--------------|--------------|
| Unauthenticated POST handler | SEC-014 | — | — | INT-09 | — |
| Missing capability checks | SEC-001, SEC-003 | — | — | — | — |
| Pricing formula duplication | — | BL-01 through BL-15 | — | — | P-02, P-03 |
| Currency rate sourcing | — | BL-05 | — | INT-04 | P-02 |
| Legacy cron dead code | — | BL-11 | H-01 | — | P-13 |
| `sleep(10)` in cron | — | BL-10 | H-03 | — | P-12 |
| `admin_notices` per-request query | SEC-013 | — | H-04 | INT-07 | — |
| `cron_schedules` per-request read | — | — | H-08 | — | — |
| `init` hook per-request registration | — | — | H-05 | — | — |
| Navasan plugin detection | — | — | — | INT-01, INT-03 | — |
| Navasan Lite handling | — | — | — | INT-02 | — |
| Log file location | SEC-006 | — | — | — | P-22 |
| Input sanitization gaps | SEC-009 | — | — | — | P-17, P-18 |
| `min-prices.php` loading | — | — | — | COMPAT-10 | — |
| Duplicate function definitions | — | — | — | — | P-01 |
| Malformed HTML | — | — | — | — | P-04 |
| Debug mode inconsistency | — | — | — | — | P-05 |
| `ajaxurl` global usage | — | — | — | — | P-19, P-20 |
| No `LOCK_EX` on file writes | — | — | — | — | P-10 |
| Unregistered options | — | — | — | — | P-14 |
| No version declarations | — | — | — | COMPAT-01, COMPAT-03 | — |
| No HPOS declaration | — | — | — | COMPAT-02 | — |
| All WC API usage stable | — | — | — | COMPAT-04 | — |
| All WP API usage standard | — | — | — | COMPAT-05 | — |
| `get_available_variations()` performance | — | — | — | COMPAT-06 | P-06, P-07 |
| Global admin footer modification | — | — | — | COMPAT-07 | — |
| jQuery dependency | — | — | — | COMPAT-08 | — |
| No `woocommerce_product_set_price` hook | — | — | — | COMPAT-09 | — |
| Toman-only works without Navasan | — | — | — | INT-10 | — |
| Currency price bypasses WC API | — | BL-07 | — | INT-06 | — |
| Reciprocal metadata dependency | — | — | — | INT-11 | — |
| Navasan Lite compatibility confirmed | — | — | — | INT-02 | — |
| No `wp_http_validate_url()` | SEC-012 | — | — | — | — |
| SSRF surface | SEC-008 | — | — | — | — |
| CSRF exposure | SEC-004, SEC-005 | — | — | — | — |
| Output escaping gaps | SEC-007, SEC-011 | — | — | — | — |
| No SQL injection | SEC-010 | — | — | — | — |
| PHP 7.0+ minimum | — | — | — | COMPAT-03 | — |
| No `Requires at least` | — | — | — | COMPAT-01 | — |
| No `WC requires at least` | — | — | — | COMPAT-01 | — |
| No `WC tested up to` | — | — | — | COMPAT-01 | — |
| No `Requires PHP` | — | — | — | COMPAT-03 | — |

---

## 5. Prioritized Remediation Roadmap

Findings are grouped into 4 priority tiers based on severity, exploitability, and impact.

### Tier 1 — Immediate (Security Critical)

| # | Finding | Action | Effort |
|---|---------|--------|--------|
| 1 | SEC-014 | Add `is_admin()` + `check_admin_referer('torob-scraper-dashboard', 'nonce')` + `current_user_can('manage_options')` to the POST handler in `dashboard-page.php`. | Small |
| 2 | SEC-001 | Add `check_ajax_referer('torob-scraper-nonce', 'nonce')` + `current_user_can('manage_options')` to the `torob_test_scraper_ajax` handler. | Small |
| 3 | SEC-002 | Replace innerHTML template in "Load More" JS with DOM API (`document.createElement()`, `.textContent`) or render all logs server-side with `esc_html()`/`esc_url()`. | Small |

### Tier 2 — High Priority (Security High + Functional)

| # | Finding | Action | Effort |
|---|---------|--------|--------|
| 4 | SEC-003 | Add `current_user_can('manage_options')` to the 6 AJAX handlers (lines 548, 595, 675, 768, 783, 798). | Small |
| 5 | SEC-004 | Add `check_ajax_referer('torob_cron_nonce', 'nonce')` to the `torob_scraper_delete_cron_job` handler. | Small |
| 6 | H-01 | Either hook `torob_scraper_run_auto_update()` to `torob_scraper_cron_event` or remove the legacy cron scheduling. | Small |
| 7 | H-02 | Either implement the 5 missing AJAX handlers or remove the dead JavaScript code. | Medium |
| 8 | H-03 | Replace `sleep(10)` with a non-blocking approach (e.g., chunked processing with `wp_schedule_single_event`). | Medium |
| 9 | P-12 | Add batch limit and pagination to `torob_scraper_check_prices_for_ids()`. Process 10 products per cron run. | Medium |
| 10 | P-13 | Add batch limit and pagination to `torob_scraper_run_auto_update()`. Or remove the function if the legacy cron is removed (see #6). | Medium |

### Tier 3 — Medium Priority (Performance + Code Quality)

| # | Finding | Action | Effort |
|---|---------|--------|--------|
| 11 | P-08 | Refactor `dashboard-products-table.php` table rendering to use batch meta queries. Use `WP_Query` with `meta_query` or `get_posts()` with `meta_key`/`meta_value`. | Large |
| 12 | P-06 | Pre-load products before sorting, or use a custom SQL `ORDER BY` clause. | Medium |
| 13 | P-01 | Remove the duplicate `torob_scraper_get_variable_product_price()` from `dashboard-products-table.php`. | Small |
| 14 | P-04 | Fix malformed HTML in `dashboard-products-table.php`: remove duplicate forms, selects, ULs, and handlers. | Medium |
| 15 | P-05 | Standardize `torob_scraper_debug_mode` check to a single pattern (e.g., `=== 'yes'`). | Small |
| 16 | P-02 | Extract currency rate reading into a shared helper function. | Medium |
| 17 | P-03 | Extract currency apply block into a shared helper function. | Medium |
| 18 | P-09 | Use `Promise.all()` with concurrency limit in `dashboard.js` bulk operations. | Small |
| 19 | P-10 | Add `LOCK_EX` to all `file_put_contents()` calls in `scraper.php`. | Small |
| 20 | P-19, P-20 | Replace global `ajaxurl` with localized `ajax_url` variable. | Small |
| 21 | H-04 | Scope `admin_notices` to plugin pages only. | Small |
| 22 | H-05 | Register cron job callbacks only on cron requests, not every request. | Medium |
| 23 | H-08 | Cache cron jobs in a transient to avoid reading on every request. | Small |

### Tier 4 — Low Priority (Code Quality + Informational)

| # | Finding | Action | Effort |
|---|---------|--------|--------|
| 24 | P-11 | Use temporary file + `rename()` for atomic log trimming. | Small |
| 25 | P-14 | Register `torob_scraper_minimum_toman_percent` and `torob_scraper_minimum_currency_percent` via `register_setting()`. | Small |
| 26 | P-17, P-18 | Add `wp_unslash()` before sanitizing `$_POST` values. | Small |
| 27 | P-21 | Load product categories lazily (only when filter is used). | Small |
| 28 | P-15, P-16 | Remove redundant ABSPATH checks. | Trivial |
| 29 | COMPAT-01 | Add `Requires at least`, `WC requires at least`, `WC tested up to`, `Requires PHP` to plugin header. | Trivial |
| 30 | COMPAT-02 | Add HPOS compatibility declaration. | Trivial |
| 31 | INT-01 | Add plugin detection for Navasan/Navasan Lite. | Medium |
| 32 | INT-02 | Add distinct Navasan Lite handling if needed. | Medium |

---

## 6. Architectural Observations

### 6.1 Procedural, Single-Plugin Architecture

The plugin is a **procedural, single-plugin** WooCommerce extension with no OOP structure, no autoloader, and no service layer. All logic is wired through WordPress hooks (actions/filters) registered at file-load time. This is not a bug, but it limits testability and extensibility.

### 6.2 No Extensibility Points

The plugin makes **zero `do_action` or `apply_filters` calls** — it is fully closed with no extensibility points for other plugins. This means:
- Other plugins cannot hook into the plugin's pricing logic
- Other plugins cannot modify the plugin's behavior without code changes
- The plugin cannot be extended without modifying its source code

### 6.3 Price Formula Duplication

The core pricing formula `suggested = max($min, $cheapest - $discount)` is replicated across **14 formula expressions** spanning 6 files. While the arithmetic is consistent, the guard conditions, fallback behavior, discount sourcing, and currency handling differ materially between apply paths and display paths.

### 6.4 Navasan Integration via Direct Meta Access

The plugin integrates with Navasan through **direct post-meta reads and writes** using the `_mnswmc_*` meta key namespace. There is no plugin detection mechanism, no event/action communication, and no API abstraction. This creates a tight coupling between the two plugins.

### 6.5 Log Files in Source Directory

Log files are stored in the plugin's `admin/` and `includes/` directories, which are shipped with the source code. This is a security concern (files may be accessible via HTTP) and a code-quality concern (log files are not excluded from version control).

### 6.6 No Version Declarations

The plugin header lacks `Requires at least`, `WC requires at least`, `WC tested up to`, and `Requires PHP`. This means WooCommerce's compatibility checker will flag the plugin as untested.

---

## 7. Recommendations

### 7.1 Immediate Actions (Before Production Use)

1. **Fix the unauthenticated POST handler** (SEC-014). This is a security vulnerability that could allow any visitor to modify product prices.
2. **Add capability checks to all AJAX handlers** (SEC-001, SEC-003).
3. **Resolve the legacy cron issue** (H-01). Either hook the callback or remove the scheduling.

### 7.2 Short-Term Actions (Next Sprint)

4. **Fix output escaping gaps** (SEC-007, SEC-011).
5. **Implement or remove the 5 missing AJAX handlers** (H-02).
6. **Replace `sleep(10)` with non-blocking approach** (H-03).
7. **Add batch limits to HTTP call loops** (P-12, P-13).

### 7.3 Medium-Term Actions (Next Quarter)

8. **Refactor `dashboard-products-table.php`** to use batch meta queries (P-08, P-06).
9. **Extract shared helper functions** for currency rate reading and apply logic (P-02, P-03).
10. **Fix malformed HTML** in `dashboard-products-table.php` (P-04).
11. **Standardize debug mode check** (P-05).
12. **Add `LOCK_EX` to file writes** (P-10).

### 7.4 Long-Term Actions (Backlog)

13. **Consider OOP refactoring** to improve testability and maintainability.
14. **Add extensibility points** (`do_action`/`apply_filters`) for other plugins.
15. **Add plugin detection** for Navasan/Navasan Lite (INT-01).
16. **Add version declarations** to plugin header (COMPAT-01).
17. **Add HPOS compatibility declaration** (COMPAT-02).

---

## 8. Appendix — Stage Report Index

| Stage | Report File | Findings | Date |
|-------|-------------|----------|------|
| 2.1 Source Inventory | `reports/audits/2026-12-27-source-inventory.md` | — (reference) | 2026-12-27 |
| 2.2 Security | `reports/audits/2026-12-27-security-audit.md` | 14 (SEC-001 to SEC-014) | 2026-12-27 |
| 2.3 Business Logic | `reports/audits/2026-12-27-business-logic-audit.md` | 15 (BL-01 to BL-15) | 2026-12-27 |
| 2.4 Hooks/API/Cron | `reports/audits/2026-12-27-hooks-api-cron-audit.md` | 11 (H-01 to H-11) | 2026-12-27 |
| 2.5 Integrations/Compat | `reports/audits/2026-12-27-integrations-compatibility-audit.md` | 21 (INT-01 to INT-11, COMPAT-01 to COMPAT-10) | 2026-12-27/28 |
| 2.6 Performance/Quality | `reports/audits/2026-12-27-performance-quality-audit.md` | 22 (P-01 to P-22) | 2026-12-27 |
| **Final Report** | `reports/audits/2026-12-27-technical-audit-final-report.md` | **83 total** | 2026-12-27 |