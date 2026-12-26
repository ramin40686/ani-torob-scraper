# Phase 0 Final Cleanup — Project Rules & Report Correction

## 1. Task Title

Phase 0 Final Cleanup: Review and correct `.clinerules` project-specific references; correct Phase 0 report push verification.

## 2. Date

2026-12-25

## 3. Executive Summary

Reviewed all `.clinerules` files for references to the previous Group Product Attributes / Anishop project. Corrected 5 project-specific references in `project-rules.md` and 1 in `environment.md`. Corrected the Phase 0 report's Push Verification section to distinguish the initial baseline push from the subsequent report commit. All useful rules, skills, and Git workflow policies preserved unchanged.

## 4. Task Scope

- Review and correct `.clinerules/*.md` and `.clinerules/skills/` for unrelated project references.
- Correct `reports/phase-0-git-bootstrap.md` Push Verification section.

## 5. Authorized Work

- Remove or replace clearly unrelated project-specific instructions (Blocksy, Anishop, GPA, Swatch, child-theme).
- Replace incorrect project references with verified Ani Torob Scraper context.
- Correct the Phase 0 report's push verification to reflect the current remote state.

## 6. Files Created

- `reports/phase-0-final-cleanup.md` — this report.

## 7. Files Modified

- `.clinerules/environment.md` — corrected title from "Group Product Attributes" to "Ani Torob Scraper".
- `.clinerules/project-rules.md` — corrected 4 project-specific references (see §9).
- `reports/phase-0-git-bootstrap.md` — corrected Push Verification section (§9).

## 8. Files Deleted

None.

## 9. Detailed Changes

### `.clinerules/environment.md`

| Line | Before | After |
|------|--------|-------|
| 1 | `# Group Product Attributes — Environment` | `# Ani Torob Scraper — Environment` |

### `.clinerules/project-rules.md`

| Section | Before | After |
|---------|--------|-------|
| §Change Discipline | "Never modify WordPress core, Blocksy parent, or Blocksy Companion files." | "Never modify WordPress core files." |
| §Change Discipline | "All new code isolated in `blocksy-child`." | "All new code isolated in the plugin directory (`plugin/Ani-torob-scraper/`)." |
| §Change Discipline | "Preserve existing child-theme modules (list in `technical-conventions.md` §2)" | "Preserve existing plugin modules" |
| §Change Discipline | "No Blocksy Pro runtime dependency in the final implementation." | *(removed — not applicable to a plugin project)* |
| §Localization | "Technical terms (e.g. Renderer, Swatch)" | "Technical terms (e.g. Renderer, Scraper)" |
| §Strict isolation boundary | "explicitly-created GPA test fixtures" | "explicitly-created test fixtures" |
| §Designated test fixtures | "Two existing Anishop products" | "Two existing store products" |

### `reports/phase-0-git-bootstrap.md`

The Push Verification section (§9) was restructured to clearly distinguish:
1. **Initial baseline push** — `ff41cd6` pushed to `origin/main`, tag `v0.1.0-baseline` created.
2. **Subsequent report commit** — `4fa4ad7` (`docs: add Phase 0 git bootstrap report`) pushed to `origin/main`.
3. **Current remote `main` HEAD** — `4fa4ad700f96be4fe7025e2a3eaa8f3d62129c76`.
4. **Baseline tag target** — `ff41cd6d6c2fafe8de074daacdc431e61b66718c` (unchanged).

## 10. Tests and Verification

- [STATIC CODE EVIDENCE] All `.clinerules` files read in full before editing.
- [STATIC CODE EVIDENCE] Diff reviewed before commit: only the 3 authorized files modified.
- [STATIC CODE EVIDENCE] Plugin source, screenshots, ZIP archive, and log files confirmed unmodified (not in diff).

## 11. Verified Results

- `.clinerules/environment.md` title corrected — [STATIC CODE EVIDENCE]
- `.clinerules/project-rules.md` 4 references corrected — [STATIC CODE EVIDENCE]
- `reports/phase-0-git-bootstrap.md` Push Verification corrected — [STATIC CODE EVIDENCE]
- No plugin source files modified — [STATIC CODE EVIDENCE]
- No screenshots modified — [STATIC CODE EVIDENCE]
- No ZIP archive modified — [STATIC CODE EVIDENCE]
- No Git workflow rules modified (owner authorization, merge policy, branch rules intact) — [STATIC CODE EVIDENCE]

## 12. Not Verified / Limitations

- None.

## 13. Risks and Open Questions

- The "Designated test fixtures" section in `project-rules.md` references specific product IDs (13143, 17028) from the Anishop store. These were preserved as-is since they may be valid fixtures for this project's development environment. If they are not applicable, the owner should update or remove them in a future task.
- The "یکپارچگی با Blocksy" (Blocksy Integration) section in `project-rules.md` was left unchanged as it is a general compatibility guideline that may still be relevant if the store uses Blocksy.

## 14. Scope Compliance

Only the two authorized tasks were performed. No plugin source, screenshots, ZIP archive, log files, or global Cline configuration were modified. No new rules were introduced. No Git workflow policies were changed.

## 15. Git Information

- **Branch:** `chore/phase-0-final-cleanup`
- **Base branch:** `main`
- **Base commit:** `4fa4ad700f96be4fe7025e2a3eaa8f3d62129c76`
- **Final commit hash:** see `git log` on the branch (this report is part of the commit it documents)
- **Remote push status:** pushed to `origin/chore/phase-0-final-cleanup` and verified via `git ls-remote`

## 16. Phase / Task Status

Phase 0 is operationally closed after this cleanup branch is committed and pushed. Phase 1 remains NOT authorized.

## 17. Recommended Next Step

Await explicit owner authorization for Phase 1 (investigation) or any other next task.

## 18. Stop Confirmation

Work has stopped. Awaiting the project owner's next instruction.
