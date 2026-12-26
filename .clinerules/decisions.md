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
| P03 | Is the Nowsan (mnswmc) currency plugin a hard requirement or optional? | Code assumes it exists for currency features |
