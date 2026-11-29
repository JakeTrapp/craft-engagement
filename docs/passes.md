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


## 2026-11-24 — independent review and verification (turn 3)

Reviewed the complete branch against `main` (`b7ec5d0`), including `3077309` from the prior review. The branch already contained the required rebase; the tree was clean. Only `agent/mcp-support` and `main` are local branches. No merge, push, deployment, release, or UI change was performed. The supplied Hub instructions apply; there is no repository-local AGENTS.md.

### Finding and fix

**Medium functional defect, found by Claude and independently confirmed:** Likes exposed the legacy `emojiIcon` alias in `editableOverrides`, but a patch to it was masked by the existing `likeEmojiIcon` and `dislikeEmojiIcon` values. An agent could receive success with no effective change. Commit `230b2ed` removes the alias from writable keys, keeps it in read configuration for compatibility, documents the canonical keys, and adds a regression test proving both canonical icons change and the alias is rejected. No security vulnerability was identified in this finding.

Applied the `dual-review` skill. Claude reviewed the full branch and then the fix; the fix, unit test and README were accepted. Its follow-up findings concerned a deliberately temporary, untracked evidence script (machine-specific paths, an ignored helper, and mutation of disposable fixtures). That script was removed, never committed, and is archived with its helper in the runner report for reproduction. Codex CLI could not run its extra review because its trust check rejected the checkout before starting; the primary agent performed its own source review. Raw reviewer reports: `report-dir/review/claude-full-branch.md` and `claude-fix.md`.

### Requirements and claims

| Claim | Result and current evidence |
| --- | --- |
| Branch includes released security/test setup | Verified: `main` is an ancestor of HEAD; the feature diff does not rebuild base functionality. |
| Native behavior checked before adding tools | Verified again by 3 real native-serializer unit cases: native fields are configuration JSON strings, then the hook supplies clean totals. Native field settings tools remain in use. |
| Ratings/Likes/Favorites structured totals, no voter identities | Verified: database integration checks all three and seeds a guest hash that must not appear; unit tests also cover requested/hidden fields and unchanged public output. |
| Field settings read/change with CP validation and permissions | Verified: native-tool unit tests for all types, admin/denied authorization cases, and database persistence/invalid icon rejection. HTTP discovery additionally requires an admin-scoped token for configuration tools. Prior turn's live role transcripts remain historical evidence, not new runs. |
| Per-entry override saves and permission denials | Verified: real editor save/reload, denied viewer and anonymous calls, invalid value rejection; unit checks CP access, entry view/save, field editability and override switches. HTTP write-scoped save works and read-scoped calls are denied. |
| HTTP token scopes | Verified with short-lived personal access tokens issued by Craft OAuth for the disposable admin: no token gives 401; read/write/admin expose 19/43/70 tools; override tool absent for read and present for write/admin; configuration update absent for read/write and present for admin. A read token's direct write call is rejected. Canonical Likes icon changes succeed and the legacy alias is rejected. `http-mcp.json` contains responses, no access tokens. |
| Browser claims | Verified with 25 existing Playwright tests: normal/deferred voting and persistence, guest/member sign-in behavior, moderation access/deletion, CSRF and invalid-target rejection, hostile editor content, concurrency, phone widgets, and CP settings/editor loads. Additional screenshot phase loaded 12 main paths at 1440px and 390px with no page errors or HTTP errors (24 screenshots). |
| Both Craft native tool spellings | Source design does not compare names; current runs use 5.12.3. Earlier 5.12.0 serializer overlay is historical focused evidence. Full 5.12.0 install remains **not checked**. |
| Draft/multisite/conditional/read-only layout MCP restrictions in a database | **Not checked** beyond existing mocked tests/source delegation. Browser rejection of public votes on draft/invalid entries is a separate, passing check. |
| OAuth browser consent / authorization-code flow | **Not checked**. The HTTP check uses real bearer validation and scope enforcement, with personal access tokens; it does not automate client registration, consent or PKCE. |

### Commands and results

All commands ran in this worktree on PHP 8.2 / Craft 5.12.3. Docker commands use `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`. The database has no published port; web access is loopback only.

- `tests/docker/run root composer test:unit` — PASS, **60 tests / 208 assertions** after the fix (59 / 202 before it).
- `tests/docker/run integration` — PASS, **19 tests / 77 assertions** both before and after the fix. Initial cold start hit connection refused while MySQL was starting; retry succeeded without code changes.
- `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` — PASS, no errors after the fix.
- `tests/docker/run root vendor/bin/ecs check src/mcp tests/integration/McpIntegrationTest.php tests/unit/McpTest.php --no-progress-bar` — PASS; changed MCP and unit files rechecked after the fix, also clean.
- `npm ci --cache /tmp/engagement-npm-cache` — PASS.
- `ENGAGEMENT_TEST_RUNTIME=docker PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-browsers npm run test:browser` — PASS, **25 tests**.
- Same environment, `npx playwright test tests/browser/review-verification.spec.ts` — final HTTP probe PASS, **1 test**. Temporary spec/helper archived under `report-dir/review/`; copy them back to their original paths to reproduce. Earlier attempts reached all screenshot assertions but failed in the ad hoc HTTP setup (missing project-config flush, an invalid debug method, and missing MCP initialization); those were harness errors and were corrected. No plugin code was changed for them.
- `tests/docker/run root composer audit --locked --format=json` and `tests/docker/run php /usr/local/bin/composer audit --locked --format=json` — PASS, no advisories or abandoned packages in either installed resolution.
- `npm audit --package-lock-only --json` — PASS, 0 vulnerabilities.
- `git diff --check` — PASS before documentation commit.

Report directory: `/home/jake-trapp/.local/state/agent-runner/reports/22c7d9f8bb6a4d16a25239b428b3f936`.
Screenshots: `screenshots/{1440,390}-{0..11}.png`; indices correspond to overview, rating/like/favorite moderation, plugin settings, four field editors, published entry editor, published frontend, and plain frontend. UI changes remain outside the original brief, so no before/after design edits were made. Representative screenshots were visually inspected; full-page tables retain their existing horizontal layout on phones.

### Security review and limits

Reviewed the MCP boundaries and the existing public controllers, moderation authorization, query builders, settings validators, session HMAC helper, SVG/color sanitization and script serialization. Database inputs use query parameters or typed/allowlisted SQL fragments; public actions retain POST/CSRF validation and published-target checks; moderation requires CP/plugin access and separate delete permission. MCP adds no route, shell/file operation, credential store or identity output. Existing unit/integration/browser security checks above pass. This is source review and targeted testing, not a claim of exhaustive penetration testing.

A targeted secret-signature history scan (`git log --all --name-only -G` for private-key/AWS/GitHub/OpenAI token forms), tracked configuration review, and source logging review found no matching credential material in this repository. Only generated disposable credentials/tokens were used; none were committed or included in `http-mcp.json`. No production credentials were rotated or revoked. Dependency audits are clean for the installed 5.12.3 resolutions, not a promise about every supported Craft version.

Remaining verification gaps are listed above; `verified` remains false. The small Likes correction and its regression test are the only production-code/test changes this turn and should be included in Jake's final independent review.


## 2026-11-28 — fix two confirmed override failures (turn 5)

Resumed interrupted work on `agent/mcp-support` at c543328; inspected git log, prior passes, README and the complete feature changes against main. Supplied Hub instructions apply; no repository-local AGENTS.md exists. Main 1.1.0 is already an ancestor, so no rebase was necessary. No merge, push or deployment.

Added database regression tests before editing production code. `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099 tests/docker/run integration` reproduced both reported failures: incomplete draft heading update threw `Required cannot be blank`; Rating null SVG reset threw `Custom Svg cannot be blank` (21 tests / 77 assertions / 2 errors). All other integration cases passed.

Fixes: existing drafts use SCENARIO_ESSENTIALS, matching native Craft MCP; ordinary entries retain SCENARIO_LIVE. Rating null customSvg is validated against the field default while the returned patch retains null. The latter is scoped to Rating customSvg because other field normalizers have different null behavior. No general normalization is applied before validation, since it could silently clamp invalid scales or discard invalid icons.

After fixes, the same integration command passed 21 tests / 94 assertions, including persisted draft isolation and SVG fallback. With the same environment prefix: `tests/docker/run root composer test:unit` passed 61 tests / 218 assertions; `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` passed; `tests/docker/run root vendor/bin/ecs check src/mcp tests/integration/McpIntegrationTest.php tests/unit/McpTest.php --no-progress-bar` passed. `git diff --check` passed. Unit coverage also requires ordinary entries to retain live validation and rejects SVG resets without a valid default.

The existing shared preview loads main and was not used to claim branch behavior. Database regression commands provide the reproducible current-branch example. Containers remain available; cleanup with the same environment prefix and `tests/docker/run stop`. No new browser or HTTP OAuth check was needed for these two scoped save/validation fixes. Full 5.12.0 install, consent/PKCE, multisite/conditional/read-only layouts and lower-role draft database coverage remain outside this fix pass. Both findings are proposed fixed pending an independent reviewer from a different provider family; verified remains false.

## 2026-11-28 — make the remaining blocked checks reproducible (turn 7)

Fix scope: only `correctness/blocked-check`. Inspected git log, README, prior pass notes, the complete branch against main and the current findings ledger. Main 1.1.0 is already an ancestor; no rebase needed. The two earlier correctness findings were verified by Claude in turn six and were not reopened. No production source changes were needed.

Confirmed that no retained runner covered a full Craft 5.12.0 installation or browser consent/PKCE; previous HTTP probes used personal access tokens. Added `tests/docker/check-craft-512` and `tests/docker/check-mcp-oauth`, their PHP/Python fixtures, and two retained integration cases. The first checks native dotted/snake_case names and plugin registration. The second creates a real second site, denies an editor without that site's permission, then grants permission and checks save/reload and unchanged primary-site translated content.

Harness development uncovered setup errors, not plugin defects: Craft has separate cached multisite flags for normal/trashed-inclusive queries, both requiring refresh after creating the site in one process; native capability classes are scanned separately from plugin registrations; existing disposable OAuth keys need regeneration; HTTP MCP calls must retain the initialized session header and notify initialization. Preliminary runs failed on those assumptions; the final commands below pass after correcting the fixtures.

A normal Composer install of Craft 5.12.0 was blocked by its pinned advisory-affected `mcp/sdk` 0.8.1 (`PKSA-s52d-n7sx-trsg`). The isolated CLI-only compatibility command uses `--no-security-blocking` to exercise the explicitly required historical release. Its resolution reports 10 advisories in two packages. No repository security configuration, normal dependencies or lockfiles were changed. The temporary source/dependency copy is removed on exit, and no web server is published for it.

Commands run from this worktree with `COMPOSE_PROJECT_NAME=engagement-mcp-support ENGAGEMENT_BROWSER_PORT=8099`:

- `tests/docker/check-craft-512` — PASS, full Craft 5.12.0 + MySQL installation; **10 MCP tests / 77 assertions**, including native dotted names, structured totals, admin settings persistence, permitted/denied overrides, drafts, SVG reset and multisite permissions.
- `tests/docker/run integration` — PASS, normal Craft 5.12.3 + MySQL; **23 tests / 117 assertions**, after the compatibility run, confirming the normal dependencies remain intact.
- `ENGAGEMENT_OAUTH_PYTHON=/tmp/engagement-oauth-venv/bin/python PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-oauth-browsers tests/docker/check-mcp-oauth` — PASS, Craft 5.12.3: dynamic public-client registration; Chromium CP login; explicit consent at read/write/admin levels; OAuth state round-trip; wrong S256 verifier rejected; correct authorization-code exchange; authenticated native structured reads; direct read-token override refusal; write/admin override save and reload in fresh HTTP requests; field configuration hidden/refused to read/write tokens and allowed to admin tokens. Tokens remain in memory, no traces or credentials are archived. Server and generated fixture are cleaned by the existing browser teardown.
- Python prerequisites: `python3 -m venv /tmp/engagement-oauth-venv`; its `pip install playwright` installed 1.65.2 successfully; `PLAYWRIGHT_BROWSERS_PATH=/tmp/engagement-oauth-browsers /tmp/engagement-oauth-venv/bin/playwright install chromium` succeeded. The pinned rerun instructions are in `tests/README.md`.
- `tests/docker/run root composer test:unit` — PASS, PHP 8.2.36; **61 tests / 218 assertions**.
- `tests/docker/run root vendor/bin/phpstan analyse --memory-limit=1G --no-progress` — PASS, no errors.
- `tests/docker/run root vendor/bin/ecs check tests/integration/McpIntegrationTest.php tests/fixtures/mcp-oauth-setup.php --no-progress-bar` — PASS.
- `tests/docker/run root php -l tests/fixtures/mcp-oauth-setup.php`; `bash -n tests/docker/check-craft-512 tests/docker/check-mcp-oauth`; `git diff --check`; `git diff main...HEAD --check`; `git merge-base --is-ancestor main HEAD` — PASS.

Proposed resolution: `correctness/blocked-check` fixed, pending independent recheck by the other provider family. The tests and exact commands are retained, rather than relying on archived temporary scripts. Current evidence logs are archived with report `3360b322e1ae47f4b95609b1b647a9b0`. No persistent branch preview or production site was deployed; the shared devbox preview loads main. The browser flow above exercised this branch on its actual disposable Craft site. Nothing pushed, merged, released or scheduled.
