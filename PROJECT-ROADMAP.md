# Ani Torob Scraper — Project Roadmap

**Repository:** `ramin40686/ani-torob-scraper`  
**Production site:** `https://torobbaza.ir`  
**Roadmap authority:** Project owner  
**Last updated:** 2026-12-28

---

## 1. Purpose and Governance

This document is the authoritative roadmap for the Ani Torob Scraper project.

It defines project phases, their objectives, scope boundaries, execution order, deliverables, and completion criteria.

It is intended to keep the project owner, ChatGPT, and Cline aligned throughout the project lifecycle.

### 1.1 Authority

- The project owner has final authority over scope, architecture, implementation, and phase transitions.
- This roadmap defines the approved plan, not blanket execution authorization.
- Cline must execute only the task explicitly assigned by the project owner.
- A phase or stage must not begin merely because it appears in this roadmap.
- Completing a stage does not automatically authorize the next stage.
- Any scope expansion requires explicit owner approval.

### 1.2 Source of Truth

Use the following evidence hierarchy:

1. Current plugin source code
2. Git history and current repository state
3. Verified audit reports
4. Memory Bank
5. This roadmap for planned work and phase governance
6. Assumptions

The roadmap describes intended work. It must never be treated as evidence that an implementation, test, or verification has already occurred.

---

## 2. Project Objectives

The project aims to improve the existing Torob Scraper WordPress/WooCommerce plugin through controlled technical investigation, architecture review, security assessment, and subsequently approved remediation.

The main objectives are:

1. Identify functional defects and incorrect business logic.
2. Review WordPress and WooCommerce API usage.
3. Identify security vulnerabilities and missing access controls.
4. Verify pricing calculations and product-type handling.
5. Verify Navasan and Navasan Lite integration behavior.
6. Review hooks, AJAX, REST API, and WP-Cron behavior.
7. Identify performance problems, duplicated logic, and unnecessary code.
8. Improve maintainability and compatibility without breaking established functionality.
9. Establish a verifiable testing and release process.

The work must preserve the plugin's intended business behavior unless the owner explicitly approves a change.

---

# 3. Phase Overview

| Phase | Name | Primary Objective | Status |
|---|---|---|---|
| 0 | Repository Bootstrap and Baseline | Establish Git repository, original source baseline, and project rules | COMPLETE |
| 1 | Rules and Memory Bank | Establish Cline rules, project context, and operating procedures | COMPLETE |
| 2 | Technical Source-Code Audit | Perform a comprehensive read-only technical audit | COMPLETE (all 6 stages + final report, 83 findings) |
| 3 | Architecture and Remediation Design | Define approved target architecture and prioritized fixes | IN PROGRESS (plan drafted, awaiting owner review) |
| 4 | Implementation and Refactoring | Implement approved fixes in controlled increments | NOT STARTED |
| 5 | Verification and Regression Testing | Verify functionality, security, compatibility, and regression behavior | NOT STARTED |
| 6 | Release Preparation | Prepare a reviewed, documented, and deployable release | NOT STARTED |

Only Phase 2 is currently authorized for planning and execution. Later phases require separate owner approval.

---

# 4. Phase 2 — Technical Source-Code Audit

## 4.1 Objective

Perform a comprehensive, evidence-based, read-only review of the existing plugin source code.

The purpose is to understand the actual implementation, identify defects and risks, and produce a prioritized technical assessment.

Phase 2 does not include implementing fixes or modifying production data.

## 4.2 Audit Scope

### A. Architecture and Source Inventory

Inspect:

- Plugin bootstrap and initialization.
- Include/require relationships and loading order.
- Admin and shared module dependencies.
- Function and class responsibilities.
- Data flow between modules.
- Product metadata and option usage.
- AJAX, REST, and Cron execution paths.
- Activation and deactivation behavior.
- Potentially duplicated, obsolete, or unreachable code.

Deliverable: verified source inventory and architecture map.

### B. Security Audit

Inspect:

- Authentication and authorization.
- Capability checks.
- Nonce creation and verification.
- AJAX handler protection.
- REST permission callbacks.
- Input validation and sanitization.
- Output escaping.
- SQL query safety and `$wpdb->prepare()` usage.
- HTTP request validation, redirects, and SSRF exposure.
- File access and filesystem operations.
- Product-price update authorization.
- Data integrity and privilege boundaries.

Every finding must include a concrete execution scenario and evidence.

### C. Business Logic and Pricing Audit

Trace the complete pricing workflow:

1. Retrieve the Torob product price.
2. Process proxy responses.
3. Validate and normalize retrieved prices.
4. Determine the applicable minimum price.
5. Apply competitive discount calculations.
6. Apply the minimum-price floor.
7. Evaluate the 20% minimum-price guard.
8. Calculate the final suggested price.
9. Apply the price to the appropriate WooCommerce product object.

Review:

- Simple products.
- Variable products.
- Individual variations.
- Parent and variation price relationships.
- Toman-priced products.
- Currency-based products.
- Toman/Rial assumptions.
- Rounding and numeric precision.
- Zero, negative, malformed, and stale prices.
- Proxy failures and incomplete responses.
- Manual versus scheduled price updates.
- Consistency between different execution paths.

Do not assume documented formulas or behavior are implemented correctly. Verify them against source code.

### D. Hooks, AJAX, REST, and Cron Audit

Inspect:

- Hook registration and execution order.
- Hook priorities and dependencies.
- AJAX actions and their handlers.
- REST route registration and permissions.
- Cron schedules and callbacks.
- Duplicate or overlapping scheduled jobs.
- Job locking and concurrency.
- Long-running operations.
- Error handling and retry behavior.
- Activation/deactivation cleanup.
- Product updates triggered by each execution path.

### E. Integrations and Compatibility Audit

Verify:

- Navasan integration.
- Navasan Lite integration.
- Plugin detection and dependency handling.
- Metadata and post-type assumptions.
- Hooks and APIs used by each integration.
- Behavior when neither currency plugin is installed.
- Behavior when either currency plugin is installed.
- WordPress compatibility assumptions.
- WooCommerce API usage.
- PHP syntax and compatibility requirements.

The owner-approved integration contract is:

- Navasan and Navasan Lite are alternative integrations.
- Neither is required for Toman-only operation.
- Torob Scraper updates the foreign-currency product price.
- The active currency plugin is responsible for applying the corresponding Toman price.
- Compatibility with both alternatives must be verified independently.

### F. Performance and Code Quality Audit

Inspect:

- Duplicate or redundant logic.
- Inefficient database queries.
- Unnecessary product object creation.
- Repeated metadata reads.
- HTTP request frequency and timeouts.
- Loops and nested processing.
- Cron execution cost.
- Unnecessary delays such as `sleep()`.
- Cache and transient usage.
- Memory consumption risks.
- Asset loading and dependencies.
- WordPress Coding Standards.
- Maintainability and separation of responsibilities.

Do not refactor during this phase.

## 4.3 Mandatory Preservation Rule

`plugin/Ani-torob-scraper/includes/min-prices.php` must be preserved.

- Do not delete it.
- Do not classify it as unused based only on bootstrap inclusion patterns.
- Trace its actual inclusion and call chain.
- Document its responsibilities and dependencies.
- Any proposed change must be deferred to a separately approved implementation task.

## 4.4 Audit Stages

Phase 2 is divided into six sequential stages.

### Stage 2.1 — Source Inventory and Architecture Mapping

Tasks:

- Verify repository and working-tree state.
- Inventory plugin source files.
- Identify bootstrap and module loading order.
- Map functions, classes, and dependencies.
- Trace major execution paths.
- Identify relevant source files for subsequent audit stages.
- Verify whether referenced project documentation exists.
- Record initial technical uncertainties without prematurely classifying them as defects.

Deliverable:

`reports/audits/2026-12-27-source-inventory.md`

Completion criteria:

- Source inventory is complete.
- Main architecture and module relationships are documented.
- Relevant entry points are identified.
- Unverified assumptions are explicitly labeled.
- No source code or production data has been changed.

**Stop after Stage 2.1 for owner review and approval.**

**Status: COMPLETE (2026-12-27).** Report: `reports/audits/2026-12-27-source-inventory.md`.

#### Stage 2.1 Findings Carried Forward

The following Stage 2.1 observations are explicitly mapped to subsequent stages. They are inputs, not conclusions — each must be independently verified in its assigned stage.

| Finding (Stage 2.1) | Carried to Stage |
|----------------------|-----------------|
| 7 AJAX handlers missing capability checks; 1 missing nonce; 1 missing both | **2.2** — Security Audit |
| `$wpdb` queries without `prepare()` (static SQL, low risk) | **2.2** — Security Audit |
| `$_POST` without `wp_unslash()` in multiple files | **2.2** — Security Audit |
| Log files in plugin `admin/` directory (potentially web-accessible) | **2.2** — Security Audit |
| Test-scraper AJAX endpoint (`torob_test_scraper_ajax`) — separate assessment | **2.2** — Security Audit |
| Price formula duplicated in 5+ locations with inconsistent guard conditions | **2.3** — Business Logic & Pricing Audit |
| Simple, variable, and individual variation pricing paths | **2.3** — Business Logic & Pricing Audit |
| Toman and foreign-currency pricing paths | **2.3** — Business Logic & Pricing Audit |
| Minimum-price fallback and competitive discount edge cases | **2.3** — Business Logic & Pricing Audit |
| Consistency between displayed suggested prices and actually applied prices | **2.3** — Business Logic & Pricing Audit |
| 4 AJAX actions in `admin-scripts.js` with no server handler | **2.4** — Hooks, APIs & Cron Audit |
| Legacy daily cron (`torob_scraper_cron_event`) scheduled but no callback registered | **2.4** — Hooks, APIs & Cron Audit |
| List-based cron job registration, execution, and cleanup | **2.4** — Hooks, APIs & Cron Audit |
| `sleep(10)` in `check_apply` | **2.4** — Hooks, APIs & Cron Audit |
| Hook registration and lifecycle correctness | **2.4** — Hooks, APIs & Cron Audit |
| Navasan and Navasan Lite integration behavior | **2.5** — Integrations & Compatibility Audit |
| Shared and alternative integration behavior | **2.5** — Integrations & Compatibility Audit |
| External options, metadata, currency-rate lookup, and CPT dependencies | **2.5** — Integrations & Compatibility Audit |
| Toman-only operation when neither currency plugin is installed | **2.5** — Integrations & Compatibility Audit |
| Foreign-currency behavior when either supported integration is active | **2.5** — Integrations & Compatibility Audit |
| Redundant file loading (e.g. `scraper.php` loaded both in bootstrap and via `function_exists`) | **2.6** — Performance, Code Quality & Consolidated Report |
| Duplicate function definitions | **2.6** — Performance, Code Quality & Consolidated Report |
| Repeated price and currency lookup logic | **2.6** — Performance, Code Quality & Consolidated Report |
| Large procedural files and mixed responsibilities | **2.6** — Performance, Code Quality & Consolidated Report |
| Unreachable or obsolete code (after confirming actual reachability) | **2.6** — Performance, Code Quality & Consolidated Report |
| Inconsistent debug-mode value handling (`false`, `'yes'`, `'1'`) | **2.6** — Performance, Code Quality & Consolidated Report |
| Expensive database operations and unnecessary work during admin requests | **2.6** — Performance, Code Quality & Consolidated Report |
| Log-related file I/O behavior (source-code inspection only) | **2.6** — Performance, Code Quality & Consolidated Report |

### Stage 2.2 — Security Audit

Tasks:

- Inspect all relevant security boundaries.
- Complete review of all 15 registered AJAX handlers: nonce verification and capability authorization for each.
- Separate assessment of the test-scraper AJAX endpoint (`torob_test_scraper_ajax`).
- Review REST API permission callbacks and request validation.
- Trace input-to-output and input-to-database paths.
- Input validation, sanitization, and output escaping.
- SQL query safety and `$wpdb` usage (including queries without `prepare()`).
- Assess HTTP and filesystem risks (including log file location).
- Evidence-based severity and exploitability assessment for each finding.
- Record evidence and reproducible scenarios.

Deliverable:

`reports/audits/2026-12-27-security-audit.md`

Completion criteria:

- Security-sensitive entry points have been reviewed.
- Findings include exact source references.
- Unverified risks are distinguished from confirmed vulnerabilities.

### Stage 2.3 — Business Logic and Pricing Audit

Tasks:

- Trace pricing calculations end to end.
- Examine all five or more identified price-formula locations and their differences in guard conditions and resulting behavior.
- Compare manual, AJAX, and Cron execution paths.
- Verify product-type handling: simple products, variable products, and individual variations.
- Verify minimum-price and discount behavior, including minimum-price fallback.
- Examine competitive discount and cheapest-price edge cases.
- Review Toman and foreign-currency pricing paths.
- Verify consistency between displayed suggested prices and actually applied prices.
- Examine edge cases and failure handling.
- Do not assume that identical formulas are necessarily the correct solution. Establish the intended business behavior first.

Deliverable:

`reports/audits/2026-12-27-business-logic-audit.md`

Completion criteria:

- Main pricing paths are documented.
- Calculations are supported by source evidence.
- Inconsistencies and unresolved assumptions are recorded.

### Stage 2.4 — Hooks, APIs, and Cron Audit

Tasks:

- Review WordPress and WooCommerce hooks.
- Review AJAX registration and execution, including the four AJAX actions referenced in `admin-scripts.js` for which no server handler was identified.
- Review REST routes and permissions.
- Review legacy daily Cron scheduling (`torob_scraper_cron_event`) and callback registration.
- Review list-based Cron job registration, execution, and cleanup.
- Assess the `sleep(10)` operation in `check_apply`.
- Review hook registration and lifecycle correctness.
- Trace relevant execution order and dependencies.

Deliverable:

`reports/audits/2026-12-27-hooks-api-cron-audit.md`

Completion criteria:

- Relevant hooks and entry points are mapped.
- Scheduling and execution risks are documented.
- Duplicate or conflicting execution paths are identified where supported by evidence.

### Stage 2.5 — Integrations and Compatibility Audit

Tasks:

- Review Navasan integration logic.
- Review Navasan Lite integration logic.
- Document shared and alternative integration behavior.
- Verify external options, metadata, currency-rate lookup, and CPT dependencies.
- Verify Toman-only operation when neither currency plugin is installed.
- Verify foreign-currency behavior when either supported integration is active.
- Verify assumptions about metadata, hooks, and product price updates.
- Review PHP, WordPress, and WooCommerce compatibility claims.
- Reconcile conflicting compatibility documentation.
- Preserve the existing owner decisions concerning these integrations (P03).

Deliverable:

`reports/audits/2026-12-27-integrations-compatibility-audit.md`

Completion criteria:

- Integration contracts are documented from source evidence.
- Compatibility claims are classified as verified or unverified.
- Missing runtime verification is clearly identified.

**Stop after Stage 2.5 for owner review and approval.**

**Status: COMPLETE (2026-12-27).** Report: `reports/audits/2026-12-27-integrations-compatibility-audit.md`.

### Stage 2.6 — Performance, Code Quality, and Consolidated Report

Tasks:

- Review performance and maintainability.
- Identify redundant file loading (e.g. `scraper.php` loaded both in bootstrap and via `function_exists`).
- Identify duplicate function definitions.
- Identify repeated price and currency lookup logic.
- Assess large procedural files and mixed responsibilities.
- Identify unreachable or obsolete code, after confirming actual reachability.
- Document inconsistent debug-mode value handling (`false`, `'yes'`, `'1'`).
- Identify expensive database operations and unnecessary work during admin requests.
- Review log-related file I/O behavior through source-code inspection only (do not open or inspect actual log files).
- Consolidate findings from all preceding stages.
- Remove duplicate findings.
- Assign severity and confidence.
- Prioritize recommended remediation.
- Identify dependencies between proposed fixes.
- Separate immediate risks from architectural improvements.

Deliverables:

- `reports/audits/2026-12-27-performance-quality-audit.md`
- `reports/audits/2026-12-27-technical-audit-final-report.md`

Completion criteria:

- All six audit areas have been addressed.
- Findings are consolidated and prioritized.
- Every significant finding has source evidence.
- No unverified finding is presented as a confirmed defect.
- The final report includes a clear recommendation for Phase 3.
- No source-code remediation has been performed.

## 4.5 Finding Classification

Every finding in the audit must include:

| Field | Requirement |
|---|---|
| ID | Unique identifier, e.g. SEC-001 or PRICE-001 |
| Severity | Critical / High / Medium / Low / Informational |
| Confidence | VERIFIED / PROBABLE / UNVERIFIED |
| Location | Exact file and line range |
| Evidence | Relevant source-code behavior |
| Scenario | How the issue can occur |
| Impact | Technical or business consequence |
| Recommendation | Proposed remediation |
| Dependencies | Related findings or required decisions |

Severity and confidence must remain separate.

A high-impact possibility is not automatically a verified vulnerability.

## 4.6 Phase 2 Restrictions

The entire Phase 2 audit is read-only.

The following actions are prohibited:

- Modifying, deleting, or refactoring plugin source code.
- Changing production WordPress settings.
- Installing, updating, activating, or deactivating plugins.
- Executing Cron jobs.
- Running bulk operations or site-wide synchronization.
- Modifying products or database records.
- Performing production tests.
- Installing new dependencies.
- Committing or pushing changes without explicit authorization.
- Merging branches.
- Inspecting plugin log file contents.

### Absolute Log Restriction

Plugin log file contents must never be opened, read, searched, scanned, indexed, summarized, or otherwise inspected.

This restriction applies even if log files appear relevant to a technical finding.

### Production Access

Static source-code analysis must use the local Git repository.

Novamira must not be used merely because it is available. Any live-site investigation requires a separate justification, discovery of the relevant read-only abilities, and explicit owner authorization.

### Test Fixtures

Product IDs `13143` and `17028` are owner-authorized for testing and product-data modification in a separately assigned task.

That authorization does not make product testing part of Phase 2.

No other product IDs are authorized by that decision.

## 4.7 Execution and Loop-Prevention Rules

All existing `.clinerules` execution controls remain mandatory.

In addition:

- Execute one audit stage at a time.
- Do not launch the entire audit as one autonomous task.
- Use bounded commands and bounded output.
- Do not create recursive or repetitive scan scripts.
- Do not repeatedly inspect the same files without a new reason.
- Do not use background polling or unbounded retries.
- Stop after two failed attempts at the same operation.
- Stop immediately if repeated tool execution produces no observable progress.
- Stop after 30 minutes of active tool execution and report progress.
- Do not automatically escalate a failed scan into a larger scan or script.
- Do not commit or push automatically.

## 4.8 Phase 2 Overall Exit Criteria

Phase 2 is complete only when:

1. All six audit stages are completed.
2. All expected reports exist.
3. The final report consolidates and prioritizes findings.
4. Important findings include exact source evidence.
5. Confidence and severity are assigned consistently.
6. Unverified items and runtime-testing requirements are clearly separated.
7. No unauthorized source, production, or data changes occurred.
8. The project owner has reviewed the final report.

Phase 2 completion does not authorize implementation.

---

# 5. Phase 3 — Architecture and Remediation Design

**Status:** IN PROGRESS — plan drafted and source-code verified at `reports/design/architecture-and-remediation-plan.md` (19 sections, ~1655 lines). Awaiting owner review and approval.

Objective:

Convert verified Phase 2 findings into an approved technical design.

Expected activities:

- Group related findings into remediation workstreams.
- Identify root causes rather than treating symptoms independently.
- Define target module responsibilities.
- Define pricing and currency integration contracts.
- Define security-control requirements.
- Define compatibility targets.
- Evaluate backward compatibility and migration risks.
- Prioritize fixes by severity, business impact, and dependency.
- Define implementation sequence and verification strategy.

Expected deliverable:

`reports/design/architecture-and-remediation-plan.md`

Exit criteria:

- Target architecture is documented.
- Proposed changes are mapped to verified audit findings.
- Risks and compatibility implications are documented.
- The project owner explicitly approves the design.

No implementation is authorized by this phase description alone.

---

# 6. Phase 4 — Implementation and Refactoring

**Status:** NOT STARTED — requires separate owner approval.

Objective:

Implement approved changes in small, independently reviewable increments.

Principles:

- One workstream or bounded change set at a time.
- Minimal diffs.
- Preserve established behavior unless explicitly changed.
- Follow WordPress Coding Standards.
- Maintain security boundaries.
- Avoid unnecessary dependencies.
- Preserve `includes/min-prices.php` unless a specific change is approved.
- Keep production operations separate from local source-code implementation.
- No automatic deployment.

Each implementation task must define:

- Authorized files and scope.
- Expected behavior.
- Acceptance criteria.
- Tests required.
- Rollback considerations.
- Documentation updates.

---

# 7. Phase 5 — Verification and Regression Testing

**Status:** NOT STARTED — requires separate owner approval.

Objective:

Verify the approved implementation against functional, security, compatibility, and regression requirements.

Potential verification areas:

- PHP syntax and static analysis.
- WordPress and WooCommerce behavior.
- Simple and variable products.
- Individual variations.
- Minimum-price and discount calculations.
- Toman-only operation.
- Currency integration.
- AJAX and REST permissions.
- Cron behavior.
- Error handling.
- Performance regressions.
- RTL admin interface.

Production tests must remain limited to explicitly authorized operations and product IDs.

A test must never be marked PASS unless it was actually executed and its result recorded.

---

# 8. Phase 6 — Release Preparation

**Status:** NOT STARTED — requires separate owner approval.

Objective:

Prepare an approved and verifiable release.

Expected activities:

- Final code review.
- Regression verification.
- Release notes.
- Version and changelog review.
- Backup and rollback planning.
- Packaging and artifact verification.
- Deployment plan.
- Owner approval before production deployment.

No production deployment is authorized by this roadmap.

---

# 9. Reporting and Documentation Standards

All phase reports must:

- Be stored under `reports/`.
- Use the naming convention `YYYY-MM-DD-{task-slug}.md`.
- Distinguish implemented, tested, verified, not tested, and not verified.
- Include source references where applicable.
- Record limitations and unresolved questions.
- Avoid unsupported claims.
- Never include credentials, tokens, or private authentication material.
- Never include plugin log contents.

The Memory Bank should contain concise current status and relevant decisions, not duplicate the full roadmap or audit reports.

`.clinerules/decisions.md` remains the exclusive decision log.

---

# 10. Current Project State

As of 2026-12-28:

| Item | Status |
|---|---|
| Repository baseline | COMPLETE |
| Phase 0 | COMPLETE |
| Phase 1 | COMPLETE |
| Owner decisions P01–P03 | APPROVED |
| Novamira connection | ESTABLISHED (Cline-reported verification) |
| Phase 2 plan | OWNER-APPROVED |
| Phase 2 Stage 2.1 | COMPLETE (2026-12-27) |
| Phase 2 Stage 2.2 | COMPLETE (2026-12-27) |
| Phase 2 Stage 2.3 | COMPLETE (2026-12-27) |
| Phase 2 Stage 2.4 | COMPLETE (2026-12-27) |
| Phase 2 Stage 2.5 | COMPLETE (2026-12-27, evidence review 2026-12-28) |
| Phase 2 Stage 2.6 | COMPLETE (2026-12-27) |
| Phase 2 Final Report | COMPLETE (2026-12-27, 83 findings) |
| Source-code audit | COMPLETE (all 6 stages + final report) |
| Production modifications | NOT authorized by this roadmap |
| Phase 3 architecture | IN PROGRESS (plan source-code verified, awaiting owner review) |
| Implementation | NOT STARTED (requires plan approval) |

## Immediate Next Step

Phase 2 is complete. The architecture and remediation plan is drafted and source-code verified at `reports/design/architecture-and-remediation-plan.md` (19 sections, including Section 19: Source Code Verification Record).

Await owner review of the plan. Upon approval, begin **Phase 4 — Implementation and Refactoring** starting with Tier 1 security fixes.

Owner must also resolve 6 open decisions (Section 15.8 of the plan) before implementation begins.

Stop after owner review and wait for explicit authorization before beginning implementation.
