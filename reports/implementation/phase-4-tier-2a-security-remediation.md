# Phase 4 — Tier 2A Security Remediation

**Date:** 2026-12-30
**Branch:** `chore/technical-audit-roadmap`
**Baseline:** `80d4bc0ac8e270799b9d9d2479d3960957d8cd70`
**Status:** COMPLETE

## Summary

| Finding | Severity | File(s) Changed | Status |
|---------|----------|-----------------|--------|
| SEC-003 | High | `ajax-handler.php` | Implemented |
| SEC-004 | Medium | `ajax-handler.php`, `dashboard.js` | Implemented |
| SEC-005 | Medium | — | Already covered by SEC-014 (commit `80d4bc0`) |

## SEC-003 — Missing Capability Checks on 6 AJAX Handlers

Added `if (!current_user_can('manage_options')) { wp_send_json_error('دسترسی غیرمجاز'); }` to:

| # | Handler | Line (post-edit) |
|---|---------|-----------------|
| 1 | `torob_scraper_add_cron_job` | 565 |
| 2 | `torob_scraper_toggle_cron_status` | 614 |
| 3 | `torob_scraper_get_cron_jobs` | 698 |
| 4 | `torob_apply_min_price_toman_bulk` | 797 |
| 5 | `torob_apply_min_price_currency_bulk` | 816 |
| 6 | `torob_update_min_price_toman_currency` | 835 |

Each check is placed immediately after the existing `check_ajax_referer()` call and before any sensitive operation.

## SEC-004 — CSRF: Delete Cron Job Without Nonce

**Handler** (`ajax-handler.php` line 749): Added `check_ajax_referer('torob_cron_nonce')` before the existing capability check.

**JavaScript** (`dashboard.js` line 281): Added `_ajax_nonce: torobScraper.cron_nonce` to the POST data.

**Nonce consistency:**
- Action: `torob_cron_nonce`
- Field: `_ajax_nonce` (WordPress default for `check_ajax_referer` with single argument)
- Generation: `wp_create_nonce('torob_cron_nonce')` → `torobScraper.cron_nonce`
- All 4 cron handlers now use the same pattern ✅

## Files Changed

| File | Change |
|------|--------|
| `plugin/Ani-torob-scraper/admin/ajax-handler.php` | +26 lines (6 capability checks + 1 nonce check) |
| `plugin/Ani-torob-scraper/assets/js/dashboard.js` | +1 line (nonce in delete request) |

## Validation Results

| Check | Result |
|-------|--------|
| PHP syntax — `ajax-handler.php` | ✅ No syntax errors |
| JavaScript syntax — `dashboard.js` | ✅ No syntax errors |
| All 6 SEC-003 handlers have `current_user_can('manage_options')` | ✅ Confirmed via grep |
| SEC-004 nonce action/field/generation/request match | ✅ `torob_cron_nonce` / `_ajax_nonce` |
| Authorization checks occur before sensitive operations | ✅ All checks precede data access/modification |
| No unrelated changes in diff | ✅ 2 files, 27 insertions, 0 deletions |

## Limitations

None. All changes verified via static analysis.