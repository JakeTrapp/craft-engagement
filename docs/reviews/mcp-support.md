# MCP support for Engagement fields

## Summary
Agents can read Engagement data and save permitted settings and overrides, with reproducible multisite, OAuth and Craft 5.12.0 checks.

## Changed

- Native element tools return Rating, Likes and Favorites totals and effective settings without voter identities; native configuration tools retain admin settings permissions.
- Entry overrides save directly with Craft permissions and validation, including incomplete drafts and Rating SVG resets; the previous two correctness findings were independently verified in turn six.
- The remaining blocked checks now have retained runners: second-site save/denial coverage, a full Craft 5.12.0 install, and browser OAuth consent/PKCE followed by real HTTP MCP calls.

This pass changes tests and handoff documentation only. Multisite fixtures refresh both Craft site-count caches after creating a site. Compatibility testing copies the current source into a temporary dependency environment. OAuth uses the existing identity-checked browser setup and keeps generated tokens in memory.

## Risks

- `correctness/blocked-check` is proposed fixed and needs independent recheck of the new verification harness.
- Craft 5.12.0 pins advisory-affected dependencies (the compatibility resolution reports 10 advisories in two packages). Only the temporary CLI compatibility install uses `--no-security-blocking`; normal dependencies and policy are unchanged. Use a patched Craft release for a real site.
- Craft may cache rejected field settings in a session despite not saving them. Existing entry saves store effective settings, which can take effect when overrides are enabled later.

## Verify

From this worktree, export `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`, then run these sequentially:

- [ ] `tests/docker/run integration McpIntegrationTest`: second-site writes require site access and leave the primary site's translated override unchanged.
- [ ] `tests/docker/check-craft-512`: installs Craft 5.12.0 and passes 10 MCP cases, including dotted native tool names.
- [ ] `ENGAGEMENT_OAUTH_PYTHON=/tmp/engagement-oauth-venv/bin/python PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-oauth-browsers tests/docker/check-mcp-oauth`: Chromium approves read/write/admin consent; wrong PKCE verifiers are rejected; HTTP scopes control reads, overrides and field settings. Prerequisite installation is in `tests/README.md`.

## Preview

The OAuth runner starts the current branch's disposable site at `http://127.0.0.1:8099/admin/login` and exercises consent and `/admin/mcp/auth`, then stops the server. This loopback test server is not a persistent private preview. The shared devbox `/admin/engagement` and `/admin/settings/fields` paths at https://devbox.tail9f2cf6.ts.net:8443 load `main` and were not used as evidence. No branch deployment was performed. Remove this task's disposable containers with `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099 tests/docker/run stop`.

## Tests

Commands use the environment prefix above. Current-pass evidence:

- `tests/docker/check-craft-512` — PASS: full Craft 5.12.0 + MySQL, 10 tests / 77 assertions. Both native dotted names and plugin registration are checked; normal dependencies remain intact.
- `ENGAGEMENT_OAUTH_PYTHON=/tmp/engagement-oauth-venv/bin/python PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-oauth-browsers tests/docker/check-mcp-oauth` — PASS: browser login and consent, state round-trip, wrong-verifier rejection, authorization-code exchange, structured reads, persisted override saves and direct scope denials for all three access levels on Craft 5.12.3.
- `tests/docker/run root composer test:unit` — PASS: 61 tests / 218 assertions, PHP 8.2.36.
- `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` — PASS, no errors.
- `tests/docker/run root vendor/bin/ecs check tests/integration/McpIntegrationTest.php tests/fixtures/mcp-oauth-setup.php --no-progress-bar` — PASS.

- `tests/docker/run integration` — PASS: Craft 5.12.3 + MySQL, 23 tests / 117 assertions, including second-site targeting and denied site permissions.
- `git diff --check`, shell syntax checks and PHP helper lint — PASS.

Prior browser/UI checks are historical; no UI changed in this pass.
