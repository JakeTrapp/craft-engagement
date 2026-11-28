# Follow-up for MCP support

- Include turn-three commit `230b2ed` (Likes alias correction, regression test and README clarification) in final independent review. Claude checked the correction; the extra Codex CLI review could not start because its checkout trust check rejected the worktree.
- Remaining verification: OAuth browser consent/PKCE; real database multisite/conditional/read-only and lower-role draft MCP restrictions; full Craft 5.12.0 install. HTTP bearer authentication and scope filtering now pass with disposable personal access tokens.
- Existing devbox preview loads `main`; branch MCP behavior was tested only in the disposable Docker site. Nothing was merged or deployed.
- `main` ignores `/docs/`; these force-tracked files are review notes. User-facing MCP documentation is in README.
- No real credentials were found or rotated. Generated test credentials/tokens were confined to the disposable site and omitted from the report transcripts.

- Recheck the turn-five incomplete-draft and Rating SVG reset fixes independently; both now have passing database regression tests. Draft persistence/isolation is covered, but lower-role draft restrictions still need separate database coverage.
