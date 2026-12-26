# Branch Strategy

Mandatory branch rules for this project. Authoritative policy: `.clinerules/project-rules.md`.

## Branch naming

- **Phase branches:** `phase-{N}-{slug}` — one per independent project phase.
  - Examples: `phase-1-investigation`, `phase-2-architecture`.
- **Chore branches:** `chore/{slug}` — for maintenance and documentation tasks.
  - Examples: `chore/clinerules-memory-bank-init`, `chore/docs-audit`.
- Slugs are lowercase, hyphen-separated, and descriptive.

## Branch base selection

- Every new branch is created from the **latest `main`**.
- Run `git fetch origin` first, then create from local `main` (must match `origin/main`).
- Never base a branch on another feature/chore branch unless explicitly authorized.

## Branch ownership

- The project owner specifies which branch to work on.
- **Never switch branches** without explicit authorization when the owner has specified a branch.
- If no branch is specified, report the current branch and ask before creating one.

## Isolation of independent tasks

- Each independent task works on its **own** branch.
- A branch contains **only** the changes for its task.
- Do not mix unrelated work into a branch.

## Protecting `main`

- `main` always reflects the **last owner-approved state**.
- **Never** commit directly to `main`.
- **Never** merge into `main` without explicit project-owner authorization.
- A branch merges into `main` only after the task is complete **and** the owner has approved it.

## Handling existing branches and uncommitted changes

- **Never** modify, merge, rebase, reset, or delete an existing branch without explicit authorization.
- Before creating a branch, inspect `git status`. If there are uncommitted changes:
  - Preserve them (do not discard/overwrite).
  - Use `git stash push -m "pre-task: <task>"`, or scope commits to authorized files only.
  - If a safe separation is not possible, stop and report the blocker.

## Prohibited operations

- **Never** force-push (`git push --force` / `+ref`).
- **Never** delete branches without explicit authorization.
- **Never** reset, overwrite, or discard user changes.
- **Never** amend or rewrite published history.
- **Never** perform destructive operations (`reset --hard`, `clean -f`, `checkout --`) without explicit authorization.
- Do **not** create or merge a Pull Request unless explicitly requested.
