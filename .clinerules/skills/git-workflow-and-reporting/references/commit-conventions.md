# Commit Conventions

Mandatory commit and push rules for this project. Authoritative policy: `.clinerules/project-rules.md`.

## Authorization requirement

- **Never commit automatically merely because a task is complete.**
- Committing requires explicit owner authorization.
- Pushing requires explicit owner authorization.

## Commit message structure

- Format: `type: description`
- `type` is lowercase:
  - `docs:` — documentation, rules, reports, decisions.
  - `chore:` — maintenance, tooling, repository setup.
  - `feat:` — new feature or functionality.
  - `fix:` — bug fix.
  - `test:` — test-related changes.
- `description` is a concise, imperative summary.
- Examples:
  - `docs: add clinerules and memory-bank proposal`
  - `chore: initialize memory-bank files`
  - `fix: add missing capability check to cron AJAX handlers`

## Commit granularity

- One logical change per commit.
- Group related files that serve a single purpose.
- Keep commits small and reviewable.
- Do not bundle unrelated changes.

## Diff inspection requirements

- Before committing, review the **complete** diff.
- Verify that **only authorized files** are staged.
- Stage specific files: `git add <file>` (avoid `git add -A`).

## Secret and credential checks

- Before committing, scan the diff for secrets, API keys, tokens, passwords.
- Check for temporary files, generated clutter, editor artifacts.
- If any are found, remove them and report.

## Push verification

- Push: `git push -u origin <branch>`.
- **Verify**: `git ls-remote origin <branch>`.
- **Never** claim a successful push without verification.

## Failure handling

If a push fails:
1. Record the **actual** error message.
2. Preserve the local work.
3. Do **not** change credentials or Git configuration.
4. Do **not** claim the task was pushed.
5. Stop and report.
