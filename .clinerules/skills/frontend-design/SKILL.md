---
name: frontend-design
description: Guidance for the Ani Torob Scraper WordPress admin interface. Focuses on preserving existing workflows, Persian/RTL compatibility, accessibility, and safe asset changes. Use when modifying admin UI, CSS, or JavaScript.
license: Complete terms in LICENSE.txt
---

# Frontend Design — Ani Torob Scraper Admin

## Purpose
Guide safe, effective modifications to the Torob Scraper WordPress admin interface. This is NOT a greenfield design project — the existing UI is functional and must be preserved.

## Core Principles

1. **Preserve existing workflows.** Do not redesign working interfaces. Make targeted improvements.
2. **Persian/RTL first.** All admin UI is in Persian, RTL. Every change must work correctly in RTL.
3. **WordPress admin conventions.** Follow WP admin UI patterns (postboxes, nav-tabs, widefat tables, button classes).
4. **Minimal CSS/JS changes.** Scope styles to plugin-specific classes. Avoid global selectors.
5. **No JavaScript frameworks.** jQuery only (already a dependency). No React, Vue, etc.

## Persian/RTL Compatibility

- All text is Persian. Use `direction: rtl` where needed.
- Numeric inputs: use `direction: ltr; text-align: center` for price/number fields (existing pattern).
- Spacing: use `margin-right` / `padding-right` for RTL (not `margin-left`).
- Icons and arrows: flip for RTL context.
- Font: inherit from WordPress admin (Tahoma/system font for Persian).
- Test with long Persian words (no word-break issues).

## Accessibility

- All interactive elements must be keyboard-accessible.
- Buttons and links need sufficient contrast (WCAG AA minimum).
- Form inputs need associated `<label>` elements.
- Tables need `<th>` with `scope` attributes.
- Do not remove existing accessibility features.
- Focus states must be visible.

## Responsive Admin Layouts

- WordPress admin is primarily desktop, but must not break at narrower widths.
- Use `flex-wrap: wrap` for multi-column layouts (existing pattern in dashboard).
- Use `min-width` on flex children to prevent collapse.
- Tables: use `overflow-x: auto` wrapper for wide tables on narrow screens.
- Do not use fixed pixel widths for containers.

## Safe JavaScript Changes

- All JS is jQuery-based (WP admin dependency).
- Scope event handlers to plugin-specific elements (`.torob-*` classes, `#torob-*` IDs).
- Use `$(document).on('click', '.selector', handler)` for dynamically-added elements.
- Nonce: always include the nonce in AJAX requests (from `torobScraper` or `torob_scraper_vars` localized objects).
- Do not modify global jQuery behavior or other plugins' JS.
- Use `wp.ajax` or `$.post` to `admin_url('admin-ajax.php')`.
- Handle loading states and error responses gracefully.

## Safe CSS Changes

- Scope all styles to `.torob-*` classes or `#torob-*` IDs.
- Do NOT use element selectors (`table`, `input`, `button`) without a plugin-specific parent.
- Do NOT override WordPress admin CSS variables or global styles.
- Use the existing `admin-style.css` file. Do not create new CSS files without authorization.
- Inline styles in PHP templates: acceptable for one-off layout (existing pattern), but prefer classes for repeated patterns.
- Test that changes don't leak to other admin pages.

## Asset Loading Scope

- Dashboard assets: loaded only on `woocommerce_page_torob-scraper-dashboard` hook.
- Product edit assets: loaded only on `post.php` / `post-new.php` for `product` post type.
- Do NOT load assets globally.
- Use `wp_enqueue_script()` / `wp_enqueue_style()` with proper dependencies.
- Version strings: update on change for cache busting.

## Regression Checks

After any frontend change:
1. Verify the changed tab/page renders correctly.
2. Verify other tabs are unaffected.
3. Verify RTL layout is correct (no LTR artifacts).
4. Verify form submissions still work (nonces, field names unchanged).
5. Verify AJAX responses are handled correctly.
6. Check browser console for JS errors.
7. Verify on the product edit screen (if changes affect metabox).
