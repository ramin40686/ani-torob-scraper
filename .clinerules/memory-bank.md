# Ani Torob Scraper — Memory Bank Operating Rules

The Memory Bank is a 6-file knowledge base that reduces repeated project discovery. It is **not** a substitute for reading source code.

## Files

| File | Responsibility |
|------|---------------|
| `memory-bank/projectbrief.md` | Project purpose, scope, core requirements, constraints, non-goals |
| `memory-bank/productContext.md` | Business context, user workflows, plugin capabilities, expected behavior |
| `memory-bank/activeContext.md` | Current phase, current task, active decisions, blockers, immediate next steps |
| `memory-bank/systemPatterns.md` | Verified architecture, component responsibilities, data flows, design patterns |
| `memory-bank/techContext.md` | Verified technical environment, dependencies, APIs, compatibility, dev/test procedures |
| `memory-bank/progress.md` | Completed work, pending work, milestones, important historical outcomes |

## Mandatory Workflow

### At task start:
1. Read the relevant `.clinerules` files.
2. Read all six Memory Bank files. They are intentionally concise.
   - **Bootstrap state:** If the six Memory Bank files do not yet exist, do not fail or repeatedly attempt to read them. During the initial setup task, create them only if explicitly authorized by the owner. After their creation, subsequent tasks must read all six files at task start.
3. Inspect the current Git state (`git status`, `git branch --show-current`).
4. Verify any critical or potentially outdated information against the repository before relying on it.

### During a task:
- Do **not** treat Memory Bank content as stronger evidence than the current source code.
- Do **not** silently convert assumptions into facts.
- Preserve useful historical context.
- Avoid repeatedly rediscovering already documented and still-valid information.

### At task completion:
- Update `activeContext.md` and `progress.md` when relevant.
- Update `systemPatterns.md` when verified architecture changes.
- Update `techContext.md` when verified environment or dependency information changes.
- Update `projectbrief.md` or `productContext.md` only when project scope or business behavior changes.
- Record important technical decisions in `.clinerules/decisions.md`. Do not create a second conflicting decision authority.
- `activeContext.md` tracks the current task state; `progress.md` tracks completed work and milestones. Neither is a decision log. Decisions belong exclusively in `.clinerules/decisions.md`.
- Updates must reflect actual completed work, not planned work.

## Stale Information Handling

1. **Identification:** Each Memory Bank file includes a `Last verified:` date. If the date is older than the last known code change, the content is potentially stale.
2. **Verification:** Before relying on any specific claim, check the referenced source file. If the source has changed, the Memory Bank entry is stale.
3. **Correction:** Update the entry with the new verified information and update the `Last verified:` date.
4. **Supersession:** If an entry is no longer accurate but the history is useful, mark it `SUPERSEDED` with a note pointing to the replacement. Do not delete historical context without marking it.
5. **No arbitrary line limits:** Prefer concise, structured files. Archive historical detail in `reports/` when appropriate.

## Evidence Hierarchy

Source code > Git history > Reports > Memory Bank > Assumptions.

Memory Bank content is a **cache**, not an **authority**. When in doubt, read the source.
