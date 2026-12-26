# Active Context

**Last updated:** 2026-12-26

## Current Phase

Phase 1 (Rules & Memory Bank Implementation) — COMPLETE.
Documentation review phase — COMPLETE (P01–P03 resolved by owner).
Novamira CLI connection — ESTABLISHED and VERIFIED.

## Current Task

None. The documentation review phase is ready to close.

## Completed Work

- Phase 1: All 18 approved `.clinerules` and Memory Bank files implemented.
- Implementation commit: `a146767797d4a7ae68c8277a63801285d7d39a68`
- Documentation corrections commit: `425b50909323f13d4172c3d919e3638f38e09ec4`
- Pushed to `chore/phase-0-final-cleanup` and remotely verified.
- Branch has NOT been merged into `main`.
- Owner reviewed documentation and resolved P01, P02, P03.
- Novamira CLI installed and connected to Production WordPress site (`https://torobbaza.ir`).
- Connection verified via `novamira doctor --json` (all critical checks passed).

## Approved Decisions

- D01: Memory Bank uses 6 standard files — APPROVED.
- D02: No `declare(strict_types=1)` — APPROVED.
- D03: SUPERSEDED by P01.
- D04: Loop-prevention rules mandatory — APPROVED.
- D05: No auto-commit or auto-push — APPROVED.
- P01: Product IDs 13143 and 17028 confirmed and authorized for testing — APPROVED.
- P02: `includes/min-prices.php` must be preserved — APPROVED.
- P03: Nowsan/Nowsan Lite are alternative integrations; neither mandatory for Toman-only — APPROVED.

## Production Environment

- **Production admin:** `https://torobbaza.ir/wp-admin`
- **Test fixtures:** Product IDs 13143 and 17028 (owner-authorized for testing and data modification).
- **Environment type:** Production (payment gateway disabled, test-like state). NOT Local or Staging.
- **Precautions:** Authorization is restricted to the two specified product IDs only. No bulk operations, no site-wide changes, no configuration modifications without separate authorization.
- **Novamira CLI:** Established integration for live WordPress access. Connection verified. Available for future authorized tasks.

## Immediate Next Steps (require explicit owner authorization)

1. Owner plans and authorizes the technical source-code audit phase.
2. Merge `chore/phase-0-final-cleanup` into `main` (requires explicit owner authorization).

## Important Boundaries

- Plugin audit and refactoring have NOT started.
- Product tests have NOT been executed (authorization granted, execution pending separate task).
- No credentials are stored in project files.
- Do not describe the environment as Local, Staging, or isolated.
- The successful Novamira connection does NOT constitute additional authorization to modify the website.
- Novamira ability availability does NOT constitute authorization to execute those abilities.

## Recent Changes

- 2026-12-26: Novamira CLI installed and connected to Production WordPress site; connection verified.
- 2026-12-26: Owner resolved P01–P03; documentation updated to reflect final decisions.
- 2026-12-26: Phase 1 implementation completed and pushed (commit `a146767`).
- 2026-12-26: Documentation corrections committed (commit `425b509`).
- 2026-12-26: Proposal revised. Previous draft replaced.
