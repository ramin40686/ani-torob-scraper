# Ani Torob Scraper — Environment

## Paths

| Item | Path |
|------|------|
| **Workspace** | `/home/ramin/Documents/mypliginsprojects/ani-torob-scraper-project` |
| **Repository (GitHub)** | `https://github.com/ramin40686/ani-torob-scraper` |
| **Plugin directory** | `plugin/Ani-torob-scraper/` |
| **Task reports** | `reports/` (naming: `YYYY-MM-DD-{task-slug}.md`) |
| **Memory Bank** | `memory-bank/` (6 files, see `memory-bank.md`) |

## Verified Environment Details

| Item | Value | Evidence |
|------|-------|----------|
| Platform | Linux | System |
| IDE | VS Code | Environment |
| PHP version | NOT VERIFIED | Not confirmed in this workspace |
| WordPress version | NOT VERIFIED | No running site confirmed |
| WooCommerce version | NOT VERIFIED | No running site confirmed |
| Active theme | NOT VERIFIED | Not referenced in plugin code |
| WordPress Studio | Configured (`/home/ramin/.local/bin/studio mcp`) but availability NOT verified | Cline MCP config |

## Tooling

| Tool | Status | Notes |
|------|--------|-------|
| Git | Available | Repository configured |
| WP-CLI | NOT VERIFIED | Read-only by default per project rules |
| WordPress Studio MCP | Configured, availability NOT verified | Use only when confirmed available |
| Browser/CDP | NOT VERIFIED | Do not assume |
| Novamira CLI | Installed (v1.5.0) | Production WordPress integration; see section below |

## Production WordPress Integration — Novamira CLI

Novamira CLI is the established integration for connecting Cline to the production WordPress site at `https://torobbaza.ir`.

- The Novamira WordPress plugin is installed and active on the production site.
- The connection was successfully verified using `novamira doctor --json`.
- Cline should use Novamira CLI when a task requires live WordPress or WooCommerce access and the required Novamira abilities are available.
- The CLI runs in the developer's local environment and communicates with the remote WordPress site over HTTPS.
- SSH and WP-CLI installation on the hosting server are **not** prerequisites for this integration.

### Operational Commands

| Command | Purpose |
|---------|---------|
| `novamira doctor --json` | Verify connection status, token validity, and available features |
| `novamira --help` | List available commands and options |

### Authentication

- Authentication uses OAuth 2.0 with PKCE and device authorization flow.
- For authentication recovery, use the official CLI login flow: `novamira auth login 'https://torobbaza.ir/' --device`
- Credentials are stored locally by the CLI. Do not store tokens, credentials, or authentication material in project documentation.
- Tokens are renewable; their validity must be checked with `novamira doctor --json` when needed.

### Cline Configuration

- **Workspace rules:** 6 `.clinerules/*.md` files auto-loaded: `project-rules.md` · `decisions.md` · `environment.md` · `memory-bank.md` · `project-context.md` · `technical-conventions.md`.
- **Global rule bank:** `clinerules.ruleBankPath` = `/home/ramin/Documents/Cline/Rules/` — 5 global rules auto-loaded in every workspace.
- **Skills:** `wordpress-development` · `frontend-design` · `git-workflow-and-reporting` (`.clinerules/skills/`).
- **MCP:** `wordpress-studio` configured. Use only when site is confirmed running.
