# MCP support for Engagement fields

## Summary
Agents can read structured Engagement totals and settings and save permitted entry overrides through Craft MCP; independent review fixed one ineffective Likes icon override.

## Changed
- Ratings, Likes and Favorites return clean totals, effective settings and allowed override keys through native element tools, without voter identities.
- Craft's native configuration tools manage field settings with admin permissions, admin-change restrictions and CP validators.
- `engagement_update_overrides` saves directly after entry, site, field-editability and override-switch checks.
- Likes now rejects the legacy `emojiIcon` write alias; use `likeEmojiIcon` and `dislikeEmojiIcon`. Reads retain the alias.
- README documents the tools, permissions and keys. Branch already includes released 1.1.0 via rebase onto `main`.

Implementation follows outcomes: three small classes under `src/mcp/`, a version-guarded registration in `src/Plugin.php`, and unit/database tests. No UI, moderation-MCP or release changes.

## Risks
- OAuth browser consent/PKCE was not automated. HTTP bearer authentication and read/write/admin scope enforcement were tested with short-lived disposable personal access tokens.
- Draft, multisite, conditional and read-only field-layout MCP restrictions have mocked/source coverage, not database-backed coverage.
- Full Craft 5.12.0 installation remains untested; earlier serializer overlay and name-independent integration provide focused compatibility evidence. Current tests use 5.12.3.
- Craft can show rejected field settings in the same session's cache until restart; no rejected value is saved. Existing entry saves store effective configuration, which can later take effect when overrides are enabled.
- Turn-three correction `230b2ed` and its regression test should be included in Jake's final independent review. Claude checked them; the extra Codex CLI reviewer was blocked by its checkout trust check.

## Verify
In a disposable site loading this branch:
- [ ] Request all three fields through `elements_get`; check totals against the entry editor.
- [ ] Change a field setting through `configuration_update`, then confirm it in CP settings.
- [ ] Save Likes `likeEmojiIcon` / `dislikeEmojiIcon` through the override tool; confirm both icons. `emojiIcon` alone should be rejected.
- [ ] Try the override tool with a read-only token or a user without entry save rights; confirm denial and no saved change.

## Preview
- Existing devbox CP: https://devbox.tail9f2cf6.ts.net:8443/admin/engagement
- Existing field settings: https://devbox.tail9f2cf6.ts.net:8443/admin/settings/fields
- These previews run `main`, not the branch. All current verification used this branch's disposable Docker testbench; its browser server stops after testing. Nothing was deployed.
- Evidence: runner report `22c7d9f8bb6a4d16a25239b428b3f936`, with 24 desktop/phone screenshots and `http-mcp.json`. Exact paths and commands are in `docs/passes.md`.

## Tests
Docker commands below used `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`.
- `tests/docker/run root composer test:unit` — 60 tests, 208 assertions pass.
- `tests/docker/run integration` — 19 tests, 77 assertions pass, including real saves and permission denials; rerun after the correction.
- `ENGAGEMENT_TEST_RUNTIME=docker PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-browsers npm run test:browser` — 25 pass, including voting, persistence, sign-in, moderation, CSRF/XSS and phone widgets.
- Temporary `npx playwright test tests/browser/review-verification.spec.ts` — HTTP scope probe passes; script/helper archived in the report and removed from the checkout. Screenshot phase loaded 12 paths at both 1440px and 390px without page/network errors.
- `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` — clean.
- `tests/docker/run root vendor/bin/ecs check src/mcp tests/integration/McpIntegrationTest.php tests/unit/McpTest.php --no-progress-bar` — clean; changed files rechecked after correction.
- Root and testbench `composer audit --locked --format=json`, plus `npm audit --package-lock-only --json` — no advisories.
- `git diff --check` — pass.
