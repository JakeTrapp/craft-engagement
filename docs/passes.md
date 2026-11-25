# MCP support passes

## 2026-11-24 — implementation and checks

Resumed from `e30579a` after interruption. No previous `docs/passes.md` or status/review files existed. The working tree was clean, and the interrupted dependency update had not changed the lockfile. The branch is `agent/mcp-support`, based on `agent/mac-import` at `c671718`; no merge, deployment, push, or release was performed.

### Requirements and evidence

| Requirement | Status and evidence |
| --- | --- |
| Establish native behavior first | Verified from Craft 5.12.0 tagged source and the locked 5.12.1 dependencies; real native serializer tests confirm configuration JSON strings without totals. Native configuration field operations already read/update plugin settings. See `docs/mcp.md` for source links. |
| Structured totals for Ratings, Likes, Favorites | Verified at serializer boundary for all three types, including aggregate values and configuration. Existing field normalization supplies aggregate data. Database-backed totals on this branch remain unverified. |
| Read/change admin field settings | Native field read/update and CP settings validators tested for all three types; native configuration authorization tested for admin reads, allowed writes, denied non-admin reads/writes, and disabled admin changes. Project-config/database persistence remains unverified. |
| Read/change entry overrides directly | Implemented structured configuration plus `editableOverrides` and `engagement_update_overrides`; allowed save invokes Craft's element service. Partial updates preserve other configuration. Actual database persistence remains unverified. |
| Acting user and field permissions | Unit tests cover anonymous rejection, CP access, entry view/save denial, hidden/read-only field denial, disabled overrides, and individual override switches. Uses native entry lookup, authorization service, conditional editable layout fields, and a second save authorization check. No OAuth transport test performed. |
| CP validation | Tests cover permitted partial updates, unknown/private/aggregate keys, boolean coercion, invalid icon, required SVG, and array text. Field CP validators validate merged configuration; the existing normalizer/render sanitizers remain in place. |
| No voter identities | Serializer tests explicitly exclude session, voter/current-user state, and internal element/field IDs. Output is an allowlist of totals and the pre-existing editor configuration serialization. |
| Both native tool spellings | Integration has no native tool-name comparisons or replacements. Serializer tests pass with the actual 5.12.0 serializer mounted over the locked 5.12.1 copy. This is a focused compatibility check, not a full 5.12.0 installation test. |
| Documentation and review handoff | Added `docs/mcp.md`, README link, this pass record, `docs/todo-for-jake.md`, and `docs/reviews/mcp-support.md`. |

Implementation is committed in `e30579a`. The feature is ready for further runtime verification, not marked fully verified. The `review-security-tests` branch advanced to `0e76073` during this pass; this branch may need rebasing onto that result. Its test/runtime changes have not been merged or duplicated here.

### Commands and results

Commands run from the task worktree. Docker mounts only this checkout for these PHP checks; the existing JTDevelop site was not changed.

- `docker run --rm --network none --user "$(id -u):$(id -g)" -v "$PWD:/app" -w /app --entrypoint php engagement-security-tests-php vendor/bin/phpunit` — **PASS**, PHP 8.2.36, 59 tests, 202 assertions. Unit tests use actual Craft serializers/field operations and mocked application/database boundaries.
- The same PHPUnit command with `jtdevelop-devbox-php:local` — **PASS**, PHP 8.4.28, 59 tests, 202 assertions, with nine inherited Craft PHP 8.4 deprecations. PHP 8.2 run has no deprecations.
- `docker run --rm --network none --user "$(id -u):$(id -g)" -v "$PWD:/app" -v /tmp/engagement-serializer-512.php:/app/vendor/craftcms/cms/src/mcp/serializers/ElementSerializer.php:ro -w /app --entrypoint php engagement-security-tests-php vendor/bin/phpunit --filter testNativeSerializerEnrichesOnlyRequestedVisibleFields` — **PASS**, 3 tests, 33 assertions. Overlay downloaded from `https://raw.githubusercontent.com/craftcms/cms/5.12.0/src/mcp/serializers/ElementSerializer.php`.
- `docker run --rm --network none --user "$(id -u):$(id -g)" -v "$PWD:/app" -w /app --entrypoint php engagement-security-tests-php vendor/bin/ecs check src/mcp --no-progress-bar` — **PASS**, no style errors in new MCP classes.
- PHP lint through the same PHP 8.2 image: `find src/mcp -name '*.php' -exec php -l {} \;`, `php -l src/Plugin.php`, `php -l tests/unit/McpTest.php` — **PASS**, all five files.
- `git diff --check` — **PASS**.
- `npm audit --package-lock-only --json` — **PASS**, zero vulnerabilities in the browser test dependency lock.
- `docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer-engagement -v "$PWD:/app" -w /app --entrypoint composer jtdevelop-devbox-php:local audit --locked --format=json` — **FAIL**, 15 inherited advisories across `twig/twig` (9) and `web-auth/webauthn-lib` (6), no abandoned packages. Audit saved with the runner report.
- Targeted Composer update of `twig/twig web-auth/webauthn-lib --with-dependencies --minimal-changes` — **BLOCKED**, locked Craft 5.12.1 requires `twig/twig ~3.30.0`; the available version in that range is affected. No advisory ignore or constraint bypass was added; lockfile unchanged.
- `php vendor/bin/phpstan analyse --no-progress` in PHP container — **NOT RUNNABLE**, `vendor/bin/phpstan` is absent. The inherited `craftcms/phpstan` package supplies configuration, not the PHPStan executable.
- `command -v ddev` — unavailable. The branch's documented integration/browser runners require DDEV. They were not run and no database reset was attempted. A separate security branch now adds a Docker runtime; follow up after incorporating/reviewing that result.

### Security and scope

The MCP changes add no HTTP controller, SQL, token store, session identifier output, shell execution, or moderation tool. Native discovery handles authentication/scopes and CP access; runtime checks also enforce authentication, CP access, and native entry/field permissions before saving. The serializer only replaces an already-requested visible field, leaving public MCP unchanged. Source review and unit tests found no additional MCP authorization or data-disclosure defect.

The dependency audit is not a clean security result. Twig advisories include sandbox policy bypasses and missing escaping; an attacker who can supply templates to an affected sandbox could cross that boundary. WebAuthn advisories include crafted attestation/CBOR inputs causing denial of service or bypassing trust checks, and account enumeration. Composer did not provide severity values; applicability/exploitability on the running site was not tested. A compatible Craft/dependency upgrade is required before calling this dependency set secure. See `todo-for-jake.md`.

This was an implementation pass, not a completed whole-project penetration test or UI verification pass. UI changes and moderation through MCP are explicitly outside the brief. No browser screenshots or live-site behavior are claimed for this branch; the running preview loads a different checkout. Remaining checks are database persistence, real lower-role/layout/site restrictions, OAuth scopes, live MCP discovery/calls, and independent review after the security branch is incorporated.

## 2026-11-24 — independent review and verification (turn 2)

Rebased only the two MCP commits onto `main` (`b7ec5d0`, Release 1.1.0) with `git rebase --onto main c671718`, which dropped the old `agent/mac-import` commit. No conflicts. Nothing merged, pushed or deployed.

### Fixes in this pass

- **PHPStan errors in `src/mcp/FieldData.php` (4).** These appeared once `main`'s `phpstan/phpstan` dev dependency was installed. Fixed the field type narrowing, the explicit `null` element arguments and the `ReflectionNamedType` check. Behavior is unchanged.
- **Database-backed tests.** Added `tests/integration/McpIntegrationTest.php`, which uses real Craft, MySQL and users:
  - structured totals for all three field types, with no session hash or voter keys in the output
  - a permitted editor's partial override save, checked after reloading from the database
  - denial for a viewer without save rights (database unchanged) and for an anonymous caller
  - an invalid override rejected without saving
  - native `Fields::update` saving Engagement settings, and rejecting an invalid icon
- **User docs moved to the README.** `main` gitignores `/docs/`, so the guide from `docs/mcp.md` is now in the README's "MCP support" section, and `docs/mcp.md` was removed.

### Live MCP check (real `craft mcp/serve` over stdio, Craft 5.12.3, disposable `db_test`)

Seeded with the repository's browser seed, plus `editor` (CP, view and save Samples) and `viewer` (CP, view only) users and aggregate rows. JSON-RPC transcripts are saved with the runner report (`live-mcp/*.json`).

| Check | Result |
| --- | --- |
| `tools/list` as admin | `engagement_update_overrides` is listed (page 2), with an object `overrides` input and `readOnlyHint: false` |
| `elements_get` as admin or editor | Rating `{average: 4.5, count: 2}`, Likes `{3, 1}`, Favorites `{7}`, plus configuration and editable overrides. The seeded 64-character session hash appears nowhere in the output |
| `configuration_update` as admin | `allowEditorOverrides`, `icon: heart` and `allowGuestRatings` saved. A fresh process reads them back |
| `configuration_update` with `icon: "bogus"` | Rejected with `Icon is invalid.` A fresh process still reads `heart` |
| `configuration_update` with `CRAFT_ALLOW_ADMIN_CHANGES=false` | Tool not offered (`Tool not found`) |
| `configuration_get` as editor (not admin) | Tool not offered |
| `engagement_update_overrides` as editor | `scale: 3` and `headingText` saved. A later `elements_get` shows them |
| Same, with `enabled: "no"` | `Invalid type for 'enabled'.` |
| Same, on a Likes field with overrides off | `Override 'enabled' is unavailable for this field.` |
| Same, as viewer (no save right) | `Entry not found or not editable.` |
| member (no CP access) | Override tool not offered; `elements_get` returns `Entry not found.` |

### Commands and results

- `tests/docker/run integration` (with `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`) — **PASS**: 19 tests, 77 assertions (13 existing and 6 new MCP tests), Craft 5.12.3, MySQL 8.
- `composer test:unit` in the Docker PHP 8.2 container — **PASS**: 59 tests, 202 assertions.
- `vendor/bin/phpstan analyse --memory-limit=1G` — **PASS** after the fix (4 errors before).
- `vendor/bin/ecs check src/mcp tests/integration/McpIntegrationTest.php tests/unit/McpTest.php` — **PASS** (one formatting fix applied).
- `composer audit --locked` on the testbench resolution (Craft 5.12.3) — **PASS**: no advisories. Root `composer update` audit: no advisories. The 15 advisories from the earlier pass came from the old tracked `composer.lock` (Craft 5.12.1), which `main` no longer tracks.
- `npm audit --package-lock-only` — **PASS**: 0 vulnerabilities.

### Not checked

- OAuth HTTP transport and token scopes. Source check only: `CapabilityDiscovery::requiredScope()` requires the write scope for tools that aren't read-only and the admin scope for `RequiresAdmin` and `RequiresAdminChanges`. Stdio has no token scopes.
- Drafts, multisite, and conditional or read-only field layouts against a live database (covered by mocked unit tests only).
- A full Craft 5.12.0 install.
- The Playwright browser suite. No UI changed, and UI is out of scope.

### Security notes

- Every MCP path was checked: the serializer hook, the override tool, and the native field tools. Lower roles and logged-out users are denied live. Hidden or unrequested fields are never added, public output is unchanged, and no voter identity data is returned.
- Craft core quirk, not a plugin defect: after a rejected `configuration_update`, the same long-running MCP session can show the rejected value until the process restarts. Craft's native `Fields::update()` changes the cached field before validating. Nothing is saved.
- Existing plugin behavior, not new here: saving an entry stores its full effective configuration. If an admin later turns on `allowEditorOverrides`, those stored values take effect. MCP saves behave the same as control-panel saves.
