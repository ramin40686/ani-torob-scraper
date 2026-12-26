---
name: git-workflow-and-reporting
description: Mandatory Git workflow and task-reporting procedure for this project. Use at the start of every task to inspect Git state, handle branches safely, and produce the required end-of-task report.
---

# Git Workflow & Reporting

Operational procedure for applying the mandatory project rules in `.clinerules/project-rules.md`. **`project-rules.md` is the authoritative source.** This skill is the step-by-step "how."

## When to use this skill

- At the **start of every task** (before any change).
- Before creating or selecting a branch.
- Before committing or pushing (requires explicit owner authorization).
- When producing an end-of-task report.

## 1. Mandatory pre-task Git inspection

Before doing anything, inspect and record:

1. Current branch: `git branch --show-current`
2. Working tree: `git status`
3. Recent commits: `git --no-pager log --oneline -10`
4. Relevant decisions: `.clinerules/decisions.md`
5. Previous reports: `reports/` (check for related tasks)

**Report the current branch and working-tree status before proceeding.**

## 2. Branch rules

- **Never** work on `main`.
- **Never** switch branches without explicit authorization when the owner has specified a branch.
- Phase work → `phase-{N}-{slug}` from `main`.
- Maintenance/docs → `chore/{slug}` from `main`.
- See `references/branch-strategy.md` for full rules.

## 3. Safe handling of working-tree changes

- If `git status` shows uncommitted changes not part of the assigned task:
  - Do **not** discard, overwrite, or silently commit them.
  - Preserve them (stash or scope commits to authorized files only).
  - If safe separation is not possible, **stop and report the blocker**.

## 4. Commit preparation (requires explicit owner authorization)

- **Never commit automatically merely because a task is complete.**
- Review the **complete diff**: `git --no-pager diff` and `git --no-pager diff --staged`.
- Stage **only** authorized files: `git add <specific files>`.
- Check for secrets, credentials, temporary files.
- Use descriptive message: `type: description`.
- See `references/commit-conventions.md` for full rules.

## 5. Push (requires explicit owner authorization)

- **Never push without explicit authorization.**
- Push the task branch: `git push -u origin <branch>`.
- **Verify**: `git ls-remote origin <branch>`.
- **Never** claim a successful push without verification.
- If push fails: record the error, preserve local work, stop and report.

## 6. Report creation

- Create `reports/YYYY-MM-DD-{task-slug}.md` using `references/reporting-template.md`.
- The report must reflect **actual repository state and verified evidence**.
- Distinguish: Implemented / Tested / Verified / Not tested / Not verified.
- **Do NOT include a self-referential commit hash** (the report is part of the commit it describes).
- Include the branch name and base commit, but not the final commit hash of the commit that contains the report.

## 7. End-of-task verification

- Correct branch (or no branch change if not authorized).
- Only authorized files changed.
- Full diff reviewed; no secrets.
- Report accurate.
- Working tree status reported.

## 8. Mandatory stop conditions

After completing the assigned task:
1. Report the current Git state (branch, status).
2. Provide a concise completion summary.
3. **Stop** and wait for the project owner's next instruction.

Do **not** automatically commit, push, merge, or begin another task.

## 9. Rollback and recovery

- **Never** use `git reset --hard` without explicit authorization.
- **Never** use `git checkout -- <file>` to discard changes without explicit authorization.
- If a change needs to be reverted: use `git revert <commit>` (creates a new commit) or manually edit the file back.
- If the working tree is in an unexpected state: **stop and report** before taking any action.
- **Never** attempt to recover from a bad state by force-pushing or rewriting history.

## References

- `references/branch-strategy.md` — branch naming, base selection, isolation, protecting `main`.
- `references/commit-conventions.md` — commit messages, granularity, diff inspection, push verification.
- `references/reporting-template.md` — reusable end-of-task report template.
