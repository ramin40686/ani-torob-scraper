# Cline Rules & Memory Bank Proposal — Revised

**Status:** DRAFT — Awaiting owner review and approval
**Date:** 2026-12-26
**Scope:** Proposal only. No implementation authorized.

---

## 1. Executive Summary

This proposal defines the complete operating rules (`.clinerules/`) and knowledge base (`memory-bank/`) for the Ani Torob Scraper plugin project. It replaces the previous draft with corrections to technical inaccuracies, a revised six-file Memory Bank design, and strict loop-prevention controls.

**Key changes from previous draft:**
- Memory Bank uses six standard files: `projectbrief.md`, `productContext.md`, `activeContext.md`, `systemPatterns.md`, `techContext.md`, `progress.md`.
- All 12 rule/skill files have complete proposed contents (no "no change" placeholders).
- Pricing logic documented with exact source references and guard conditions.
- Security findings reclassified with exploitability evidence.
- Loop-prevention and execution controls added as mandatory operational rules.
- Git authorization rules tightened (no auto-commit, no auto-push).
- Test fixtures marked UNVERIFIED until owner confirms.
- No `declare(strict_types=1)` mandate; PHP compatibility based on observed code.


---

## 2. Verified Plugin Architecture

### 2.1 Plugin Identity

| Property | Value | Source |
|----------|-------|--------|
| Plugin Name | Torob Scraper | `torob-scraper.php` header |
| Version | 1.0.0 | `torob-scraper.php` header |
| Author | Ramin Naeemi | `torob-scraper.php` header |
| Prefix | `torob_scraper_` / `torob-scraper-` | All source files |
| Constants | `TOROB_SCRAPER_PATH`, `TOROB_SCRAPER_URL` | `torob-scraper.php:11-12` |

### 2.2 File Structure

```
plugin/Ani-torob-scraper/
├── torob-scraper.php              # Main plugin file (bootstrap, hooks, cron)
├── includes/
│   ├── scraper.php                # Price fetching (proxy round-robin + failover)
│   ├── updater.php                # Legacy auto-update cron (all products)
│   ├── functions-cron.php         # Core pricing logic (apply/check for IDs)
│   ├── pricing-helpers.php        # Fallback min price calculation
│   ├── min-prices.php             # Bulk min price operations (3 functions)
│   ├── meta-box.php               # WooCommerce product data tab
│   ├── rest-api.php               # REST endpoint: POST /torob/v1/check
│   └── lists-post-type.php        # CPT: torob_scrap_list
├── admin/
│   ├── dashboard-page.php         # Main dashboard (5 tabs, form handling)
│   ├── dashboard-general-tab.php  # General settings + cron job UI
│   ├── dashboard-products-table.php
│   ├── dashboard-crawler-tab.php
│   ├── dashboard-logs-tab.php
│   ├── dashboard-help-tab.php
│   ├── ajax-handler.php           # All wp_ajax_ handlers
│   └── variation-row-renderer.php
└── assets/
    ├── js/dashboard.js
    ├── js/admin-scripts.js
    └── css/admin-style.css
```

### 2.3 Execution Contexts (NOT admin-only)

The plugin executes in multiple contexts. It is **not** admin-only:

| Context | Hooks | Evidence |
|---------|-------|----------|
| **Every request** | `init` (cron job registration, daily update scheduling), `cron_schedules` filter | `torob-scraper.php:48-52,76-143`, `ajax-handler.php:648-670` |
| **WP-Cron** | `torob_scraper_cron_event` (daily), `torob_scraper_run_job_{id}` (per-job) | `torob-scraper.php:49-51,82-141` |
| **REST API** | `rest_api_init` → `POST /torob/v1/check` | `rest-api.php:7-31` |
| **Admin (wp-admin)** | `admin_menu`, `admin_enqueue_scripts`, `admin_notices`, `admin_init`, `admin_footer_text`, `update_footer` | `torob-scraper.php:26-40,64-73,157-161`, `ajax-handler.php:4-27` |
| **WooCommerce product edit** | `woocommerce_product_data_tabs`, `woocommerce_product_data_panels`, `woocommerce_process_product_meta` | `meta-box.php:4-158` |
| **AJAX (admin-ajax.php)** | 15 `wp_ajax_` handlers | `ajax-handler.php:43-812` |
| **Option update** | `update_option_torob_scraper_enable_daily_update` | `torob-scraper.php:55-61` |
| **Activation/Deactivation** | `register_activation_hook`, `register_deactivation_hook` | `torob-scraper.php:43-45,152` |
**This document is a proposal.** Implementation requires explicit owner approval in a separate task.

### 2.4 Pricing Logic (Verified from Source)

**All prices are in Toman (integer) unless explicitly noted.**

#### 2.4.1 Price Fetching

- **Function:** `torob_scraper_get_price($url, $operation)` — `includes/scraper.php:15`
- **Returns:** `int` (Toman) or `false`
- **Mechanism:** Round-robin across active proxy services with failover
- **Proxy protocol:** `GET {service_url}/api/proxy?url={encoded_torob_url}`
- **Response:** JSON `{"price": <int>}` — price is in Toman
- **Timeout:** 15 seconds per service
- **Round-robin state:** Transient `torob_scraper_last_service_index` (5-min TTL)

#### 2.4.2 Suggested Price Calculation

**Source:** `includes/functions-cron.php:13-212` (also duplicated in `admin/ajax-handler.php:43-314`)

**For simple products** (`functions-cron.php:24-72`):

```
Inputs (all Toman unless noted):
  $min      = _torob_scraper_min_price (or fallback: current_price × fallback_percent / 100)
  $discount = _torob_scraper_discount
  $cheapest = _torob_scraper_cheapest_price (from proxy, Toman)

Guard condition (all must be true):
  $cheapest > 0
  $cheapest != $product->get_regular_price()
  $cheapest >= 0.8 × $min    ← safety: Torob price not >20% below minimum

If guard passes:
  $suggested = max($min, $cheapest - $discount)
If guard fails:
  $suggested = $product->get_regular_price()  (no change)
```

**For variable products** (`functions-cron.php:76-129`):
- Same logic applied **per variation** (each variation has its own `_torob_scraper_min_price` and `_torob_scraper_discount`)
- `$cheapest` is read from the **parent** product's `_torob_scraper_cheapest_price`
- Each variation is updated independently

**For standalone variations** (`functions-cron.php:158-206`):
- Same logic; `$cheapest` from parent, `$min`/`$discount` from the variation itself

#### 2.4.3 Currency-Based Products

**Source:** `functions-cron.php:45-55` (simple), `102-112` (variable)

```
If _mnswmc_active === 'yes' AND rate > 0:
  $price_in_currency = round($suggested / $rate, 2)
  → stored in _mnswmc_regular_price (NOT via WooCommerce set_regular_price)
Else:
  $product->set_regular_price($suggested)
  $product->save()
```

- **Rate source:** `_mnswmc_currency_value` meta on the currency post (ID from `_mnswmc_currency_id`)
- **Currency posts:** `post_type = 'mnswmc'` (managed by the Navasan currency plugin)

#### 2.4.4 Fallback Minimum Price

**Source:** `includes/pricing-helpers.php:4-15`

```
$min = current_regular_price × (torob_scraper_fallback_min_percent / 100)
Default percent: 99 (option: torob_scraper_fallback_min_percent)
```

#### 2.4.5 Minimum Price Storage (Dashboard Form)

**Source:** `admin/dashboard-page.php:5-216`

- Toman min: stored as integer in `_torob_scraper_min_price`
- Currency min: stored as 2-decimal string in `_torob_scraper_min_price_currency`
- Cross-conversion: `toman = round(currency × rate, -3)` (rounded to thousands)
- Cross-conversion: `currency = round(toman / rate, 2)`

### 2.5 Cron System

**Source:** `torob-scraper.php:48-143`, `ajax-handler.php:548-756`

- **Daily update:** `torob_scraper_cron_event` (scheduled on `init` if `torob_scraper_enable_daily_update` is set)
- **Custom jobs:** Stored in option `torob_scraper_cron_jobs` (array of job objects)
- **Job structure:** `{id, name, action_type, scrap_lists[], interval, active, last_run}`
- **Action types:** `check`, `apply`, `check_apply`
- **Scheduling:** Custom intervals via `cron_schedules` filter (`torob_custom_{job_id}`)
- **Hook name per job:** `torob_scraper_run_job_{job_id}`
- **Note:** `check_apply` includes a `sleep(10)` between check and apply (`torob-scraper.php:122`)

### 2.6 External Dependencies

| Dependency | Type | Evidence |
|------------|------|----------|
| WooCommerce | Required (product API) | `wc_get_product()`, `woocommerce_product_data_tabs`, etc. |
| Navasan Currency (mnswmc) | Required for currency features | `post_type='mnswmc'`, `_mnswmc_*` meta keys |
| Proxy service(s) | Configurable (option `torob_scraper_crawl_services`) | `scraper.php:16` |
| jQuery | Admin JS dependency | `torob-scraper.php:28,38` |

**NOT verified / NOT assumed:**
- Blocksy theme is NOT referenced in plugin code.
- The specific proxy service URL is NOT hardcoded (it's a configurable option).
- WordPress Studio MCP availability is NOT assumed.
- The plugin's active status on any specific site is NOT assumed.

### 2.7 Security Observations

**$wpdb usage:** All `$wpdb` queries in the plugin use static table names (`{$wpdb->posts}`, `{$wpdb->postmeta}`) with no user input in the SQL string. These are **not** SQL injection vulnerabilities. The queries are read-only (SELECT) and use WordPress table name interpolation which is safe.

**AJAX handler security gaps** (observed patterns, not confirmed exploits):

| Handler | Nonce | Capability | Risk |
|---------|-------|------------|------|
| `torob_scraper_bulk_action` | ✓ (`apply_prices`) | ✓ (`edit_products`) | Low |
| `torob_scraper_add_to_scrap_list` | ✓ (`torob-scraper-nonce`) | ✓ (`edit_products`) | Low |
| `torob_scraper_get_scrap_list_products` | ✓ | ✓ | Low |
| `torob_scraper_remove_products_from_list` | ✓ | ✓ | Low |
| `torob_scraper_rename_scrap_list` | ✓ | ✓ | Low |
| `torob_scraper_delete_scrap_list` | ✓ | ✓ (`manage_options`) | Low |
| `torob_scraper_get_scrap_lists` | ✓ | ✓ | Low |
| `torob_test_scraper_ajax` | ✗ | ✗ | **Medium** — any authenticated user can trigger |
| `torob_scraper_add_cron_job` | ✓ (`torob_cron_nonce`) | ✗ | **Medium** — missing capability check |
| `torob_scraper_toggle_cron_status` | ✓ | ✗ | **Medium** |
| `torob_scraper_get_cron_jobs` | ✓ | ✗ | **Low** (read-only) |
| `torob_scraper_delete_cron_job` | ✗ | ✓ (`manage_options`) | **Medium** — missing nonce |
| `torob_apply_min_price_toman_bulk` | ✓ (`apply_prices`) | ✗ | **Medium** |
| `torob_apply_min_price_currency_bulk` | ✓ | ✗ | **Medium** |
| `torob_update_min_price_toman_currency` | ✓ | ✗ | **Medium** |

**Exploitability note:** Nonces are user-session-bound, so a different user cannot forge another user's nonce. The practical risk of missing capability checks is limited to low-privilege users who have admin area access. These are **code quality issues** that should be fixed, not active vulnerabilities with demonstrated exploit paths.

**REST API:** `POST /torob/v1/check` has `permission_callback` → `current_user_can('edit_products')`. Input is sanitized with `esc_url_raw()`. No nonce (REST uses authentication). This is correctly implemented.

---

## 3. Current `.clinerules` Assessment

| File | Status | Issues |
|------|--------|--------|
| `project-rules.md` | Populated (226 lines) | Contains mandatory execution rules, phase discipline, safety rules. Has empty sections (environment, test fixture authorization). References Blocksy without evidence. Test fixtures listed but authorization section is empty. |
| `environment.md` | Partially populated (28 lines) | Has paths and Cline config. "Verified Environment Details" and "Tooling" sections are empty. |
| `decisions.md` | **Empty** (0 bytes) | No content. |
| `project-context.md` | **Empty** (0 bytes) | No content. |
| `technical-conventions.md` | **Empty** (0 bytes) | No content. |
| `memory-bank.md` | **Empty** (0 bytes) | No content. |
| `skills/wordpress-development/SKILL.md` | Populated (23 lines) | Generic, no project-specific guidance. |
| `skills/frontend-design/SKILL.md` | Populated (70 lines) | Generic design guidance, not adapted to WordPress admin. |
| `skills/git-workflow-and-reporting/SKILL.md` | Populated (100 lines) | Good structure, references 3 sub-files. |
| `skills/git-workflow-and-reporting/references/branch-strategy.md` | Populated (46 lines) | Good, project-specific. |
| `skills/git-workflow-and-reporting/references/commit-conventions.md` | Populated (55 lines) | Good, project-specific. |
| `skills/git-workflow-and-reporting/references/reporting-template.md` | Populated (86 lines) | Good template. Requires commit hash in report (needs correction per §6). |


---

## 4. Proposed `project-rules.md`

```markdown
# Ani Torob Scraper — Project Rules

## Project Identity

- **Plugin:** Torob Scraper (v1.0.0)
- **Purpose:** Extract lowest prices from Torob.com for WooCommerce products and auto-update selling prices.
- **Languages:** Persian (default) and English.
- **Prefix:** All classes, functions, and options use `torob_scraper_` / `torob-scraper-` prefix.
- **Compatibility:** Must remain compatible with Navasan (نوسان) and Navasan Lite plugins.

## Environment & Constraints

- **Workspace:** `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project`
- **Repository:** `https://github.com/ramin40686/ani-torob-scraper`
- **Plugin directory:** `plugin/Ani-torob-scraper/`
- **Access control policy:**
  - **Read scope:** Project source files, project documentation, Git metadata, and other explicitly authorized resources may be read when required by the assigned task. Reading a resource does not grant permission to modify it. Access to external paths must be limited to what is necessary and authorized.
  - **Write scope:** Only files explicitly included in the assigned task's authorized write scope may be created or modified. No changes to unrelated files, external projects, production installations, databases, or system configuration. Any expansion of write scope requires explicit owner authorization.
  - **Restricted scope:** Plugin log file contents must never be inspected, searched, scanned, indexed, or read. Sensitive credentials, tokens, private keys, and unrelated personal data must not be accessed. Production data and production installations must not be accessed or modified without explicit authorization.
- **Theme:** NOT specified in plugin code. Do not assume Blocksy or any specific theme.
- **Runtime environment:** NOT verified. Do not assume WordPress Studio, MCP, or any specific hosting.

## Coding Standards

- Follow WordPress PHP Coding Standards (WPCS).
- All PHP files must begin with `if ( ! defined( 'ABSPATH' ) ) { exit; }`.
- PHP compatibility: The existing code uses the null coalescing operator (`??`, PHP 7.0+). No arrow functions, null coalescing assignment, or spread operators are present. **Static-code inference: minimum PHP 7.0+.** No officially declared minimum exists in the plugin header. No live-tested version is confirmed. Do NOT add `declare(strict_types=1)` — it is not used in the existing codebase.
- Use WordPress i18n functions (`__()`, `_e()`, `_x()`) for all user-facing strings.
- Admin UI strings: English source + Persian translation.
- Frontend UI: Persian, RTL.

## Security Rules

- All output escaped with `esc_html()`, `esc_attr()`, `esc_url()`, or `wp_kses_post()` as appropriate to context.
- All AJAX handlers must verify nonce AND check capability.
- All REST endpoints must have `permission_callback`.
- Input sanitized with `sanitize_text_field()`, `intval()`, `floatval()`, `esc_url_raw()` as appropriate.
- Use `wp_unslash()` on `$_POST`/`$_GET`/`$_REQUEST` data before sanitization.
- Use `$wpdb->prepare()` for any query with dynamic values (current plugin uses only static queries).
- Never use `wp_kses()` for URL validation — use `esc_url()` / `esc_url_raw()` / `wp_http_validate_url()`.

## Loop Prevention & Execution Controls

These rules are **mandatory** and **measurable**. Violation requires immediate stop.

1. **One foreground terminal operation at a time.** No parallel terminal sessions for the same task.
2. **No repeated command execution** without a new reason (different parameters, different target, or new information).
3. **No recursive scan loops** or scripts that repeatedly rescan the same files.
4. **No background processes, polling loops, or unbounded retries** unless explicitly authorized by the owner.
5. **Bounded commands and bounded output.** Use `head`, `tail`, `grep`, line ranges. Never `cat` a large file.
6. **Task time limit:** If a task exceeds 30 minutes of active tool execution without completing, stop and report progress.
7. **Two-strike rule:** Stop after two failed attempts at the same operation. Report the failure and the last successful operation.
8. **No loop recovery by escalation:** Never attempt to recover from a tool loop by creating more scripts, spawning more processes, or retrying with variations.
9. **No repeated announcements:** Do not repeatedly announce planned actions without actually executing them. If you say "I will now do X," do X in the same response.
10. **Observable progress check:** If tool execution repeats without observable progress (same output, same error, no state change), stop immediately and report.

## Mandatory Project Execution Rules

### Project-owner authorization

- The project owner is the **final authority** for project scope, architecture, implementation, and phase transitions.
- Cline must **not** infer authorization from roadmap entries, previous discussions, task completion, or the existence of a prepared phase.
- A new phase may begin **only** after explicit owner authorization.
- Completing one task does **not** automatically authorize the next task.
- Cline must **stop** after completing the assigned task.

### Task scope control

- Execute **only** the task explicitly assigned.
- Do **not** expand scope independently.
- Do **not** implement features while performing documentation or investigation tasks.
- Do **not** change production code unless explicitly authorized.
- Do **not** modify unrelated modules, configuration, or project files.
- If an additional issue is discovered, **document it and request authorization** instead of fixing it.

### Branch and Git management

- **Never** work directly on `main`.
- Every independent phase uses its own branch: `phase-{N}-{slug}`, created from `main`.
- Maintenance and documentation tasks use: `chore/{slug}`, created from `main`.
- **Never** switch branches without explicit authorization when the owner has specified a branch.
- **Never** merge into `main` without explicit project-owner authorization.
- **Never** push without explicit authorization.
- **Never** amend or rewrite published history.
- **Never** perform destructive Git operations (`reset --hard`, `checkout --`, `clean -f`) without explicit authorization.
- **Never** commit automatically merely because a task is complete.
- **Never** force-push.
- **Never** delete branches without explicit authorization.
- **Never** include unrelated changes in a task commit.
- Report the current branch and working-tree status **before and after** a task involving Git changes.
- Do **not** put a self-referential final commit hash inside a report included in that commit.

### Reporting requirements

- Every independent task produces a dedicated report under `reports/` (naming: `YYYY-MM-DD-{task-slug}.md`).
- Reports must reflect **actual repository state and verified evidence**, not assumptions.
- Reports distinguish: Implemented / Tested / Verified / Not tested / Not verified.
- Reports are committed and pushed **only with explicit owner authorization**.

### End-of-task stop condition

After completing the assigned task:
1. Finish the report (if authorized).
2. Report the current Git state (branch, status, uncommitted changes).
3. Provide a concise completion summary.
4. **Stop** and wait for the project owner's next instruction.

Do **not** automatically commit, push, or begin another task.

## Phase Discipline

- Phases are defined in `PROJECT-ROADMAP.md` (authoritative).
- **Do not advance to the next phase without explicit owner approval.**
- No implementation before architecture approval.
- No speculative code changes.

## Inspection Before Modification

- Always inspect the current state before changing anything.
- **Source-of-truth order:** source code → Git history → reports → Memory Bank → assumptions.
- Never determine project state from assumptions or stale data.
- Separate fact from assumption; mark unverified items `UNVERIFIED`.

## Change Discipline

- **Small, verifiable tasks** over large autonomous tasks.
- **Minimal code changes; no unnecessary refactoring.**
- **Never modify** WordPress core files.
- All new code isolated in the plugin directory (`plugin/Ani-torob-scraper/`).
- **Preserve existing plugin modules** — do not modify them without explicit approval.
- No new plugins, no JavaScript frameworks, no page builders.

## Safety

- **WP-CLI is read-only by default.** Mutating commands require explicit task justification.
- No database writes without explicit task authorization.
- No plugin/theme install/activate/deactivate without explicit task authorization.
- Never use a database write as a shortcut for a frontend problem.

## Data & Content

- **Real data only.** Never fabricate products, prices, stock, variations, or contact info.
- This plugin is developed for a **Persian RTL** store; every frontend change must consider RTL.

## Verification

- **Never mark a test PASS that was not run.**
- Provenance labels:
  - `[STATIC CODE EVIDENCE]` — source reading/auditing only.
  - `[LIVE-VERIFIED]` — verified against running site.
  - `[UNVERIFIED]` — requires further investigation.

## Test Fixtures

| Role | Product ID | Status |
|------|-----------|--------|
| Simple fixture | 13143 | **UNVERIFIED — NOT AUTHORIZED FOR TESTING** |
| Variable fixture | 17028 | **UNVERIFIED — NOT AUTHORIZED FOR TESTING** |

These IDs are documented as historical references from previous project rules. They must be explicitly confirmed by the owner before any testing operation. **Never infer permission to access or modify a production store.**

## Reasoning Policy

- **Routine implementation tasks:** implement the most likely correct solution immediately.
- **Extended reasoning only for:** debugging unknown issues, architecture decisions, security reviews, complex workflows.
- **Priority order:** 1. Correctness · 2. WordPress standards · 3. Security · 4. Maintainability · 5. Performance · 6. Brevity.
```

---

## 5. Proposed `environment.md`

```markdown
# Ani Torob Scraper — Environment

## Paths

| Item | Path |
|------|------|
| **Workspace** | `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project` |
| **Repository (GitHub)** | `https://github.com/ramin40686/ani-torob-scraper` |
| **Plugin directory** | `plugin/Ani-torob-scraper/` |
| **Task reports** | `reports/` (naming: `YYYY-MM-DD-{task-slug}.md`) |
| **Memory Bank** | `memory-bank/` (6 files, see `memory-bank.md`) |

## Verified Environment Details

| Item | Value | Evidence |
|------|-------|----------|
| Platform | Linux | System |
| IDE | VS Code | Environment |
| PHP version | NOT VERIFIED | Not confirmed in this workspace |
| WordPress version | NOT VERIFIED | No running site confirmed |
| WooCommerce version | NOT VERIFIED | No running site confirmed |
| Active theme | NOT VERIFIED | Not referenced in plugin code |
| WordPress Studio | Configured (`/home/ramin/.local/bin/studio mcp`) but availability NOT verified | Cline MCP config |

## Tooling

| Tool | Status | Notes |
|------|--------|-------|
| Git | Available | Repository configured |
| WP-CLI | NOT VERIFIED | Read-only by default per project rules |
| WordPress Studio MCP | Configured, availability NOT verified | Use only when confirmed available |
| Browser/CDP | NOT VERIFIED | Do not assume |

## Cline Configuration

- **Workspace rules:** 6 `.clinerules/*.md` files auto-loaded: `project-rules.md` · `decisions.md` · `environment.md` · `memory-bank.md` · `project-context.md` · `technical-conventions.md`.
- **Global rule bank:** `clinerules.ruleBankPath` = `/home/ramin/Documents/Cline/Rules/` — 5 global rules auto-loaded in every workspace.
- **Skills:** `wordpress-development` · `frontend-design` · `git-workflow-and-reporting` (`.clinerules/skills/`).
- **MCP:** `wordpress-studio` configured. Use only when site is confirmed running.
```

---

## 6. Proposed `decisions.md`

```markdown
# Ani Torob Scraper — Decisions Log

Record of important technical and project decisions. Each entry is immutable once recorded; superseded decisions are marked, not deleted.

## Format

| ID | Date | Decision | Rationale | Status |
|----|------|----------|-----------|--------|

## Decisions

| ID | Date | Decision | Rationale | Status |
|----|------|----------|-----------|--------|
| D01 | 2026-12-26 | Memory Bank uses 6 standard files (projectbrief, productContext, activeContext, systemPatterns, techContext, progress) | Standard structure, clear responsibilities, no arbitrary line limits | PROPOSED — PENDING OWNER APPROVAL |
| D02 | 2026-12-26 | No `declare(strict_types=1)` mandate | Existing codebase does not use it; adding it would be inconsistent | PROPOSED — PENDING OWNER APPROVAL |
| D03 | 2026-12-26 | Test fixtures 13143/17028 marked UNVERIFIED | Previous authorization section was empty; cannot infer permission | PROPOSED — PENDING OWNER APPROVAL |
| D04 | 2026-12-26 | Loop-prevention rules are mandatory and measurable | Previous task entered prolonged repeated-tool-execution loop | PROPOSED — PENDING OWNER APPROVAL |
| D05 | 2026-12-26 | No auto-commit or auto-push | Owner must explicitly authorize Git operations | PROPOSED — PENDING OWNER APPROVAL |

## Superseded Decisions

(None yet.)

## Pending Decisions (require owner input)

| ID | Question | Context |
|----|----------|---------|
| P01 | Are product IDs 13143 and 17028 still valid and authorized for testing? | Previous rules listed them but authorization section was empty |
| P02 | What is the disposition of `includes/min-prices.php`? | Required by `ajax-handler.php:763` but commented out in main plugin file |
| P03 | Is the Navasan (mnswmc) currency plugin a hard requirement or optional? | Code assumes it exists for currency features |
```

---

## 7. Proposed `memory-bank.md`

```markdown
# Ani Torob Scraper — Memory Bank Operating Rules

The Memory Bank is a 6-file knowledge base that reduces repeated project discovery. It is **not** a substitute for reading source code.

## Files

| File | Responsibility |
|------|---------------|
| `memory-bank/projectbrief.md` | Project purpose, scope, core requirements, constraints, non-goals |
| `memory-bank/productContext.md` | Business context, user workflows, plugin capabilities, expected behavior |
| `memory-bank/activeContext.md` | Current phase, current task, active decisions, blockers, immediate next steps |
| `memory-bank/systemPatterns.md` | Verified architecture, component responsibilities, data flows, design patterns |
| `memory-bank/techContext.md` | Verified technical environment, dependencies, APIs, compatibility, dev/test procedures |
| `memory-bank/progress.md` | Completed work, pending work, milestones, important historical outcomes |

## Mandatory Workflow

### At task start:
1. Read the relevant `.clinerules` files.
2. Read all six Memory Bank files. They are intentionally concise.
   - **Bootstrap state:** If the six Memory Bank files do not yet exist, do not fail or repeatedly attempt to read them. During the initial setup task, create them only if explicitly authorized by the owner. After their creation, subsequent tasks must read all six files at task start.
3. Inspect the current Git state (`git status`, `git branch --show-current`).
4. Verify any critical or potentially outdated information against the repository before relying on it.

### During a task:
- Do **not** treat Memory Bank content as stronger evidence than the current source code.
- Do **not** silently convert assumptions into facts.
- Preserve useful historical context.
- Avoid repeatedly rediscovering already documented and still-valid information.

### At task completion:
- Update `activeContext.md` and `progress.md` when relevant.
- Update `systemPatterns.md` when verified architecture changes.
- Update `techContext.md` when verified environment or dependency information changes.
- Update `projectbrief.md` or `productContext.md` only when project scope or business behavior changes.
- Record important technical decisions in `.clinerules/decisions.md`. Do not create a second conflicting decision authority.
- `activeContext.md` tracks the current task state; `progress.md` tracks completed work and milestones. Neither is a decision log. Decisions belong exclusively in `.clinerules/decisions.md`.
- Updates must reflect actual completed work, not planned work.

## Stale Information Handling

1. **Identification:** Each Memory Bank file includes a `Last verified:` date. If the date is older than the last known code change, the content is potentially stale.
2. **Verification:** Before relying on any specific claim, check the referenced source file. If the source has changed, the Memory Bank entry is stale.
3. **Correction:** Update the entry with the new verified information and update the `Last verified:` date.
4. **Supersession:** If an entry is no longer accurate but the history is useful, mark it `SUPERSEDED` with a note pointing to the replacement. Do not delete historical context without marking it.
5. **No arbitrary line limits:** Prefer concise, structured files. Archive historical detail in `reports/` when appropriate.

## Evidence Hierarchy

Source code > Git history > Reports > Memory Bank > Assumptions.

Memory Bank content is a **cache**, not an **authority**. When in doubt, read the source.
```

---

## 8. Proposed `project-context.md`

```markdown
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
```

---

## 9. Proposed `technical-conventions.md`

```markdown
# Ani Torob Scraper — Technical Conventions

## PHP Compatibility

- **Observed minimum (static-code inference):** PHP 7.0+ (null coalescing operator `??` in use). No arrow functions, `??=`, or spread operators present.
- **No officially declared minimum** in the plugin header.
- **No live-tested version** confirmed.
- **No `declare(strict_types=1)`:** The existing codebase does not use strict types. Do not add it.
- **WordPress compatibility:** Must work with the WordPress version running on the target site (NOT VERIFIED in this workspace).
- **WooCommerce compatibility:** Uses `WC_Product` API (`wc_get_product()`, `set_regular_price()`, `get_children()`, `is_type()`). Must be compatible with the installed WooCommerce version.

## Naming Conventions

| Element | Convention | Example |
|---------|-----------|---------|
| Functions | `torob_scraper_{action}_{detail}()` | `torob_scraper_get_price()` |
| Options | `torob_scraper_{setting}` | `torob_scraper_cron_jobs` |
| Meta keys | `_torob_scraper_{field}` | `_torob_scraper_min_price` |
| AJAX actions | `torob_scraper_{action}` or `torob_{action}` | `torob_scraper_bulk_action` |
| Nonce actions | `apply_prices`, `torob-scraper-nonce`, `torob_cron_nonce` | (existing, preserve) |
| CSS classes | `torob-{component}` | `torob-tab-section` |
| JS variables | `torobScraper` (camelCase, localized) | `torobScraper.nonce` |
| CPT | `torob_scrap_list` | (existing, preserve) |
| REST namespace | `torob/v1` | (existing, preserve) |
| Cron hooks | `torob_scraper_cron_event`, `torob_scraper_run_job_{id}` | (existing, preserve) |

## Data Storage

| Data | Storage | Key/Option |
|------|---------|------------|
| Torob product link | Post meta | `_torob_scraper_link` |
| Cheapest price (Toman) | Post meta | `_torob_scraper_cheapest_price` |
| Minimum price (Toman) | Post meta | `_torob_scraper_min_price` |
| Minimum price (currency) | Post meta | `_torob_scraper_min_price_currency` |
| Competitive discount (Toman) | Post meta | `_torob_scraper_discount` |
| Price type | Post meta | `_torob_price_type` |
| Scrap list products | Post meta (on CPT) | `_torob_scraper_product_ids` |
| Crawl services | Option | `torob_scraper_crawl_services` |
| Cron jobs | Option | `torob_scraper_cron_jobs` |
| Daily update enabled | Option | `torob_scraper_enable_daily_update` |
| Fallback min percent | Option | `torob_scraper_fallback_min_percent` |
| Default currency ID | Option | `torob_scraper_default_currency_id` |
| Default dependence type | Option | `torob_scraper_default_dependence_type` |
| Competitive discount (global) | Option | `torob_scraper_competitive_discount` |
| Last rate | Option | `torob_scraper_last_rate` |
| Last update | Option | `torob_scraper_last_update` |
| Debug mode | Option | `torob_scraper_debug_mode` |
| Log file | File | `admin/torob-scraper-log.txt` |
| Debug file | File | `admin/torob-scraper-debug.txt` |

## Navasan (mnswmc) Integration Meta Keys

| Meta Key | Purpose |
|----------|---------|
| `_mnswmc_active` | `'yes'` if product is currency-based |
| `_mnswmc_currency_id` | Post ID of the currency (post_type `mnswmc`) |
| `_mnswmc_currency_value` | Exchange rate (Toman per unit) |
| `_mnswmc_regular_price` | Price in currency units (2 decimals) |
| `_mnswmc_dependence_type` | `'simple'` or other (from Navasan) |

## AJAX Conventions

- All handlers use `wp_ajax_` prefix (admin-only, no `wp_ajax_nopriv_`).
- Nonce verification: `check_ajax_referer($action, $field)`.
- Capability check: `current_user_can($cap)` — **required for all handlers** (currently missing in several).
- Response: `wp_send_json_success()` / `wp_send_json_error()`.
- Input: `intval()`, `floatval()`, `sanitize_text_field()`, `array_map('intval', ...)`.

## REST API Conventions

- Namespace: `torob/v1`
- Authentication: `permission_callback` with `current_user_can()`.
- Input: `$request->get_json_params()`, sanitized with `esc_url_raw()`, `intval()`.
- Response: `rest_ensure_response()` or `WP_Error`.

## Cron Conventions

- Custom schedules registered via `cron_schedules` filter.
- Schedule key: `torob_custom_{job_id}`.
- Hook name: `torob_scraper_run_job_{job_id}`.
- Job data stored in option `torob_scraper_cron_jobs`.
- `sleep()` calls in cron handlers are a known performance concern (10s in `check_apply`).

## Logging

- Production log: `admin/torob-scraper-log.txt` (tab-separated, max 5000 lines, auto-trimmed to 4000).
- Debug log: `admin/torob-scraper-debug.txt` (only when `torob_scraper_debug_mode` is `'yes'`).
- Log format: `timestamp\toperation\turl_or_product\tservice\tstatus\tprice`
- **Do not inspect log file contents** as part of code analysis tasks.
```

---

## 10. Complete Proposed Skill Files and References

### 10.1 `.clinerules/skills/wordpress-development/SKILL.md`

```markdown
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
```

### 10.2 `.clinerules/skills/frontend-design/SKILL.md`

```markdown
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
```

### 10.3 `.clinerules/skills/git-workflow-and-reporting/SKILL.md`

```markdown
---
name: git-workflow-and-reporting
description: Mandatory Git workflow and task-reporting procedure for this project. Use at the start of every task to inspect Git state, handle branches safely, and produce the required end-of-task report.
---

# Git Workflow & Reporting

Operational procedure for applying the mandatory project rules in `.clinerules/project-rules.md`. **`project-rules.md` is the authoritative source.** This skill is the step-by-step "how."

## When to use this skill

- At the **start of every task** (before any change).
- Before creating or selecting a branch.
- Before committing or pushing (requires explicit owner authorization).
- When producing an end-of-task report.

## 1. Mandatory pre-task Git inspection

Before doing anything, inspect and record:

1. Current branch: `git branch --show-current`
2. Working tree: `git status`
3. Recent commits: `git --no-pager log --oneline -10`
4. Relevant decisions: `.clinerules/decisions.md`
5. Previous reports: `reports/` (check for related tasks)

**Report the current branch and working-tree status before proceeding.**

## 2. Branch rules

- **Never** work on `main`.
- **Never** switch branches without explicit authorization when the owner has specified a branch.
- Phase work → `phase-{N}-{slug}` from `main`.
- Maintenance/docs → `chore/{slug}` from `main`.
- See `references/branch-strategy.md` for full rules.

## 3. Safe handling of working-tree changes

- If `git status` shows uncommitted changes not part of the assigned task:
  - Do **not** discard, overwrite, or silently commit them.
  - Preserve them (stash or scope commits to authorized files only).
  - If safe separation is not possible, **stop and report the blocker**.

## 4. Commit preparation (requires explicit owner authorization)

- **Never commit automatically merely because a task is complete.**
- Review the **complete diff**: `git --no-pager diff` and `git --no-pager diff --staged`.
- Stage **only** authorized files: `git add <specific files>`.
- Check for secrets, credentials, temporary files.
- Use descriptive message: `type: description`.
- See `references/commit-conventions.md` for full rules.

## 5. Push (requires explicit owner authorization)

- **Never push without explicit authorization.**
- Push the task branch: `git push -u origin <branch>`.
- **Verify**: `git ls-remote origin <branch>`.
- **Never** claim a successful push without verification.
- If push fails: record the error, preserve local work, stop and report.

## 6. Report creation

- Create `reports/YYYY-MM-DD-{task-slug}.md` using `references/reporting-template.md`.
- The report must reflect **actual repository state and verified evidence**.
- Distinguish: Implemented / Tested / Verified / Not tested / Not verified.
- **Do NOT include a self-referential commit hash** (the report is part of the commit it describes).
- Include the branch name and base commit, but not the final commit hash of the commit that contains the report.

## 7. End-of-task verification

- Correct branch (or no branch change if not authorized).
- Only authorized files changed.
- Full diff reviewed; no secrets.
- Report accurate.
- Working tree status reported.

## 8. Mandatory stop conditions

After completing the assigned task:
1. Report the current Git state (branch, status).
2. Provide a concise completion summary.
3. **Stop** and wait for the project owner's next instruction.

Do **not** automatically commit, push, merge, or begin another task.

## 9. Rollback and recovery

- **Never** use `git reset --hard` without explicit authorization.
- **Never** use `git checkout -- <file>` to discard changes without explicit authorization.
- If a change needs to be reverted: use `git revert <commit>` (creates a new commit) or manually edit the file back.
- If the working tree is in an unexpected state: **stop and report** before taking any action.
- **Never** attempt to recover from a bad state by force-pushing or rewriting history.

## References

- `references/branch-strategy.md` — branch naming, base selection, isolation, protecting `main`.
- `references/commit-conventions.md` — commit messages, granularity, diff inspection, push verification.
- `references/reporting-template.md` — reusable end-of-task report template.
```

### 10.4 `.clinerules/skills/git-workflow-and-reporting/references/branch-strategy.md`

```markdown
# Branch Strategy

Mandatory branch rules for this project. Authoritative policy: `.clinerules/project-rules.md`.

## Branch naming

- **Phase branches:** `phase-{N}-{slug}` — one per independent project phase.
  - Examples: `phase-1-investigation`, `phase-2-architecture`.
- **Chore branches:** `chore/{slug}` — for maintenance and documentation tasks.
  - Examples: `chore/clinerules-memory-bank-init`, `chore/docs-audit`.
- Slugs are lowercase, hyphen-separated, and descriptive.

## Branch base selection

- Every new branch is created from the **latest `main`**.
- Run `git fetch origin` first, then create from local `main` (must match `origin/main`).
- Never base a branch on another feature/chore branch unless explicitly authorized.

## Branch ownership

- The project owner specifies which branch to work on.
- **Never switch branches** without explicit authorization when the owner has specified a branch.
- If no branch is specified, report the current branch and ask before creating one.

## Isolation of independent tasks

- Each independent task works on its **own** branch.
- A branch contains **only** the changes for its task.
- Do not mix unrelated work into a branch.

## Protecting `main`

- `main` always reflects the **last owner-approved state**.
- **Never** commit directly to `main`.
- **Never** merge into `main` without explicit project-owner authorization.
- A branch merges into `main` only after the task is complete **and** the owner has approved it.

## Handling existing branches and uncommitted changes

- **Never** modify, merge, rebase, reset, or delete an existing branch without explicit authorization.
- Before creating a branch, inspect `git status`. If there are uncommitted changes:
  - Preserve them (do not discard/overwrite).
  - Use `git stash push -m "pre-task: <task>"`, or scope commits to authorized files only.
  - If a safe separation is not possible, stop and report the blocker.

## Prohibited operations

- **Never** force-push (`git push --force` / `+ref`).
- **Never** delete branches without explicit authorization.
- **Never** reset, overwrite, or discard user changes.
- **Never** amend or rewrite published history.
- **Never** perform destructive operations (`reset --hard`, `clean -f`, `checkout --`) without explicit authorization.
- Do **not** create or merge a Pull Request unless explicitly requested.
```

### 10.5 `.clinerules/skills/git-workflow-and-reporting/references/commit-conventions.md`

```markdown
# Commit Conventions

Mandatory commit and push rules for this project. Authoritative policy: `.clinerules/project-rules.md`.

## Authorization requirement

- **Never commit automatically merely because a task is complete.**
- Committing requires explicit owner authorization.
- Pushing requires explicit owner authorization.

## Commit message structure

- Format: `type: description`
- `type` is lowercase:
  - `docs:` — documentation, rules, reports, decisions.
  - `chore:` — maintenance, tooling, repository setup.
  - `feat:` — new feature or functionality.
  - `fix:` — bug fix.
  - `test:` — test-related changes.
- `description` is a concise, imperative summary.
- Examples:
  - `docs: add clinerules and memory-bank proposal`
  - `chore: initialize memory-bank files`
  - `fix: add missing capability check to cron AJAX handlers`

## Commit granularity

- One logical change per commit.
- Group related files that serve a single purpose.
- Keep commits small and reviewable.
- Do not bundle unrelated changes.

## Diff inspection requirements

- Before committing, review the **complete** diff.
- Verify that **only authorized files** are staged.
- Stage specific files: `git add <file>` (avoid `git add -A`).

## Secret and credential checks

- Before committing, scan the diff for secrets, API keys, tokens, passwords.
- Check for temporary files, generated clutter, editor artifacts.
- If any are found, remove them and report.

## Push verification

- Push: `git push -u origin <branch>`.
- **Verify**: `git ls-remote origin <branch>`.
- **Never** claim a successful push without verification.

## Failure handling

If a push fails:
1. Record the **actual** error message.
2. Preserve the local work.
3. Do **not** change credentials or Git configuration.
4. Do **not** claim the task was pushed.
5. Stop and report.
```

### 10.6 `.clinerules/skills/git-workflow-and-reporting/references/reporting-template.md`

```markdown
# Reporting Template

Reusable end-of-task report template. Save each report as `reports/YYYY-MM-DD-{task-slug}.md`.

## Rules

- Never overwrite an earlier task report.
- Create a new report for each independent task.
- Reports must describe **actual** changes and evidence, not assumptions.
- Distinguish clearly: **Implemented / Tested / Verified / Not tested / Not verified**.
- **Do NOT include a self-referential commit hash.** The report is part of the commit it describes; the hash does not exist until the commit is made.
- Include the branch name and base commit hash (the commit the branch was based on).
- If a task is partially completed, clearly document what remains incomplete.

## Template

---

# {Task Title}

## 1. Date
{YYYY-MM-DD}

## 2. Executive Summary
{2–5 sentences: what was done, the outcome, and the current state.}

## 3. Task Scope
{What was in scope for this task.}

## 4. Authorized Work
{The specific work the project owner authorized.}

## 5. Files Created
- `{path}` — {purpose}
(Or "None.")

## 6. Files Modified
- `{path}` — {what changed and why}
(Or "None.")

## 7. Files Deleted
- `{path}` — {reason}
(Or "None.")

## 8. Detailed Changes
{Per-file or per-area description.}

## 9. Tests and Verification
{What verification was performed. Separate static / runtime / Git verification.}

## 10. Verified Results
- {Result} — {evidence}
(Label provenance: [STATIC CODE EVIDENCE], [LIVE-VERIFIED], etc.)

## 11. Not Verified / Limitations
- {Item} — {why it could not be verified}
(Or "None.")

## 12. Risks and Open Questions
- {Risk / question}
(Or "None.")

## 13. Scope Compliance
{Confirmation that only authorized work was performed.}

## 14. Git Information
- **Branch:** `{branch}`
- **Base branch:** `main`
- **Base commit:** `{hash}` (the commit main was at when the branch was created)
- **Working tree status:** {clean / N uncommitted files}
- **Committed:** {yes (hash) / no (awaiting authorization)}
- **Pushed:** {yes (verified via ls-remote) / no (awaiting authorization)}

## 15. Task Status
{e.g. "Complete. Awaiting owner review."}

## 16. Recommended Next Step
{The single recommended next step, pending owner authorization.}

## 17. Stop Confirmation
{Confirmation that work has stopped and is awaiting the project owner's next instruction.}
```

---

## 11. Complete Six-File Memory Bank Proposal

### 11.1 `memory-bank/projectbrief.md`

```markdown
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
```

### 11.2 `memory-bank/productContext.md`

```markdown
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
```

### 11.3 `memory-bank/activeContext.md`

```markdown
# Active Context

**Last updated:** 2026-12-26

## Current Phase

Phase 0 (Project Setup & Investigation) — in progress.

## Current Task

Revision of Cline Rules and Memory Bank proposal (this document).

## Proposed Decisions (pending owner approval)

- D01: Memory Bank uses 6 standard files.
- D02: No `declare(strict_types=1)`.
- D03: Test fixtures UNVERIFIED.
- D04: Loop-prevention rules mandatory.
- D05: No auto-commit or auto-push.

## Blockers

- Awaiting owner review and approval of this proposal.
- Test fixture authorization (P01) unresolved.
- `min-prices.php` disposition (P02) unresolved.

## Immediate Next Steps (pending owner approval)

1. Owner reviews this proposal.
2. Owner answers open questions (P01–P03).
3. On approval: implement the 12 rule/skill files + 6 memory-bank files.
4. Commit and push on `chore/clinerules-memory-bank-init` branch.

## Recent Changes

- 2026-12-26: Proposal revised (this document). Previous draft replaced.
```

### 11.4 `memory-bank/systemPatterns.md`

```markdown
# System Patterns

**Last verified:** 2026-12-26

## Architecture Overview

The plugin is a monolithic WordPress plugin with no OOP classes. All logic is in procedural functions organized by file.

```
Request → WordPress hooks → Plugin functions → WooCommerce API / HTTP / DB
```

## Component Responsibilities

| Component | File | Responsibility |
|-----------|------|---------------|
| Bootstrap | `torob-scraper.php` | Load files, register hooks, cron scheduling, admin menu |
| Price Fetcher | `includes/scraper.php` | HTTP proxy round-robin, failover, logging |
| Pricing Engine | `includes/functions-cron.php` | Calculate and apply suggested prices |
| Fallback Calc | `includes/pricing-helpers.php` | Default min price when none set |
| Bulk Min Prices | `includes/min-prices.php` | Bulk operations for min price setup |
| Product UI | `includes/meta-box.php` | WooCommerce product data tab |
| REST API | `includes/rest-api.php` | `POST /torob/v1/check` |
| CPT | `includes/lists-post-type.php` | `torob_scrap_list` post type |
| Dashboard | `admin/dashboard-page.php` | Main admin page (5 tabs) |
| AJAX Handlers | `admin/ajax-handler.php` | All `wp_ajax_` endpoints |
| Legacy Cron | `includes/updater.php` | Old auto-update (all products, no lists) |

## Data Flow: Price Check

```
User/Cron → torob_scraper_check_prices_for_ids($ids)
  → For each product with _torob_scraper_link:
    → torob_scraper_get_price($url)
      → Round-robin proxy services
      → GET {service}/api/proxy?url={torob_url}
      → Parse JSON response → int (Toman)
    → update_post_meta($id, '_torob_scraper_cheapest_price', $price)
```

## Data Flow: Price Apply

```
User/Cron → torob_scraper_apply_prices_for_ids($ids)
  → For each product:
    → Read: _torob_scraper_min_price, _torob_scraper_discount, _torob_scraper_cheapest_price
    → Guard: cheapest > 0 AND cheapest != current AND cheapest >= 0.8 * min
    → Calculate: suggested = max(min, cheapest - discount)
    → If currency-based (_mnswmc_active === 'yes'):
      → price_in_currency = round(suggested / rate, 2)
      → update_post_meta(_mnswmc_regular_price)
    → Else:
      → $product->set_regular_price($suggested)
      → $product->save()
    → Log to file
```

## Design Patterns

- **Round-robin with failover:** Proxy services tried in rotation; on failure, next service tried.
- **Guard condition:** 0.8× minimum price prevents catastrophic price drops.
- **Fallback minimum:** If no min price set, use percentage of current price.
- **Dual price storage:** Toman (integer) + currency (2-decimal string) kept in sync.
- **File-based logging:** Tab-separated, auto-trimmed at 5000 lines.
- **Option-based configuration:** All settings in WordPress options (no custom DB tables).
- **CPT for lists:** `torob_scrap_list` stores product ID arrays in post meta.

## Known Issues / Technical Debt

| Item | Evidence | Confidence |
|------|----------|-----------|
| Duplicated pricing logic in `functions-cron.php` and `ajax-handler.php` | Source comparison | VERIFIED |
| Missing capability checks in 7 AJAX handlers | Source audit (§2.7) | VERIFIED |
| Missing nonce in `torob_test_scraper_ajax` and `torob_scraper_delete_cron_job` | Source audit | VERIFIED |
| `sleep(10)` in cron `check_apply` action | `torob-scraper.php:122` | VERIFIED |
| `min-prices.php` required by ajax-handler but commented in main file | `torob-scraper.php:24`, `ajax-handler.php:763` | VERIFIED |
| Legacy `updater.php` (all products, no lists) may be dead code | Not referenced by cron system | UNVERIFIED |
| `get_page_by_title()` used for CPT (deprecated pattern) | `ajax-handler.php:340,474` | VERIFIED |
```

### 11.5 `memory-bank/techContext.md`

```markdown
# Technical Context

**Last verified:** 2026-12-26

## Verified Technical Environment

| Item | Value | Status |
|------|-------|--------|
| Platform | Linux | VERIFIED |
| IDE | VS Code | VERIFIED |
| Git repository | `https://github.com/ramin40686/ani-torob-scraper` | VERIFIED |
| Workspace path | `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project` | VERIFIED |
| PHP version | NOT VERIFIED | — |
| WordPress version | NOT VERIFIED | — |
| WooCommerce version | NOT VERIFIED | — |
| Active theme | NOT VERIFIED | — |
| WordPress Studio | Configured, availability NOT verified | — |
| Running site URL | NOT VERIFIED | — |

## Dependencies

| Dependency | Type | Required? | Evidence |
|------------|------|-----------|----------|
| WordPress | Core | Yes | All WP functions used |
| WooCommerce | Plugin | Yes | `wc_get_product()`, product data tabs |
| Navasan Currency (mnswmc) | Plugin | For currency features | `post_type='mnswmc'`, `_mnswmc_*` meta |
| Proxy service(s) | External HTTP | For price fetching | Configurable via option |
| jQuery | JS library | Yes (admin) | WP admin dependency |

## APIs Used

| API | Purpose | Source |
|-----|---------|--------|
| `wp_remote_get()` | HTTP requests to proxy services | `scraper.php:54` |
| `wc_get_product()` | WooCommerce product object | Multiple files |
| `WC_Product::set_regular_price()` | Update product price | `functions-cron.php`, `ajax-handler.php` |
| `WC_Product::get_children()` | Get variation IDs | `functions-cron.php:78` |
| `wp_schedule_event()` / `wp_unschedule_event()` | Cron scheduling | `torob-scraper.php`, `ajax-handler.php` |
| `register_rest_route()` | REST API endpoint | `rest-api.php:8` |
| `register_post_type()` | Custom post type | `lists-post-type.php:8` |
| `get_posts()` / `wp_insert_post()` / `wp_update_post()` | CPT CRUD | Multiple files |
| `$wpdb->get_results()` / `$wpdb->get_col()` / `$wpdb->get_row()` | Direct DB queries (static) | `dashboard-general-tab.php`, `ajax-handler.php`, `min-prices.php` |

## Compatibility Requirements

- PHP 7.0+ (static-code inference: null coalescing operator `??` observed; no arrow functions or spread operators).
- No `declare(strict_types=1)` in codebase.
- WooCommerce: uses stable product API (no beta features).
- Navasan: reads `_mnswmc_*` meta keys and `mnswmc` post type.
- WordPress: uses standard hooks, options API, transients API, cron API.

## Development & Testing Procedures

- **Static analysis:** Read source code, verify logic, check for errors.
- **Syntax check:** `php -l <file>` for PHP syntax validation.
- **Runtime testing:** Requires a running WordPress + WooCommerce site (NOT VERIFIED available).
- **AJAX testing:** Requires browser or WP-CLI with authenticated session.
- **Cron testing:** Requires WP-Cron to be active (real or simulated).
- **Do NOT inspect log file contents** as part of code analysis.

## Proxy Service Protocol

- **Request:** `GET {service_base_url}/api/proxy?url={urlencoded_torob_product_url}`
- **Headers:** `Accept: application/json`, `User-Agent: Mozilla/5.0...`
- **Timeout:** 15 seconds
- **Response (success):** `{"price": 12345}` (price in Toman, integer)
- **Response (failure):** Non-200 status, or JSON without valid `price` field
- **Service configuration:** Option `torob_scraper_crawl_services` (array of `{name, url, active}`)
- **The specific production proxy URL is NOT documented here** (it's a runtime configuration).
```

### 11.6 `memory-bank/progress.md`

```markdown
# Progress

**Last updated:** 2026-12-26

## Completed Work

| Date | Task | Branch | Status |
|------|------|--------|--------|
| 2026-12-26 | Cline Rules & Memory Bank proposal (revised) | `chore/phase-0-final-cleanup` | DRAFT — awaiting review |
| 2026-12-25 | Phase 0: Git bootstrap, plugin baseline, project rules finalized | `phase-0-final-cleanup` | COMPLETE (verified in Git history) |
| 2026-11-15 | Phase 0.2: Environment verification (global rule bank confirmed) | — | UNVERIFIED — referenced in existing `project-rules.md` from previous workspace; not supported by this repository's Git history (earliest commit: 2026-12-25) |
| 2026-11-15 | Phase 0.1: Initial workspace setup | — | UNVERIFIED — same as above |

## Pending Work

| Task | Priority | Blocker |
|------|----------|---------|
| Implement 12 rule/skill files | High | Owner approval of proposal |
| Create 6 memory-bank files | High | Owner approval of proposal |
| Fix missing capability checks in AJAX handlers | Medium | Separate task authorization |
| Fix missing nonce in 2 AJAX handlers | Medium | Separate task authorization |
| Resolve `min-prices.php` disposition | Low | Owner decision (P02) |
| Verify test fixtures (13143, 17028) | Low | Owner confirmation (P01) |

## Milestones

| Milestone | Status |
|-----------|--------|
| Project workspace initialized (repository created, plugin baseline committed) | ✅ Complete (verified: Git commit 2026-12-25) |
| Plugin source code in repository | ✅ Complete (verified: Git history) |
| Phase 0 project rules finalized | ✅ Complete (verified: Git commit 2026-12-25) |
| Cline rules and memory bank defined | 🔄 In progress (this proposal) |
| Phase 1: Investigation | ⏳ Not started |
| Phase 2: Architecture | ⏳ Not started |
| Phase 3: Implementation | ⏳ Not started |

## Important Historical Outcomes

- 2026-12-25: Repository initialized with plugin baseline, Phase 0 project rules, and Git bootstrap report (verified in Git history).
- 2026-11-15: Global rule bank at `/home/ramin/Documents/Cline/Rules/` confirmed working (5 files auto-loaded). **UNVERIFIED** — referenced in existing `project-rules.md` from previous workspace; not supported by this repository's Git history.
- 2026-12-26: Previous proposal draft had technical inaccuracies (admin-only claim, simplified pricing, unverified fixtures, incorrect PHP version claim). Corrected in this revision.
- Previous Cline task entered a prolonged repeated-tool-execution loop → loop-prevention rules proposed (D04).
```

---

## 12. Verified Facts, Owner-Confirmed Facts, Assumptions and Unverified Findings

### Verified Facts (directly supported by source code)

| # | Fact | Source |
|---|------|--------|
| V01 | Plugin name is "Torob Scraper", version 1.0.0 | `torob-scraper.php` header |
| V02 | Plugin uses `torob_scraper_` prefix for functions/options | All source files |
| V03 | Price fetching uses round-robin proxy with failover | `scraper.php:25-90` |
| V04 | Proxy protocol: `GET {url}/api/proxy?url={encoded}` | `scraper.php:50` |
| V05 | Price returned by proxy is in Toman (integer) | `scraper.php:84` (`intval($json['price'])`) |
| V06 | Suggested price formula: `max($min, $cheapest - $discount)` | `functions-cron.php:39` |
| V07 | Guard: `$cheapest >= 0.8 * $min` (20% safety margin) | `functions-cron.php:37` |
| V08 | Guard: `$cheapest != $product->get_regular_price()` (no-op if equal) | `functions-cron.php:36` |
| V09 | Currency products use `_mnswmc_regular_price` meta (not Woo price) | `functions-cron.php:51` |
| V10 | Currency conversion: `round($suggested / $rate, 2)` | `functions-cron.php:50` |
| V11 | Fallback min: `current_price × percent / 100` (default 99%) | `pricing-helpers.php:11` |
| V12 | Cron jobs stored in option `torob_scraper_cron_jobs` | `torob-scraper.php:77` |
| V13 | Custom cron intervals via `cron_schedules` filter | `ajax-handler.php:648-670` |
| V14 | CPT `torob_scrap_list` (non-public, no UI) | `lists-post-type.php:8-18` |
| V15 | REST endpoint: `POST /torob/v1/check` with `edit_products` capability | `rest-api.php:8-12` |
| V16 | 15 AJAX handlers in `ajax-handler.php` | Source count |
| V17 | 7 AJAX handlers missing capability checks | Source audit (§2.7) |
| V18 | 2 AJAX handlers missing nonce checks | Source audit (§2.7) |
| V19 | `sleep(10)` in `check_apply` cron action | `torob-scraper.php:122` |
| V20 | Log file auto-trimmed at 5000 lines | `scraper.php:111-118` |
| V21 | Plugin registers admin menu under WooCommerce | `torob-scraper.php:64-73` |
| V22 | `min-prices.php` required by `ajax-handler.php:763` | Source |
| V23 | `min-prices.php` commented out in main plugin file | `torob-scraper.php:24` |
| V24 | Plugin removes WP admin footer text | `torob-scraper.php:157-161` |
| V25 | `updater.php` contains legacy `torob_scraper_run_auto_update()` | `updater.php:10` |
| V26 | Dashboard has 5 tabs: General, Crawler, Products, Logs, Help | `dashboard-page.php:280-285` |
| V27 | Assets loaded conditionally (dashboard hook, product edit hook) | `torob-scraper.php:26-40`, `meta-box.php:160-184` |
| V28 | `get_page_by_title()` used for CPT operations (deprecated) | `ajax-handler.php:340,474` |
| V29 | All `$wpdb` queries use static table names (no user input in SQL) | Source audit |
| V30 | Plugin uses `wp_remote_get()` with 15s timeout | `scraper.php:54-55` |

### Owner-Confirmed Facts

| # | Fact | Confirmation |
|---|------|-------------|
| O01 | Project owner is Ramin Naeemi | Plugin header, repository ownership |
| O02 | Repository is `https://github.com/ramin40686/ani-torob-scraper` | Existing `project-rules.md` |
| O03 | Workspace is the repo's working copy | Existing `project-rules.md` |
| O04 | Languages: Persian (default) and English | Existing `project-rules.md` |
| O05 | Must remain compatible with Navasan/Navasan Lite | Existing `project-rules.md` |

### Assumptions

| # | Assumption | Basis | Risk if Wrong |
|---|-----------|-------|---------------|
| A01 | The proxy service returns prices in Toman | Code uses `intval()` and stores as Toman elsewhere | Low — would be obvious in testing |
| A02 | The Navasan plugin is installed on the target site | Code references `mnswmc` post type and meta | Medium — currency features would fail |
| A03 | The plugin is intended for a single-site installation | No multisite code | Low |
| A04 | The `updater.php` legacy function is not actively used | Not referenced by cron system | Low — dead code |

### Unverified Findings

| # | Item | What's Needed |
|---|------|---------------|
| U01 | PHP version on target site | Check `php -v` or WP admin |
| U02 | WordPress version on target site | Check WP admin or `wp --version` |
| U03 | WooCommerce version on target site | Check WP admin |
| U04 | Active theme on target site | Check WP admin |
| U05 | Whether the plugin is currently active | Check `wp plugin list` |
| U06 | Whether test fixtures 13143/17028 still exist | Check `wp post get 13143` |
| U07 | Whether the proxy service is currently operational | Test with a known Torob URL |
| U08 | Whether WordPress Studio site is running | `site_info` MCP call |
| U09 | Production proxy service URL(s) | Check option `torob_scraper_crawl_services` |
| U10 | Whether `updater.php` is called by any external cron | Check WP-Cron events |

---

## 13. Open Questions

| # | Question | Context | Impact |
|---|----------|---------|--------|
| P01 | Are product IDs 13143 and 17028 still valid and authorized for testing? | Previous `project-rules.md` listed them but the "Permanent testing authorization" section was empty (just dashes). Cannot infer permission. | Blocks any testing work on these products. |
| P02 | What is the disposition of `includes/min-prices.php`? | It's required by `ajax-handler.php:763` (so it IS loaded) but commented out in the main plugin file (`torob-scraper.php:24`). Is this intentional? Should it be uncommented in the main file or the require in ajax-handler removed? | Affects code clarity and maintenance. |
| P03 | Is the Navasan (mnswmc) currency plugin a hard requirement or optional? | Code assumes it exists for currency features. If it's not installed, currency-related code paths are inactive but the `$wpdb` queries for `mnswmc` post type would return empty results. | Affects documentation and error handling. |
| P04 | Should the `wcpm_` prefix be renamed? | The task mentions `wcpm_` rename but no `wcpm_` prefix was found in the current source. The prefix is `torob_scraper_`. Is this a leftover from a previous project? | Clarification only — no action needed if confirmed not applicable. |
| P05 | Is there a `PROJECT-ROADMAP.md` that defines phases? | `project-rules.md` references it but it was not found in the workspace. | Affects phase discipline rules. |
| P06 | Should the `docs/` directory be created? | The git-workflow skill references `docs/PROJECT-ROADMAP.md`. No `docs/` directory exists. | Affects documentation structure. |

---

## 14. Post-Approval Implementation Plan

> **This plan is a proposal only.** Implementation requires explicit owner approval in a separate task. This document does NOT authorize any of the following.

### Prerequisites
- Owner approves this proposal.
- Owner answers open questions P01–P06 (or defers them).
- Owner authorizes the implementation task with explicit scope and branch strategy.

### Mandatory Conditions (apply to all implementation steps)

1. Owner approval of this proposal is **not** automatic authorization to implement every item.
2. Implementation requires a **separate, explicit task authorization** specifying scope.
3. The owner must approve the implementation scope and branch strategy before work begins.
4. Cline must **not** switch branches without explicit authorization.
5. Cline must **not** commit, push, merge, force-push, amend published history, or perform destructive Git operations without explicit authorization.
6. Creating a branch from `main` must **not** be treated as automatic permission to switch to it.
7. Completing one implementation phase does **not** authorize the next phase.
8. No implementation may begin automatically after this documentation task.

### Steps

| Step | Action | Branch | Files Affected |
|------|--------|--------|----------------|
| 1 | Create branch `chore/clinerules-memory-bank-init` from `main` (requires owner authorization to create AND switch) | — | — |
| 2 | Create `memory-bank/` directory | `chore/clinerules-memory-bank-init` | 6 new files |
| 3 | Write 6 memory-bank files (§11) | same | `memory-bank/*.md` |
| 4 | Replace 4 empty `.clinerules` files (§4, §5, §6, §7, §8, §9) | same | 4 files modified |
| 5 | Update 2 populated `.clinerules` files (§4, §5) | same | 2 files modified |
| 6 | Update 3 skill files (§10.1, §10.2, §10.3) | same | 3 files modified |
| 7 | Update 3 skill reference files (§10.4, §10.5, §10.6) | same | 3 files modified |
| 8 | Verify: all 18 files present, no other files changed | same | — |
| 9 | Commit (requires separate owner authorization) | same | — |
| 10 | Push (requires separate owner authorization) | same | — |
| 11 | Write task report | same | `reports/` |

### What This Does NOT Authorize

- Creating the actual `memory-bank/` directory (until Step 2 is authorized).
- Replacing `.clinerules` files (until Step 4-5 are authorized).
- Modifying plugin code.
- Modifying README or screenshots.
- Running tests against a production store.
- Committing, pushing, merging, force-pushing, amending, or any destructive Git operation (each requires separate explicit authorization).
- Switching branches (requires explicit authorization).
- Beginning any subsequent phase or task automatically.

---

## 15. Source References

All paths relative to workspace root: `plugin/Ani-torob-scraper/`

| # | File | Lines Referenced | Purpose |
|---|------|-----------------|---------|
| S01 | `torob-scraper.php` | 1-161 | Plugin header, constants, hooks, cron, admin menu, activation |
| S02 | `includes/scraper.php` | 1-210 | Price fetching, round-robin, failover, logging |
| S03 | `includes/updater.php` | 1-28 | Legacy auto-update function |
| S04 | `includes/functions-cron.php` | 1-233 | Core pricing logic (apply/check) |
| S05 | `includes/pricing-helpers.php` | 1-16 | Fallback min price calculation |
| S06 | `includes/min-prices.php` | 1-197 | Bulk min price operations, currency rate |
| S07 | `includes/meta-box.php` | 1-185 | WooCommerce product data tab |
| S08 | `includes/rest-api.php` | 1-31 | REST endpoint |
| S09 | `includes/lists-post-type.php` | 1-60 | CPT registration |
| S10 | `admin/dashboard-page.php` | 1-378 | Main dashboard, form handling, settings |
| S11 | `admin/dashboard-general-tab.php` | 1-256 | General settings UI, cron job UI |
| S12 | `admin/ajax-handler.php` | 1-812 | All AJAX handlers |
| S13 | `.clinerules/project-rules.md` | 1-226 | Current project rules |
| S14 | `.clinerules/environment.md` | 1-28 | Current environment file |
| S15 | `.clinerules/decisions.md` | (empty) | Current decisions file |
| S16 | `.clinerules/project-context.md` | (empty) | Current context file |
| S17 | `.clinerules/technical-conventions.md` | (empty) | Current conventions file |
| S18 | `.clinerules/memory-bank.md` | (empty) | Current memory-bank file |
| S19 | `.clinerules/skills/wordpress-development/SKILL.md` | 1-23 | Current WP dev skill |
| S20 | `.clinerules/skills/frontend-design/SKILL.md` | 1-70 | Current frontend skill |
| S21 | `.clinerules/skills/git-workflow-and-reporting/SKILL.md` | 1-100 | Current git skill |
| S22 | `.clinerules/skills/git-workflow-and-reporting/references/branch-strategy.md` | 1-46 | Branch strategy reference |
| S23 | `.clinerules/skills/git-workflow-and-reporting/references/commit-conventions.md` | 1-55 | Commit conventions reference |
| S24 | `.clinerules/skills/git-workflow-and-reporting/references/reporting-template.md` | 1-86 | Reporting template reference |

---

*End of proposal. Awaiting owner review and explicit approval.*
