# Follow-up for MCP support

- Independently rerun the three commands in `docs/reviews/mcp-support.md` to close proposed resolution `correctness/blocked-check`: real multisite permissions, full Craft 5.12.0 compatibility, and OAuth browser consent/PKCE with HTTP MCP scopes now have retained checks.
- The draft-validation and Rating SVG reset findings were independently verified by Claude at `03a761d` in turn six. They do not need another fix.
- The compatibility runner deliberately installs an old advisory-affected dependency set in an isolated CLI container; use patched Craft for a real site.
- Shared devbox preview loads `main`; current branch checks use the disposable Docker site. Nothing merged, pushed or deployed.
- `main` ignores `/docs/`; these tracked files are agent handoff notes. User-facing MCP documentation remains in README; runnable test instructions are in `tests/README.md`.
