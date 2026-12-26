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
