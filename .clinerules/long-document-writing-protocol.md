# Long-Document-Writing-Protocol

Mandatory workflow for creating or substantially editing long documents (audit reports, roadmaps, multi-section documentation). This rule complements the loop-prevention rules in `project-rules.md` and the audit-evidence rules in the project roadmap.

## When This Rule Applies

- Creating a new document expected to exceed 100 lines.
- Substantially editing an existing long document (adding or rewriting multiple sections).
- Any document with numbered findings, tables, or cross-references that require internal consistency.

## Workflow

### 1. Skeleton First

Before writing full content, create the document skeleton:
- All section headings in correct order.
- Placeholder text for each section (e.g., `<!-- TODO: content -->`).
- Any tables with headers but no rows.
- Any finding ID placeholders.

This establishes the structure and prevents section-order errors.

### 2. Bounded Chunks

Write content in bounded chunks:
- **2–3 sections per operation** (one `editor` tool call).
- Each chunk must be self-contained and verifiable.
- Do not attempt to write an entire document in a single operation.
- If a section is very long (100+ lines), split it across multiple operations.

### 3. Append, Don't Rewrite

- **Append** new sections after the last completed section.
- Do **not** repeatedly rewrite the entire document to add a new section.
- If a previous section needs correction, make a targeted edit to that section only.
- Track which sections are complete and which remain.

### 4. Progress Tracking

Maintain awareness of:
- Which sections are complete.
- Which sections are pending.
- Any cross-references that need to be resolved after all sections are written.

If interrupted, the next operation should resume from the first incomplete section.

### 5. Failed Write Recovery

Before retrying a failed write operation:
1. **Inspect the current file** to determine whether the operation partially succeeded.
2. If partially succeeded, adjust the retry to only write the missing portion.
3. If completely failed, retry with a smaller chunk.
4. **Never repeat an identical failed write operation blindly.**

### 6. Two-Strike Rule

- Stop after **two failed attempts** at the same operation.
- Report the failure, the last successful operation, and the current file state.
- Do not attempt recovery by escalation (larger writes, different strategies, scripts).

### 7. Stalled Output Detection

If tool execution repeats without observable progress:
- Same output, same error, no state change.
- **Stop immediately** and report.
- Change strategy: split the operation differently, read the file to understand current state, or report the blocker.

### 8. Pre-Completion Validation

Before declaring a document complete, verify:
- [ ] All headings present and in correct order.
- [ ] No duplicate section headings.
- [ ] All finding IDs are unique and sequentially numbered.
- [ ] All tables have consistent column counts.
- [ ] Severity counts in summary tables match individual findings.
- [ ] Cross-references point to existing sections/findings.
- [ ] No placeholder text remains (`<!-- TODO -->`, `TBD`, etc.).
- [ ] Internal consistency: claims in the summary match the detailed findings.
- [ ] No orphaned content (text outside any section).

### 9. Memory Bank and Roadmap Update Order

- Update Memory Bank and Roadmap **only after** the main document passes validation.
- This prevents the Memory Bank from referencing a document that is still incomplete or inconsistent.

### 10. No Temporary Files

- Do not create temporary scratch files, progress files, or draft copies in the repository.
- If a draft is needed for planning, keep it in the conversation, not in the filesystem.
- Do not commit any temporary or scratch files.

## Compatibility with Existing Rules

- This rule does not override the loop-prevention rules in `project-rules.md` (Section: Loop Prevention & Execution Controls).
- This rule does not override the audit-evidence rules in the project roadmap (Section: 4.7 Execution and Loop-Prevention Rules).
- The two-strike rule here is consistent with the two-strike rule in `project-rules.md`.
- The bounded-chunk requirement is consistent with the "bounded commands and bounded output" rule.