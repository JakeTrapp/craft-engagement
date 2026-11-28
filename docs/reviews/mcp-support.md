# MCP support for Engagement fields

## Summary
Agents can read Engagement totals and settings and save permitted overrides, including incomplete drafts and Rating SVG resets.

## Changed

- Native element tools return Rating, Likes and Favorites totals, effective settings and allowed override keys without voter identities; native configuration tools manage admin field settings.
- Incomplete drafts now accept valid Engagement overrides while remaining unpublished; the canonical entry stays unchanged.
- Resetting a Rating `customSvg` override with `null` now uses the valid field default, matching normal entry saves.

Implementation: draft saves use Craft’s essentials scenario; ordinary entries retain live validation. Rating SVG validation resolves the default on a cloned field while preserving null in the patch. Permission checks and CP validators remain in place. Database regression tests cover both fixes; a unit test checks null preservation and rejection without a valid default.

## Risks

- Both correctness findings are proposed fixed and await independent recheck; this fix pass does not close them.
- Full Craft 5.12.0, OAuth browser consent/PKCE, and database-backed multisite, conditional/read-only layout and lower-role draft restrictions remain unverified. Prior HTTP scope/browser evidence is recorded in docs/passes.md and was not rerun for these two fixes.
- Craft may cache rejected field settings in a session despite not saving them. Existing entry saves store effective settings, which may take effect when overrides are enabled later.

## Verify

- [ ] Run the integration command below: both new regression tests should pass.
- [ ] On an incomplete saved draft, change the Rating heading through `engagement_update_overrides`; reload the draft and confirm the canonical entry is unchanged.
- [ ] With a valid Rating field SVG default and a different entry SVG, send `{"customSvg": null}`; reload and confirm the field default is used.

## Preview

The shared devbox paths `/admin/engagement` and `/admin/settings/fields` at https://devbox.tail9f2cf6.ts.net:8443 run `main`; they are not evidence for this branch. No branch preview was deployed or browser-tested during this fix pass. Use the disposable Docker integration command below to exercise the current branch directly. Containers remain available; cleanup: `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099 tests/docker/run stop`.

## Tests

Commands run from this worktree with `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`:

- `tests/docker/run integration` before fixes — reproduced exactly two errors: `Required cannot be blank` and `Custom Svg cannot be blank`; 19 other tests passed.
- `tests/docker/run integration` after fixes — PASS, 21 tests / 94 assertions, Craft 5.12.3 + MySQL. Draft stays a draft, its incomplete field remains empty, canonical content stays unchanged, and SVG reset persists the field default.
- `tests/docker/run root composer test:unit` — PASS, 61 tests / 218 assertions, PHP 8.2.36; includes all serializers, settings, authorization and override validation tests.
- `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` — PASS, no errors.
- `tests/docker/run root vendor/bin/ecs check src/mcp tests/integration/McpIntegrationTest.php tests/unit/McpTest.php --no-progress-bar` — PASS.
- `git diff --check` — PASS.

Historical live HTTP and browser results are in docs/passes.md; they are not new checks of this fix.
