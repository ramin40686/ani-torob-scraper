# Stage 2.2 — Security Audit

**Date:** 2026-12-27
**Branch:** `chore/technical-audit-roadmap`
**HEAD:** `f6e59f4a`
**Scope:** Static security audit of all 17 PHP source files in the Ani Torob Scraper plugin.
**Method:** Source-code reading only. No log file contents inspected. No live-site testing.

---

## 1. Executive Summary

The plugin has **13 security findings** ranging from Critical to Informational. The most severe is an unauthenticated AJAX endpoint (`torob_test_scraper_ajax`) that allows any logged-in user to trigger outbound HTTP requests through the configured proxy and inject arbitrary strings into the log file, creating a stored XSS vector against administrators.

| Severity | Count |
|----------|-------|
| Critical | 1 |
| High | 2 |
| Medium | 5 |
| Low | 3 |
| Informational | 2 |

**Key themes:**

- **Missing authorization:** 7 of 15 AJAX handlers lack `current_user_can()` checks; 1 lacks both nonce and capability.
- **Output escaping gaps:** Log data is injected into a JavaScript context and rendered as raw HTML in the "load more" path. Crawler service fields are rendered without `esc_attr()`.
- **CSRF exposure:** The main products form and one AJAX handler lack nonce verification.
- **Filesystem risk:** Log files are written to the plugin's `admin/` directory, which is web-accessible by default.
- **SSRF surface:** User-supplied URLs are passed to the proxy without `wp_http_validate_url()`. Mitigated by the proxy architecture but not eliminated.

No SQL injection was found. All raw `$wpdb` queries use static SQL with only `{$wpdb->table}` interpolation.

---

## 2. Scope and Methodology

### 2.1 In Scope

| Area | Files Examined |
|------|---------------|
| AJAX handlers | `admin/ajax-handler.php` (812 lines) |
| REST API | `includes/rest-api.php` (31 lines) |
| HTTP/SSRF | `includes/scraper.php` (210 lines) |
| SQL/Database | `includes/min-prices.php`, `admin/ajax-handler.php`, `admin/dashboard-general-tab.php` |
| Output/XSS | `admin/dashboard-logs-tab.php`, `admin/dashboard-crawler-tab.php`, `admin/dashboard-products-table.php`, `admin/variation-row-renderer.php` |
| Form/CSRF | `admin/dashboard-page.php`, `admin/dashboard-products-table.php` |
| Filesystem | `includes/scraper.php`, `admin/dashboard-logs-tab.php` |
| Input validation | All files handling `$_POST`, `$_GET`, or REST params |
| Bootstrap/permissions | `torob-scraper.php`, `includes/lists-post-type.php` |

### 2.2 Out of Scope

- Log file contents (project rule: absolute restriction)
- Live-site testing or exploitation
- JavaScript files (reviewed only for AJAX action names and nonce usage)
- Third-party proxy service security
- Navasan plugin internal security

### 2.3 Evidence Standard


---

## 3. AJAX Handler Security Matrix

All 15 registered `wp_ajax_` handlers in `admin/ajax-handler.php`:

| # | AJAX Action | Line | Nonce | Nonce Action | Capability | Verdict |
|---|-------------|------|-------|--------------|------------|---------|
| 1 | `torob_scraper_bulk_action` | 43 | ✅ | `apply_prices` | ✅ `edit_products` | PASS |
| 2 | `torob_scraper_add_to_scrap_list` | 318 | ✅ | `torob-scraper-nonce` | ✅ `edit_products` | PASS |
| 3 | `torob_scraper_get_scrap_list_products` | 384 | ✅ | `torob-scraper-nonce` | ✅ `edit_products` | PASS |
| 4 | `torob_scraper_remove_products_from_list` | 433 | ✅ | `torob-scraper-nonce` | ✅ `edit_products` | PASS |
| 5 | `torob_scraper_rename_scrap_list` | 459 | ✅ | `torob-scraper-nonce` | ✅ `edit_products` | PASS |
| 6 | `torob_scraper_delete_scrap_list` | 489 | ✅ | `torob-scraper-nonce` | ✅ `manage_options` | PASS |
| 7 | `torob_scraper_get_scrap_lists` | 504 | ✅ | `torob-scraper-nonce` | ✅ `edit_products` | PASS |
| 8 | `torob_test_scraper_ajax` | 531 | ❌ | — | ❌ | **FAIL** |
| 9 | `torob_scraper_add_cron_job` | 548 | ✅ | `torob_cron_nonce` | ❌ | **PARTIAL** |
| 10 | `torob_scraper_toggle_cron_status` | 595 | ✅ | `torob_cron_nonce` | ❌ | **PARTIAL** |
| 11 | `torob_scraper_get_cron_jobs` | 675 | ✅ | `torob_cron_nonce` | ❌ | **PARTIAL** |
| 12 | `torob_scraper_delete_cron_job` | 724 | ❌ | — | ✅ `manage_options` | **PARTIAL** |
| 13 | `torob_apply_min_price_toman_bulk` | 768 | ✅ | `apply_prices` | ❌ | **PARTIAL** |
| 14 | `torob_apply_min_price_currency_bulk` | 783 | ✅ | `apply_prices` | ❌ | **PARTIAL** |
| 15 | `torob_update_min_price_toman_currency` | 798 | ✅ | `apply_prices` | ❌ | **PARTIAL** |

**Summary:** 7 PASS · 1 FAIL (no nonce, no capability) · 7 PARTIAL (missing one control)

### 3.1 Nonce Availability Context

All nonces are created via `wp_localize_script()` in `torob-scraper.php` (lines 30–35) and are only enqueued on the `woocommerce_page_torob-scraper-dashboard` hook. This page is registered with `manage_options` capability (line 69). Therefore:

- A user without `manage_options` cannot load the dashboard page and cannot obtain a valid nonce through normal means.
- The missing capability checks on handlers #9–#11 and #13–#15 are a **defense-in-depth** gap, not a directly exploitable privilege escalation under normal conditions.
- However, if a nonce is leaked (e.g., via the XSS findings in §7), the missing capability check becomes exploitable.

### 3.2 Dedicated Assessment: `torob_test_scraper_ajax` (Handler #8)

**Source:** `admin/ajax-handler.php` lines 531–545

```php
add_action('wp_ajax_torob_test_scraper_ajax', function () {
    $test_url = $_POST['test_url'] ?? '';
    $price = torob_scraper_get_price($test_url, 'test');
    if ($price > 0) {
        wp_send_json_success(['price' => $price]);
    } else {
        wp_send_json_error('قیمت یافت نشد');
    }
});
```

**Missing controls:**

| Control | Status |
|---------|--------|
| `check_ajax_referer()` / `wp_verify_nonce()` | ❌ Absent |
| `current_user_can()` | ❌ Absent |
| Input validation on `$test_url` | ❌ Absent (no `esc_url_raw()`, no `wp_http_validate_url()`, no scheme check) |
| Rate limiting | ❌ Absent |

**Attack surface:**

1. **Unrestricted outbound HTTP:** Any authenticated user (role: subscriber or above) can send an arbitrary string as `test_url`. This string is passed to `torob_scraper_get_price()` which constructs a `wp_remote_get()` request to the configured proxy service with the attacker-controlled URL as a query parameter.
2. **Log injection → Stored XSS:** The raw `$test_url` value is written to `admin/torob-scraper-log.txt` (via `scraper.php` line 104). The log is rendered in `dashboard-logs-tab.php` where the "load more" JavaScript path injects log lines into the DOM as raw HTML (§7.2).
3. **Proxy abuse / DoS:** Repeated calls consume proxy service resources (request quota, rate limits).


---

## 4. REST API Security

**Source:** `includes/rest-api.php` (31 lines)

| Attribute | Value |
|-----------|-------|
| Namespace | `torob/v1` |
| Route | `/check` |
| Method | `POST` |
| Permission | `current_user_can('edit_products')` |
| Parameters | `product_id` (int), `torob_url` (string) |

### 4.1 Permission Callback

```php
'permission_callback' => function () {
    return current_user_can('edit_products');
},
```

**Verdict:** ✅ Adequate. Requires WooCommerce product-edit capability.

### 4.2 Input Validation

| Parameter | Sanitization | Assessment |
|-----------|-------------|------------|
| `product_id` | `intval()` | ✅ Safe — coerced to integer |
| `torob_url` | `esc_url_raw()` | ⚠️ Partial — validates URL format but does NOT restrict scheme, host, or prevent SSRF |

### 4.3 SSRF Assessment

The `torob_url` parameter is passed directly to `torob_scraper_get_price()`:

```php
$torob_url = esc_url_raw($request->get_param('torob_url'));
$price = torob_scraper_get_price($torob_url);
```

`esc_url_raw()` strips invalid URL characters and ensures a valid URL format, but it does **not**:
- Restrict to `https://` scheme
- Restrict to specific hosts (e.g., `torob.com`)
- Block internal/private IP ranges (`127.0.0.1`, `10.x.x.x`, `192.168.x.x`, `169.254.x.x`)
- Block `file://`, `gopher://`, or other non-HTTP schemes (though `wp_remote_get()` only supports `http`/`https`)

**Mitigating factor:** The URL is not fetched directly. It is passed as a query parameter to the configured proxy service. The proxy performs the actual fetch. This means:
- Direct SSRF against the WordPress server's network is **not possible**.
- The proxy service could potentially be abused to scan networks it has access to, but this is a third-party service risk.
- An attacker with `edit_products` capability could use the endpoint to make the proxy fetch arbitrary URLs, consuming proxy resources.

**Residual risk:** LOW (mitigated by proxy architecture). The `edit_products` capability requirement further limits the attack surface to shop managers and administrators.

---

## 5. SQL / Database Security

### 5.1 Raw `$wpdb` Query Inventory

| # | File | Line | Query | User Input? | `prepare()`? | Risk |
|---|------|------|-------|-------------|-------------|------|
| 1 | `ajax-handler.php` | 8 | `SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mnswmc_currency_rates'` | No | No | None |
| 2 | `min-prices.php` | 12 | `SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mnswmc_currency_rates'` | No | No | None |
| 3 | `min-prices.php` | 44 | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'` | No | No | None |
| 4 | `min-prices.php` | 100 | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'` | No | No | None |
| 5 | `min-prices.php` | 149 | `SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'` | No | No | None |
| 6 | `dashboard-general-tab.php` | 10 | `SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mnswmc_currency_rates'` | No | No | None |

### 5.2 Assessment

- All queries use **static SQL** with only `{$wpdb->table}` interpolation (WordPress table prefix — safe).
- **No user-controlled values** are interpolated into any query.
- Product IDs are obtained from `SELECT ID` results and passed to `update_post_meta()` / `wc_get_product()` — not re-interpolated into SQL.
- The `percentage` parameter in bulk min-price functions is used in PHP arithmetic, not in SQL.

**Verdict:** ✅ No SQL injection risk. The absence of `prepare()` is a style issue, not a vulnerability, because no dynamic values are used.

### 5.3 WordPress API Usage


---

## 6. Input Validation and Sanitization

### 6.1 `$_POST` Handling Without `wp_unslash()`

WordPress applies magic quotes to `$_POST` data. Best practice is to call `wp_unslash()` before sanitization. The following files access `$_POST` without `wp_unslash()`:

| File | Lines | Fields Accessed | Risk |
|------|-------|----------------|------|
| `admin/dashboard-page.php` | 5–120 | `torob_link`, `torob_min`, `torob_min_currency`, `torob_discount`, `torob_price_type`, `torob_variation_min`, `torob_variation_min_currency` | Low — values passed to `intval()`, `floatval()`, `esc_url_raw()` |
| `admin/ajax-handler.php` | 43–812 | Various (per handler) | Low — most values use `intval()`, `array_map('intval', ...)` |
| `includes/meta-box.php` | 125–157 | `torob_scraper_link`, `torob_scraper_min_price`, `torob_scraper_discount` | Low — `esc_url_raw()`, `floatval()` |
| `admin/dashboard-crawler-tab.php` | 14–30 | `services` array | Low — `sanitize_text_field()`, `esc_url_raw()` |
| `includes/lists-post-type.php` | 56–58 | `torob_scraper_product_ids` | Low — `array_map('intval', ...)` |

**Assessment:** The missing `wp_unslash()` is a **best-practice violation** but not a directly exploitable vulnerability in the current code because all downstream sanitization functions (`intval`, `floatval`, `sanitize_text_field`, `esc_url_raw`) effectively neutralize slash characters.

### 6.2 URL Input Validation

| Entry Point | Sanitization | Missing |
|-------------|-------------|---------|
| `dashboard-page.php` form save (line 12) | `esc_url_raw()` | No `wp_http_validate_url()`, no host allowlist |
| `meta-box.php` product save (line 131) | `esc_url_raw()` | No `wp_http_validate_url()`, no host allowlist |
| `rest-api.php` (line 14) | `esc_url_raw()` | No `wp_http_validate_url()`, no host allowlist |
| `ajax-handler.php` `torob_test_scraper_ajax` (line 532) | **None** | No sanitization at all |
| `dashboard-crawler-tab.php` service URL (line 22) | `esc_url_raw()` | No `wp_http_validate_url()` |

**Note:** The Torob URL is expected to point to `torob.com` product pages. No host allowlist is enforced. This is by design (the proxy handles the fetch) but means a misconfigured or malicious URL could cause the proxy to fetch unexpected content.

### 6.3 Numeric Input Validation

All price and ID inputs are properly coerced:
- Product IDs: `intval()` or `array_map('intval', ...)`
- Prices: `floatval()` or `(float)` cast
- Percentages: `floatval()`


---

## 7. Output Escaping / XSS

### 7.1 Server-Side Rendering

| File | Line(s) | Data | Escaped? | Risk |
|------|---------|------|----------|------|
| `dashboard-logs-tab.php` | 81–86 | Log fields | ✅ `esc_html()`, `esc_url()` | Low |
| `dashboard-crawler-tab.php` | 44 | `$service['name']` in `value="..."` | ❌ No `esc_attr()` | Medium |
| `dashboard-crawler-tab.php` | 45 | `$service['url']` in `value="..."` | ❌ No `esc_attr()` | Medium |
| `dashboard-crawler-tab.php` | 46–48 | `$service['id']` in attributes | ❌ No `esc_attr()` | Low (generated ID) |
| `dashboard-products-table.php` | 209 | `$cat->term_id` in `value="..."` | ❌ No `esc_attr()` | Very Low (int) |
| `dashboard-products-table.php` | 379 | `get_edit_post_link()` in `href` | ❌ No `esc_url()` | Very Low |
| `variation-row-renderer.php` | 20 | `$variation->ID`, `$parent_id` | ❌ No `esc_attr()` | Very Low (int) |

### 7.2 JavaScript Context Injection (HIGH)

**File:** `admin/dashboard-logs-tab.php` lines 100–128

The "load more logs" feature has **two distinct XSS vectors**:

**Vector A — JS Context (Line 103):**
```javascript
const allLogs = <?php echo json_encode(array_values($recent_logs)); ?>;
```
`json_encode()` without `JSON_HEX_TAG` flag can produce `</script>` breakout if log data contains that sequence.

**Vector B — DOM XSS via innerHTML (Lines 113–121):**
```javascript
const html = `<tr>
    <td>${parts[0]}</td>
    <td>${parts[1]}</td>
    <td><a href="${parts[2]}" target="_blank">مشاهده</a></td>
    <td>${parts[3]}</td>
    <td>${parts[4]}</td>
    <td>${Number(parts[5]).toLocaleString()}</td>
</tr>`;
$tbody.append(html);
```
Log fields are interpolated into an HTML template string and inserted via jQuery `.append()` (innerHTML). Any HTML in log data executes.

**Attack chain (combined with SEC-001):**
1. Attacker (any logged-in user) calls `torob_test_scraper_ajax` with `test_url = <img src=x onerror=alert(document.cookie)>`
2. `torob_scraper_get_price()` logs the raw string to `torob-scraper-log.txt` (scraper.php line 104)
3. Admin opens Logs tab, clicks "Load More" (triggers JS path for logs 51+)
4. Malicious HTML injected into DOM → JavaScript executes in admin's session

**Note:** The initial 50 logs (server-rendered, lines 80–87) ARE properly escaped. The vulnerability is specifically in the "load more" JavaScript path.

### 7.3 Crawler Service Fields (Stored XSS — Low Risk)

**File:** `admin/dashboard-crawler-tab.php` lines 44–45


---

## 8. Filesystem Security

### 8.1 Log File Location

| File | Path | Web-Accessible? |
|------|------|----------------|
| Production log | `admin/torob-scraper-log.txt` | ⚠️ Yes (plugin `admin/` dir is under `wp-content/plugins/`) |
| Debug log | `admin/torob-scraper-debug.txt` | ⚠️ Yes (same directory) |

**Risk:** If the server does not block direct file access to `wp-content/plugins/`, an attacker can download log files containing:
- Product URLs (Torob links)
- Service names and proxy URLs
- Price data
- Timestamps (operational intelligence)

**Mitigating factors:**
- Most WordPress hosting configurations block direct access to `wp-content/` subdirectories via `.htaccess` or server config.
- The debug file link in `dashboard-logs-tab.php` (line 55) explicitly provides a URL to the debug file, confirming it is expected to be web-accessible in some configurations.
- No sensitive credentials are logged.

**Recommendation:** Add a `.htaccess` file in `admin/` with `Require all denied` (Apache) or equivalent. Alternatively, move log files to `wp-content/uploads/torob-scraper/` or `WP_CONTENT_DIR` outside the plugin directory.

### 8.2 File Write Operations

| Operation | File | Risk |
|-----------|------|------|
| `file_put_contents()` with `FILE_APPEND` | `admin/torob-scraper-log.txt` | Low — appends only, no overwrite |
| `file_put_contents()` with `FILE_APPEND` | `admin/torob-scraper-debug.txt` | Low — appends only |
| `file_put_contents()` (overwrite) | `admin/torob-scraper-log.txt` (trim) | Low — only when >5000 lines |

No arbitrary file write vulnerability. All paths are hardcoded via `__DIR__`.

---

## 9. CSRF Assessment

### 9.1 Dashboard Products Form

**File:** `admin/dashboard-page.php` lines 1–120

The main products form (save Torob link, min price, discount, price type) is submitted via `method="post"` but contains **no nonce field**. The POST handler at line 5 checks `isset($_POST['torob_link'])` but does not verify a nonce.

**Impact:** An attacker with a valid admin session (or via CSRF from another site) could submit the form to:
- Overwrite a product's Torob URL
- Set an arbitrary minimum price
- Change the price type

**Mitigating factor:** The form is only rendered on the dashboard page (requires `manage_options`). A CSRF attack would require the victim to be logged in as admin and visit a malicious page. The `SameSite=Lax` cookie attribute (default in modern browsers) provides partial protection against cross-site POST requests.

**Severity:** MEDIUM

### 9.2 `torob_scraper_delete_cron_job` AJAX Handler

**File:** `admin/ajax-handler.php` lines 724–735

This handler has `current_user_can('manage_options')` but **no nonce check**. A CSRF attack could delete a cron job if an admin visits a malicious page.

**Severity:** MEDIUM (mitigated by `manage_options` capability + SameSite cookies)

### 9.3 Debug Mode Form

**File:** `admin/dashboard-logs-tab.php` lines 9, 43

The debug mode toggle form **does** have a nonce (`wp_nonce_field('save_debug_mode', 'torob_debug_mode_nonce')`). ✅

---

## 10. Additional Findings

### 10.1 `admin_notices` Hook — DB Query on Every Admin Page

**File:** `admin/dashboard-general-tab.php` lines 8–15

```php
add_action('admin_notices', function() {
    global $wpdb;
    $rates = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mnswmc_currency_rates'");
    // ...
});
```

This executes a raw DB query on **every admin page load** (not just the dashboard). While not a security vulnerability, it is a performance concern and an unnecessary DB access pattern.

### 10.2 `min-prices.php` — Loaded Despite Being "Disabled"

**File:** `torob-scraper.php` line 20 (commented out) vs `admin/ajax-handler.php` line 763 (`require_once`)

The bootstrap file has `min-prices.php` commented out, but `ajax-handler.php` loads it via `require_once` at line 763. This means the file IS active. The commented-out line in bootstrap is misleading and could cause confusion during maintenance.

### 10.3 Debug Mode Inconsistency

The `torob_scraper_debug_mode` option is checked with three different values across the codebase:
- `=== 'yes'` in `scraper.php` (line 112)
- `=== '1'` in `dashboard-logs-tab.php` (line 45, via `checked()`)
- `!empty()` in `dashboard-logs-tab.php` (line 10, on save)


---

## 11. Consolidated Findings

| ID | Severity | Confidence | Title | Location |
|----|----------|------------|-------|----------|
| SEC-001 | **Critical** | VERIFIED | Unauthenticated AJAX: `torob_test_scraper_ajax` — no nonce, no capability, no input validation | `admin/ajax-handler.php:531–545` |
| SEC-002 | **High** | VERIFIED | Stored XSS via "Load More" JS in logs tab — log data rendered as raw HTML | `admin/dashboard-logs-tab.php:100–128` |
| SEC-003 | **High** | VERIFIED | 6 AJAX handlers missing `current_user_can()` — defense-in-depth failure | `admin/ajax-handler.php:548,595,675,768,783,798` |
| SEC-004 | **Medium** | VERIFIED | CSRF: `torob_scraper_delete_cron_job` has capability but no nonce | `admin/ajax-handler.php:724–735` |
| SEC-005 | **Medium** | VERIFIED | CSRF: Dashboard products form has no nonce | `admin/dashboard-page.php:1–120` |
| SEC-006 | **Medium** | VERIFIED | Log files in web-accessible plugin directory | `admin/torob-scraper-log.txt`, `admin/torob-scraper-debug.txt` |
| SEC-007 | **Medium** | VERIFIED | Crawler service name/URL rendered without `esc_attr()` | `admin/dashboard-crawler-tab.php:44–45` |
| SEC-008 | **Medium** | VERIFIED | REST API `torob_url` — no `wp_http_validate_url()` or host restriction | `includes/rest-api.php:14` |
| SEC-009 | **Low** | VERIFIED | `$_POST` accessed without `wp_unslash()` in 5 files | Multiple |
| SEC-010 | **Low** | VERIFIED | Raw `$wpdb` queries without `prepare()` (static SQL — no injection) | `min-prices.php`, `ajax-handler.php`, `dashboard-general-tab.php` |
| SEC-011 | **Low** | VERIFIED | Minor output escaping gaps in `dashboard-products-table.php` and `variation-row-renderer.php` | Multiple |
| SEC-012 | **Informational** | VERIFIED | No `wp_http_validate_url()` on proxy service URLs in crawler settings | `admin/dashboard-crawler-tab.php:22` |
| SEC-013 | **Informational** | VERIFIED | `admin_notices` hook executes DB query on every admin page load | `admin/dashboard-general-tab.php:8–15` |

---

## 12. Finding Details

### SEC-001: Unauthenticated AJAX Endpoint

| Field | Value |
|-------|-------|
| **Severity** | Critical |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/ajax-handler.php` lines 531–545 |
| **CWE** | CWE-306 (Missing Authentication for Critical Function), CWE-20 (Improper Input Validation) |

**Evidence:** The handler is registered via `add_action('wp_ajax_torob_test_scraper_ajax', ...)` with no `check_ajax_referer()`, no `current_user_can()`, and no input validation on `$_POST['test_url']`.

**Scenario:**
1. Attacker has any WordPress account (subscriber role sufficient).
2. Attacker sends `POST /wp-admin/admin-ajax.php` with `action=torob_test_scraper_ajax&test_url=<payload>`.
3. The plugin calls `torob_scraper_get_price($payload, 'test')` which makes an outbound HTTP request to the proxy.
4. The raw payload is logged to `torob-scraper-log.txt`.

**Impact:**
- Unrestricted outbound HTTP through proxy (resource abuse, potential proxy-side SSRF).
- Log injection enabling stored XSS (see SEC-002).
- No rate limiting — potential DoS on proxy service.

**Recommendation:**
```php
add_action('wp_ajax_torob_test_scraper_ajax', function () {
    check_ajax_referer('torob-scraper-nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    $test_url = isset($_POST['test_url']) ? esc_url_raw(wp_unslash($_POST['test_url'])) : '';
    if (!wp_http_validate_url($test_url)) {
        wp_send_json_error('Invalid URL');
    }
    // ...
});
```


### SEC-002: Stored XSS via Log "Load More" JavaScript

| Field | Value |
|-------|-------|
| **Severity** | High |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/dashboard-logs-tab.php` lines 100–128 |
| **CWE** | CWE-79 (XSS) |

**Evidence:** Line 103 embeds log data into JS via `json_encode()` without `JSON_HEX_TAG`. Lines 113–121 interpolate log fields into an HTML template string and insert via `$tbody.append(html)` (innerHTML).

**Scenario:** See SEC-001 attack chain. The XSS triggers when an admin views logs beyond the first 50 entries.

**Impact:** Full admin session compromise — cookie theft, session hijacking, arbitrary admin actions.

**Recommendation:**
1. Use `json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)`.
2. Replace innerHTML template with DOM API (`document.createElement()`, `.textContent`).
3. Or render all logs server-side with `esc_html()`/`esc_url()`.

**Dependencies:** SEC-001 (input vector)

### SEC-003: Missing Capability Checks on 6 AJAX Handlers

| Field | Value |
|-------|-------|
| **Severity** | High |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/ajax-handler.php` lines 548, 595, 675, 768, 783, 798 |
| **CWE** | CWE-862 (Missing Authorization) |

**Evidence:** Six handlers verify nonce but do not call `current_user_can()`.

**Scenario:** If a nonce is leaked (via XSS, browser extension, shared screen), a user with `edit_products` but without `manage_options` could create/modify cron jobs or apply bulk min-price changes.

**Impact:** Privilege escalation from `edit_products` to `manage_options`-equivalent actions.

**Recommendation:** Add `if (!current_user_can('manage_options')) { wp_send_json_error('Unauthorized'); }` to each handler.

**Dependencies:** SEC-002 (nonce leak vector)

### SEC-004: CSRF — Delete Cron Job Without Nonce

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/ajax-handler.php` lines 724–735 |
| **CWE** | CWE-352 (CSRF) |

**Evidence:** `torob_scraper_delete_cron_job` checks `current_user_can('manage_options')` but has no `check_ajax_referer()`.

**Impact:** Deletion of a cron job via CSRF.

**Mitigating factors:** `manage_options` capability, SameSite=Lax cookies.

**Recommendation:** Add `check_ajax_referer('torob_cron_nonce', 'nonce')`.

### SEC-005: CSRF — Dashboard Products Form Without Nonce

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/dashboard-page.php` lines 1–120 |
| **CWE** | CWE-352 (CSRF) |

**Evidence:** The form has no `wp_nonce_field()`. The POST handler checks `isset($_POST['torob_link'])` but does not verify a nonce.

**Impact:** Overwrite product pricing data (min price, discount, Torob URL, price type) via CSRF.

**Mitigating factors:** SameSite=Lax cookies, `manage_options` page access.


### SEC-006: Log Files in Web-Accessible Directory

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/torob-scraper-log.txt`, `admin/torob-scraper-debug.txt` |
| **CWE** | CWE-538 (Insertion of Sensitive Info into Externally-Accessible File) |

**Evidence:** Log files written to `__DIR__` (plugin `admin/` dir). Debug file link at `dashboard-logs-tab.php:55` uses `plugins_url()`.

**Impact:** Information disclosure if server allows direct file access.

**Recommendation:** Add `admin/.htaccess` with `Require all denied`. Or move logs to `WP_CONTENT_DIR`.

### SEC-007: Crawler Service Fields Without `esc_attr()`

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `admin/dashboard-crawler-tab.php` lines 44–45 |
| **CWE** | CWE-79 (XSS) |

**Evidence:** `$service['name']` and `$service['url']` echoed into `value="..."` without `esc_attr()`.

**Mitigating factor:** Input sanitized on write (`sanitize_text_field()`, `esc_url_raw()`).

**Recommendation:** Wrap with `esc_attr()`.

### SEC-008: REST API URL Without Full Validation

| Field | Value |
|-------|-------|
| **Severity** | Medium |
| **Confidence** | VERIFIED `[STATIC CODE EVIDENCE]` |
| **Location** | `includes/rest-api.php` line 14 |
| **CWE** | CWE-918 (SSRF) |

**Evidence:** `torob_url` sanitized with `esc_url_raw()` but not `wp_http_validate_url()`. No host restriction.

**Mitigating factor:** Proxy architecture prevents direct SSRF. `edit_products` capability required.

**Recommendation:** Add `wp_http_validate_url()` check. Consider host allowlist.

### SEC-009 through SEC-013: Low / Informational

| ID | Summary | Recommendation |
|----|---------|----------------|
| SEC-009 | `wp_unslash()` missing before `$_POST` access (5 files) | Add `wp_unslash()` at handler entry |
| SEC-010 | Raw `$wpdb` without `prepare()` (static SQL, no injection) | Use `prepare()` for consistency |
| SEC-011 | Minor `esc_attr()`/`esc_url()` gaps in table rendering | Add escaping to dynamic attributes |
| SEC-012 | No `wp_http_validate_url()` on proxy service URLs | Add validation on save |
| SEC-013 | DB query on every admin page via `admin_notices` | Scope to dashboard page or use `get_option()` |

---

## 13. Remediation Priority

| Priority | Findings | Effort | Risk Reduction |
|----------|----------|--------|----------------|
| **P0 — Immediate** | SEC-001, SEC-002 | ~2 hours | Eliminates Critical + High XSS chain |
| **P1 — This Sprint** | SEC-003, SEC-004, SEC-005 | ~1 hour | Closes authorization + CSRF gaps |
| **P2 — Next Sprint** | SEC-006, SEC-007, SEC-008 | ~2 hours | Hardens filesystem, output, and URL validation |
| **P3 — Backlog** | SEC-009, SEC-010, SEC-011, SEC-012, SEC-013 | ~3 hours | Code quality and defense-in-depth |

---

## 14. Risk Matrix

| Impact \ Likelihood | Rare | Possible | Likely |
|---------------------|------|----------|--------|
| **Critical** (session compromise) | — | SEC-001+002 chain | — |
| **High** (privilege escalation) | — | SEC-003 (if nonce leaked) | — |
| **Medium** (data tampering / info disclosure) | SEC-006 | SEC-004, SEC-005, SEC-007, SEC-008 | — |
| **Low** (code quality) | SEC-009–013 | — | — |

**Overall risk rating: HIGH** — driven by the SEC-001 → SEC-002 chain which enables stored XSS against administrators with only a subscriber-level account.

---

## 15. Verification Checklist

| Check | Status |
|-------|--------|
| All 15 AJAX handlers reviewed for nonce + capability | ✅ Complete |
| `torob_test_scraper_ajax` assessed separately | ✅ Complete (§3.2) |
| REST API permission callback reviewed | ✅ Complete (§4.1) |
| REST API request validation reviewed | ✅ Complete (§4.2) |
| Input-to-output paths traced (XSS) | ✅ Complete (§7) |
| Input-to-database paths traced (SQLi) | ✅ Complete (§5) |
| All raw `$wpdb` queries inventoried | ✅ Complete (§5.1) |
| HTTP/SSRF surface assessed | ✅ Complete (§4.3) |
| Filesystem risks assessed | ✅ Complete (§8) |
| CSRF surface assessed | ✅ Complete (§9) |
| Log file contents NOT inspected | ✅ Compliant |
| No live-site testing performed | ✅ Compliant |
| All findings have ID, severity, confidence, location, evidence, scenario, impact, recommendation | ✅ Complete |

---

## 16. Limitations

- **Static analysis only:** No runtime testing, no exploitation attempts, no live-site verification.
- **Proxy service opaque:** The proxy service's own security (input validation, rate limiting, network restrictions) is not assessed.
- **Navasan plugin:** Internal security of the Navasan (mnswmc) currency plugin is out of scope.
- **JavaScript files:** `admin/admin.js` and `admin/admin-bulk.js` were reviewed only for AJAX action names and nonce usage, not for client-side vulnerabilities.
- **Server configuration:** `.htaccess` rules, server-level protections, and hosting security posture are not assessed.

---

## 17. Conclusion

The plugin has a **critical security gap** in the `torob_test_scraper_ajax` endpoint that, combined with the unescaped "load more" JavaScript in the logs tab, creates a viable stored XSS attack chain against administrators. This is the highest-priority remediation item.

The remaining findings are defense-in-depth gaps (missing capability checks, missing nonces, missing output escaping) that individually have lower exploitability but collectively weaken the security posture. None represent a standalone critical vulnerability.

No SQL injection, no arbitrary file write, no remote code execution, and no authentication bypass were identified.