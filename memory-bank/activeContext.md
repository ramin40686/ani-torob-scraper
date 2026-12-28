# Active Context

**Last updated:** 2026-12-28

## Current Phase

Phase 1 (Rules & Memory Bank Implementation) — COMPLETE.
Documentation review phase — COMPLETE (P01–P03 resolved by owner).
Novamira CLI connection — ESTABLISHED and VERIFIED.
Roadmap documentation integration — COMPLETE.
Phase 2 (Technical Source-Code Audit) — IN PROGRESS (Stages 2.1–2.5 COMPLETE).

## Current Task

None. Stage 2.5 (Integrations and Compatibility Audit) complete with evidence review corrections (2026-12-28). Awaiting owner review before Stage 2.6.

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
- Stage 2.5: Integrations and Compatibility Audit — COMPLETE (report: `reports/audits/2026-12-27-integrations-compatibility-audit.md`). 21 findings: 0 High, 8 Medium, 6 Low, 7 Informational.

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

1. Execute Stage 2.6 — Performance, Code Quality, and Consolidated Report (requires owner review of Stage 2.5 report first).
2. Merge `chore/phase-0-final-cleanup` into `main` (requires explicit owner authorization).

## Important Boundaries

- Plugin audit is IN PROGRESS (Stages 2.1–2.5 complete).
- Refactoring has NOT started.
- Product tests have NOT been executed (authorization granted, execution pending separate task).
- No credentials are stored in project files.
- Do not describe the environment as Local, Staging, or isolated.
- The successful Novamira connection does NOT constitute additional authorization to modify the website.
- Novamira ability availability does NOT constitute authorization to execute those abilities.

## Recent Changes

- 2026-12-28: Stage 2.5 evidence review — Navasan (v7.12.0) and Navasan Lite (v1.2.4) source archives inspected. Key findings: Navasan Lite compatibility confirmed (same CPT/meta keys), bidirectional dependency discovered (Navasan Lite reads/writes Torob Scraper min price keys), main Navasan's WooCommerce.php is ionCube-encrypted, HPOS feature identifier corrected to `'custom_order_tables'`. Report updated.
- 2026-12-27: Stage 2.5 Integrations and Compatibility Audit finalized — 21 findings (0 High, 8 Medium, 6 Low, 7 Informational). Key issues: no plugin detection for Navasan/Navasan Lite, currency rate from 3 sources, no version declarations in plugin header, no HPOS declaration. Report: `reports/audits/2026-12-27-integrations-compatibility-audit.md`.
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
