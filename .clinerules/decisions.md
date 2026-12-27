# Ani Torob Scraper — Decisions Log

Record of important technical and project decisions. Each entry is immutable once recorded; superseded decisions are marked, not deleted.

## Format

| ID | Date | Decision | Rationale | Status |
|----|------|----------|-----------|--------|

## Decisions

| ID | Date | Decision | Rationale | Status |
|----|------|----------|-----------|--------|
| D01 | 2026-12-26 | Memory Bank uses 6 standard files (projectbrief, productContext, activeContext, systemPatterns, techContext, progress) | Standard structure, clear responsibilities, no arbitrary line limits | APPROVED |
| D02 | 2026-12-26 | No `declare(strict_types=1)` mandate | Existing codebase does not use it; adding it would be inconsistent | APPROVED |
| D03 | 2026-12-26 | Test fixtures 13143/17028 marked UNVERIFIED | Previous authorization section was empty; cannot infer permission | SUPERSEDED by P01 |
| D04 | 2026-12-26 | Loop-prevention rules are mandatory and measurable | Previous task entered prolonged repeated-tool-execution loop | APPROVED |
| D05 | 2026-12-26 | No auto-commit or auto-push | Owner must explicitly authorize Git operations | APPROVED |
| P01 | 2026-12-26 | Product IDs 13143 and 17028 confirmed; testing and all necessary product-data modifications explicitly authorized for these two IDs only | Owner confirmation; environment is Production (payment gateway disabled, test-like state) | APPROVED |
| P02 | 2026-12-26 | `includes/min-prices.php` must be preserved; future technical examination required | Owner decision; file must not be classified as unused based only on bootstrap inclusion pattern | APPROVED |
| P03 | 2026-12-26 | Navasan and Navasan Lite are alternative integrations; neither mandatory for Toman-only operation; Torob Scraper updates foreign-currency price, active currency plugin handles Toman price | Owner decision; technical compatibility to be verified during source-code audit | APPROVED |

## Superseded Decisions

| ID | Date | Decision | Superseded By | Note |
|----|------|----------|---------------|------|
| D03 | 2026-12-26 | Test fixtures 13143/17028 marked UNVERIFIED | P01 (2026-12-26) | Owner confirmed and authorized both IDs for testing |

## Pending Decisions (require owner input)

(None — all resolved as of 2026-12-26.)
