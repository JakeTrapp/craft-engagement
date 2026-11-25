# MCP support for Engagement fields

## Summary
Signed-in agents can read structured Engagement totals and configuration, use Craft's existing field settings tools, and directly save permitted entry overrides.

## Changed
- Ratings return average/count, Likes return like/dislike counts, and Favorites return favorite counts through native element tools.
- Each visible field also returns effective editor configuration and the override keys its settings allow.
- Added `engagement_update_overrides` for partial changes, with entry/site permissions, conditional field editability, override switches, and CP validation.
- Reused native configuration tools for admin field settings; native dotted and underscore tool names work through the shared serialization hook.
- Voter identities and current-user vote/favorite state are excluded. No MCP Review dependency, moderation tool, UI change, or release.
- Added MCP usage documentation and 29 new unit test cases (59 total).

## Risks
- Database persistence and actual MCP/OAuth calls remain unverified; unit tests mock database/application boundaries. DDEV is unavailable for this branch's integration/browser runners.
- May need rebasing onto the `review-security-tests` result, now `0e76073`; no merge or deployment performed.
- Inherited lockfile audit reports 15 Twig/WebAuthn advisories. A targeted update was blocked by Craft 5.12.1's Twig constraint; no checks were bypassed. PHPStan executable is also absent.
- 5.12.0 serializer compatibility passed, but a full 5.12.0 installation was not tested.

## Verify
- [ ] On a disposable site using this branch, read an entry's three Engagement fields through MCP and compare totals with the CP.
- [ ] Change a permitted heading/enabled override and reload the entry; confirm it saved directly.
- [ ] Try the same call with no entry edit permission or a hidden/read-only field; confirm rejection.
- [ ] As admin, change a field default through `configuration_update`; confirm non-admin and disabled-admin-change requests fail.
- [ ] Confirm the MCP response contains no voter IDs, session hashes, or individual votes.

## Preview
Existing private CP: https://devbox.tail9f2cf6.ts.net:8443/admin/engagement ; native MCP connection path: `/admin/mcp` where enabled. This running site loads the editable server checkout, not this task worktree, so it is not evidence of this implementation. Use a disposable site loading `agent/mcp-support` for the checklist; no task deployment was made.

## Tests
- PHP 8.2 Docker: `vendor/bin/phpunit` — 59 tests, 202 assertions passed.
- PHP 8.4 Docker: `vendor/bin/phpunit` — same pass; nine inherited Craft deprecations.
- Craft 5.12.0 serializer overlay: `vendor/bin/phpunit --filter testNativeSerializerEnrichesOnlyRequestedVisibleFields` — 3 tests, 33 assertions passed.
- `vendor/bin/ecs check src/mcp --no-progress-bar`, PHP lint for changed PHP files, and `git diff --check` — passed.
- `npm audit --package-lock-only --json` — zero vulnerabilities.
- `composer audit --locked --format=json` — failed with 15 inherited advisories; targeted update blocked.
- Integration/browser suites and PHPStan — not run: runtime/executable unavailable. Full command lines and limits are recorded in `docs/passes.md`.
