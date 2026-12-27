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

- Phases are defined in `PROJECT-ROADMAP.md` at the repository root (authoritative).
- Roadmap entries describe approved plans and do not independently authorize execution.
- **Do not advance to the next phase without explicit owner approval.**
- No implementation before architecture approval.
- No speculative code changes.
- Cline must stop after completing the assigned task and wait for the owner's next instruction.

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

## Novamira CLI — Production WordPress Rules

Novamira CLI is the preferred integration for remote WordPress operations against the production site. It is **not** a replacement for local source-code analysis or Git-based development.

These rules are **mandatory**:

1. **Verify before use:** Before using Novamira in a new task that depends on live WordPress access, verify connection status with `novamira doctor --json`.
2. **Discover abilities first:** Discover and inspect the relevant available abilities before using them. Do not invent command syntax.
3. **Prefer read-only:** Prefer read-only operations for discovery, inspection, and auditing.
4. **Ability ≠ authorization:** Never assume that the availability of an ability constitutes authorization to execute it.
5. **Follow documented boundaries:** Follow the specific authorization boundaries documented in the Memory Bank and the current task.
6. **Explicit authorization required:** Ask for explicit owner authorization before operations outside an already approved scope.
7. **No bulk or site-wide operations:** Do not execute bulk operations, unrestricted Cron jobs, site-wide synchronization, database-wide changes, or configuration changes without separate authorization.
8. **No plugin management:** Do not install, deactivate, delete, or update plugins without explicit authorization.
9. **Credential security:** Do not expose OAuth tokens, credentials, or private authentication files in reports, terminal output, Git, or project documentation.
10. **No rule bypass:** Do not use Novamira to bypass existing project rules or task-specific restrictions.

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
| Simple fixture | 13143 | OWNER-CONFIRMED — AUTHORIZED FOR TESTING AND DATA MODIFICATION |
| Variable fixture | 17028 | OWNER-CONFIRMED — AUTHORIZED FOR TESTING AND DATA MODIFICATION |

> **Restriction:** This authorization applies **only** to the two product IDs listed above. It does not extend to other products, bulk operations, site-wide operations, or unrelated production changes.

These two product IDs have been explicitly confirmed by the owner. Testing and data modification are authorized for product IDs 13143 and 17028 only. No authorization is granted for any other product or for bulk, site-wide, or unrelated production operations. **Never infer permission to access or modify a production store.**

## Reasoning Policy

- **Routine implementation tasks:** implement the most likely correct solution immediately.
- **Extended reasoning only for:** debugging unknown issues, architecture decisions, security reviews, complex workflows.
- **Priority order:** 1. Correctness · 2. WordPress standards · 3. Security · 4. Maintainability · 5. Performance · 6. Brevity.
