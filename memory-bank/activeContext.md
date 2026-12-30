# Active Context

**Last updated:** 2026-12-29

## Current Phase

Phase 1 (Rules & Memory Bank Implementation) — COMPLETE.
Documentation review phase — COMPLETE (P01–P03 resolved by owner).
Novamira CLI connection — ESTABLISHED and VERIFIED.
Roadmap documentation integration — COMPLETE.
Phase 2 (Technical Source-Code Audit) — COMPLETE (Stages 2.1–2.6 + final report).
Phase 3 (Architecture & Remediation Plan) — IN PROGRESS (plan document drafted, awaiting owner review).

## Current Task

Phase 3.1 documentation review — awaiting final independent acceptance. All corrections (Phases 3.1.1 and 3.1.2) have been applied locally. Phase 3.1.3 Memory Bank corrections applied (2026-12-30): `systemPatterns.md` guard condition corrected, `activeContext.md` and `progress.md` updated for consistency. Review package produced. Awaiting owner review and final independent acceptance before implementation begins.

## Completed Work

- Phase 1: All 18 approved `.clinerules` and Memory Bank files implemented.
- Implementation commit: `a146767797d4a7ae68c8277a63801285d7d39a68`
- Documentation corrections commit: `425b50909323f13d4172c3d919e3638f38e09ec4`
- Pushed to `chore/phase-0-final-cleanup` and remotely verified.
- Branch has NOT been merged into `main`.
- Owner reviewed documentation and resolved P01, P02, P03.
- Novamira CLI installed and connected to Production WordPress site (`https://torobbaza.ir`).
- Connection verified via `novamira doctor --json` (all critical checks passed).
- Project roadmap integrated at repository root (`PROJECT-ROADMAP.md`).
- Stage 2.1: Source Inventory and Architecture Mapping — COMPLETE (report: `reports/audits/2026-12-27-source-inventory.md`).
- Stage 2.2: Security Audit — COMPLETE (report: `reports/audits/2026-12-27-security-audit.md`). 14 findings: 1 Critical, 3 High, 4 Medium, 4 Low, 2 Informational.
- Stage 2.3: Business Logic & Pricing Audit — COMPLETE (report: `reports/audits/2026-12-27-business-logic-audit.md`). 15 findings: 3 High, 4 Medium, 6 Low, 2 Informational.
- Stage 2.4: Hooks, API, and Cron Audit — COMPLETE (report: `reports/audits/2026-12-27-hooks-api-cron-audit.md`). 11 findings: 3 High, 4 Medium, 2 Low, 2 Informational.
- Stage 2.5: Integrations and Compatibility Audit — COMPLETE (report: `reports/audits/2026-12-27-integrations-compatibility-audit.md`). 21 findings: 0 High, 7 Medium, 8 Low, 6 Informational.
- Stage 2.6: Performance, Code Quality & Consolidated Report — COMPLETE (report: `reports/audits/2026-12-27-performance-quality-audit.md`). 22 findings: 2 High, 12 Medium, 6 Low, 2 Informational.
- Phase 2 Final Report — COMPLETE (report: `reports/audits/2026-12-27-technical-audit-final-report.md`). 83 total findings.
- Architecture and Remediation Plan — DRAFTED (document: `reports/design/architecture-and-remediation-plan.md`). 17 sections covering target architecture, pricing engine spec, security remediation, integration/compatibility, data/hooks/AJAX/REST/cron fixes, performance, backward compatibility, prioritized backlog, implementation sequence, verification strategy, unresolved risks, exit criteria, and out-of-scope items.

## Approved Decisions

- D01: Memory Bank uses 6 standard files — APPROVED.
- D02: No `declare(strict_types=1)` — APPROVED.
- D03: SUPERSEDED by P01.
- D04: Loop-prevention rules mandatory — APPROVED.
- D05: No auto-commit or auto-push — APPROVED.
- P01: Product IDs 13143 and 17028 confirmed and authorized for testing and data modification (these two IDs only) — APPROVED.
- P02: `includes/min-prices.php` must be preserved — APPROVED.
- P03: Navasan/Navasan Lite are alternative integrations; neither mandatory for Toman-only — APPROVED.

## Production Environment

- **Production admin:** `https://torobbaza.ir/wp-admin`
- **Test fixtures:** Product IDs 13143 and 17028 (owner-authorized for testing and data modification).
- **Environment type:** Production (payment gateway disabled, test-like state). NOT Local or Staging.
- **Precautions:** Authorization is restricted to the two specified product IDs only. No bulk operations, no site-wide changes, no configuration modifications without separate authorization.
- **Novamira CLI:** Established integration for live WordPress access. Connection verified. Available for future authorized tasks.

## Immediate Next Steps (require explicit owner authorization)

1. Owner review of architecture and remediation plan (`reports/design/architecture-and-remediation-plan.md`).
2. Owner decisions on 6 open items (Section 15.8): legacy cron removal, admin footer, version numbers, batch size, min-prices.php purpose, price update policy.
3. Begin Phase 4 implementation (Tier 1 security fixes first) after plan approval.
4. Merge `chore/phase-0-final-cleanup` into `main` (requires explicit owner authorization).

## Important Boundaries

- Plugin audit is COMPLETE (all 6 stages + final report).
- Architecture and remediation plan is DRAFTED (awaiting owner review).
- Refactoring has NOT started.
- Product tests have NOT been executed (authorization granted, execution pending separate task).
- No credentials are stored in project files.
- Do not describe the environment as Local, Staging, or isolated.
- The successful Novamira connection does NOT constitute additional authorization to modify the website.
- Novamira ability availability does NOT constitute authorization to execute those abilities.

## Recent Changes

- 2026-12-29: Phase 3.1.2 final consistency corrections applied — 5 corrections: Owner Decision #6 heading corrected to "Price update policy" (unsupported recommendation removed, formula-based description added); currency integration labels narrowed (Main Navasan metadata/rate lookup VERIFIED Torob Scraper-side only, Toman sync UNVERIFIED); HPOS §C.6 table replaced with separate classifications; SV-001 severity (MEDIUM) and practical likelihood (LOW) explicitly distinguished; Phase 3.1.1 Git stats corrected. `memory-bank/systemPatterns.md` guard condition description corrected.
- 2026-12-29: Phase 3.1.1 documentation corrections applied — 8 corrections to architecture plan, evidence package, and Memory Bank. SV-003 (HPOS) withdrawn. Task 3.18 re-scoped to use documented WooCommerce API. SV-001 clarified (last-write-wins, not data corruption). Owner Decision #6 renamed to "Price update policy". Currency Toman sync labels corrected. 55-task backlog preserved.
- 2026-12-29: Architecture and remediation plan source-code verified — 15 plan claims verified against all 12 PHP source files. §8.5 HPOS claim corrected (SV-003 later withdrawn in Phase 3.1.1 — plugin uses standard WooCommerce APIs, no HPOS-specific code). 2 new findings: SV-001 (no mutex for concurrent AJAX/cron execution — last-write-wins risk), SV-002 (price update policy is de facto). Owner Decision #6 added (price update policy). Section 19 (Source Code Verification Record) appended. Document now has 19 sections, ~1655 lines.
- 2026-12-29: Task 4.2 reclassified as "Optional Improvement — No supporting audit finding." Removed unsupported P-16 reference. Task is not a remediation of any Stage 2 finding and is excluded from the audit-driven remediation count (54 of 55 tasks are audit-driven). Validation record (Section 18) updated with task classification summary.
- 2026-12-29: Architecture and remediation plan validated and corrected — 5 task reference errors fixed (Tasks 2.10, 4.1, 4.2, 4.3, 4.4), Section 3.1 security policy revised for consistency with Section 5.4, SSRF evidence boundary clarified for Tasks 3.9/3.14/4.5, finding counts verified against all 6 audit reports, validation record added as Section 18. Document now has 18 sections.
- 2026-12-29: Architecture and remediation plan drafted — 17 sections, 1318 lines. Covers target architecture, unified pricing engine spec, security remediation (14 findings), integration/compatibility, data/hooks/AJAX/REST/cron fixes, performance, backward compatibility, prioritized backlog (4 tiers, 55 tasks), implementation sequence (6 phases), verification strategy, unresolved risks (7 items), exit criteria, and out-of-scope items. Document: `reports/design/architecture-and-remediation-plan.md`.
- 2026-12-28: Stage 2.5 evidence review — Navasan (v7.12.0) and Navasan Lite (v1.2.4) source archives inspected. Key findings: Navasan Lite compatibility confirmed (same CPT/meta keys), bidirectional dependency discovered (Navasan Lite reads/writes Torob Scraper min price keys), main Navasan's WooCommerce.php is ionCube-encrypted, HPOS feature identifier corrected to `'custom_order_tables'`. Report updated.
- 2026-12-27: Stage 2.5 Integrations and Compatibility Audit finalized — 21 findings (0 High, 7 Medium, 8 Low, 6 Informational). Key issues: no plugin detection for Navasan/Navasan Lite, currency rate from 3 sources, no version declarations in plugin header, no HPOS declaration. Report: `reports/audits/2026-12-27-integrations-compatibility-audit.md`.
- 2026-12-27: Stage 2.4 Hooks, API, and Cron Audit finalized — 11 findings (3 High, 4 Medium, 2 Low, 2 Informational). Key issues: legacy cron dead (no callback), 5 dead AJAX actions, `sleep(10)` timeout risk, nonce mismatch in products table. Report: `reports/audits/2026-12-27-hooks-api-cron-audit.md`.
- 2026-12-27: Stage 2.3 Business Logic & Pricing Audit finalized — 15 findings (3 High, 4 Medium, 6 Low, 2 Informational). Key issues: display/apply guard mismatch, discount fallback inconsistency, dashboard variable-product guard bug. Report: `reports/audits/2026-12-27-business-logic-audit.md`.
- 2026-12-27: Stage 2.2 Security Audit finalized — 14 findings (1 Critical, 3 High, 4 Medium, 4 Low, 2 Informational). Corrections: SQL inventory (6 queries), SEC-002 Vector A removed (not exploitable), SEC-014 terminology refined. Report: `reports/audits/2026-12-27-security-audit.md`.
- 2026-12-27: Stage 2.1 Source Inventory complete. Report: `reports/audits/2026-12-27-source-inventory.md`.
- 2026-12-27: Project roadmap integrated at repository root; Phase 2 plan owner-approved.
- 2026-12-26: Novamira CLI installed and connected to Production WordPress site; connection verified.
- 2026-12-26: Owner resolved P01–P03; documentation updated to reflect final decisions.
- 2026-12-26: Phase 1 implementation completed and pushed (commit `a146767`).
- 2026-12-26: Documentation corrections committed (commit `425b509`).
- 2026-12-26: Proposal revised. Previous draft replaced.
