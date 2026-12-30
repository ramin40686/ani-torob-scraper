# Phase 4 — Tier 1 Security Remediation

**Date:** 2026-12-30
**Branch:** `chore/technical-audit-roadmap`
**Baseline:** `ae9aba8b0ce5e449e3c028f2453f1dccbc236720`
**Status:** COMPLETE

## Summary

Three Tier 1 security findings from Section 7.1 of `reports/design/architecture-and-remediation-plan.md` have been implemented:

| Finding | Severity | File(s) Changed | Status |
|---------|----------|-----------------|--------|
| SEC-014 | Critical | `dashboard-page.php`, `dashboard-products-table.php` | Implemented |
| SEC-001 | High | `ajax-handler.php` | Implemented |
| SEC-002 | High | `dashboard-logs-tab.php` | Implemented |

## Files Changed

| File | Change |
|------|--------|
| `plugin/Ani-torob-scraper/admin/dashboard-page.php` | Added `is_admin()`, `check_admin_referer()`, `current_user_can()` to POST handler |
| `plugin/Ani-torob-scraper/admin/dashboard-products-table.php` | Added `wp_nonce_field()` to products form |
| `plugin/Ani-torob-scraper/admin/ajax-handler.php` | Added nonce, capability, and URL validation to `torob_test_scraper_ajax` |
| `plugin/Ani-torob-scraper/admin/dashboard-logs-tab.php` | Replaced innerHTML with DOM API; added safe JSON encoding flags |

## SEC-014 — Critical: Unauthenticated POST Handler

**Vulnerability:** The top-level POST handler in `dashboard-page.php` executed on every request without any access control, allowing unauthenticated modification of 9 pricing/currency meta keys.

**Fix implemented:**

1. **`dashboard-page.php`** — Wrapped the POST handler with three security checks:
   - `is_admin()` — ensures the request is in an admin context
   - `check_admin_referer('torob-scraper-dashboard', 'nonce')` — verifies a valid nonce (dies on failure)
   - `current_user_can('manage_options')` — requires administrator capability (dies on failure)

2. **`dashboard-products-table.php`** — Added `wp_nonce_field('torob-scraper-dashboard', 'nonce')` to the products form (line 252), so authorized admins submitting the form include a valid nonce.

**Nonce consistency:**
- Generation: `wp_nonce_field('torob-scraper-dashboard', 'nonce')` in the form
- Verification: `check_admin_referer('torob-scraper-dashboard', 'nonce')` in the handler
- ✅ Consistent

**Preserved behavior:** All existing field processing logic (lines 8–215) is unchanged. The success message is still displayed after successful save.

## SEC-001 — High: Missing Nonce and Capability on AJAX Handler

**Vulnerability:** The `torob_test_scraper_ajax` handler had no nonce verification, no capability check, and no URL validation. Any authenticated user (subscriber or above) could trigger outbound HTTP requests and inject data into the log file.

**Fix implemented in `ajax-handler.php`:**

1. `check_ajax_referer('torob-scraper-nonce', 'security')` — verifies the AJAX nonce
2. `current_user_can('manage_options')` — requires administrator capability
3. `esc_url_raw(wp_unslash($_POST['test_url']))` — sanitizes the submitted URL
4. `wp_http_validate_url($test_url)` — validates the URL scheme and format
5. Returns `wp_send_json_error()` for each rejection path

**Nonce consistency:**
- The `torobScraper` JS object exposes `list_nonce` = `wp_create_nonce('torob-scraper-nonce')`
- The handler verifies with `check_ajax_referer('torob-scraper-nonce', 'security')`
- Field name `security` is consistent with all other handlers using the `torob-scraper-nonce` action
- ✅ Consistent with existing codebase pattern

## SEC-002 — High: Stored XSS via "Load More" JavaScript

**Vulnerability:** The "Load More" button in the logs tab used template literals to interpolate untrusted log-derived values directly into HTML strings, enabling stored XSS if the log file contained crafted content.

**Fix implemented in `dashboard-logs-tab.php`:**

1. **Replaced innerHTML template with DOM API:**
   - `document.createElement('tr')`, `document.createElement('td')`, `document.createElement('a')`
   - All text content set via `.textContent` (never interpolated into HTML)
   - Anchor `href` set via property assignment (`a.href = parts[2]`)
   - `$tbody.append(tr)` appends the DOM element (not an HTML string)

2. **Safe JSON encoding for initial log data:**
   - Changed `json_encode(array_values($recent_logs))` to `json_encode(array_values($recent_logs), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)`
   - This prevents `</script>` breakout and other injection vectors in the embedded JSON

**Preserved behavior:**
- Same 50-record pagination
- Same column layout (6 columns: time, action, link, service, status, price)
- Same "مشاهده" link text with `target="_blank"`
- Same `Number(parts[5]).toLocaleString()` price formatting
- Button removal when all logs are loaded

## Validation Results

| Check | Result |
|-------|--------|
| PHP syntax — `dashboard-page.php` | ✅ No syntax errors |
| PHP syntax — `ajax-handler.php` | ✅ No syntax errors |
| PHP syntax — `dashboard-logs-tab.php` | ✅ No syntax errors |
| PHP syntax — `dashboard-products-table.php` | ✅ No syntax errors |
| Nonce generation/verification consistency (SEC-014) | ✅ `torob-scraper-dashboard` / `nonce` |
| Nonce generation/verification consistency (SEC-001) | ✅ `torob-scraper-nonce` / `security` |
| Capability check enforced server-side (SEC-014) | ✅ `manage_options` |
| Capability check enforced server-side (SEC-001) | ✅ `manage_options` |
| Vulnerable innerHTML path removed (SEC-002) | ✅ No template literal HTML interpolation remains |
| Safe JSON encoding flags applied (SEC-002) | ✅ `JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_QUOT \| JSON_HEX_AMP` |
| No unintended changes in diff | ✅ 4 files, 52 insertions, 12 deletions |

## Confirmations

- **No log file contents were accessed.** All work was performed exclusively from source code. No log files were opened, read, inspected, scanned, or summarized.
- **No Production/runtime operations occurred.** No WordPress admin access, database queries, Novamira CLI, Cron, REST endpoints, or external services were used.
- **No unrelated refactoring performed.** Changes are limited to the three security fixes.
- **No Navasan or Navasan Lite modifications.**
- **No new dependencies added.**
- **No Tier 2/3/4 work performed.**

## Correction Note (2026-12-30)

**SEC-002 follow-up:** The initial fix assigned log-derived URLs directly to `a.href` via DOM property assignment. While this prevents HTML injection, it does not independently block unsafe URL schemes (e.g., `javascript:`). Corrected by adding client-side URL validation using the browser's native `URL` API: only `http:` and `https:` protocols produce clickable anchors; all other values render as plain text. Additionally, `rel="noopener noreferrer"` was added to all `target="_blank"` links.

## Unresolved Technical Limitations

None. All three fixes are complete and validated via static analysis.