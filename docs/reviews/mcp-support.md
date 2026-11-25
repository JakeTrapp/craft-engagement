# MCP support for Engagement fields

## Summary
Agents using Craft's MCP server can now read clean Engagement totals and settings, change field settings with admin rights, and save per-entry overrides when they're allowed to edit that entry.

## Changed
- `elements_get` and `elements_list` return each Engagement field as an object, instead of Craft's default JSON string:
  - Ratings: average and vote count
  - Likes: like and dislike counts
  - Favorites: favorite count
  - all three: the settings in effect for the entry, and which overrides may be edited
- Field settings (guest handling, icon mode, defaults, override switches) are read and changed with Craft's own `configuration_get` and `configuration_update` tools. They follow the control panel's admin and `allowAdminChanges` rules and use the field's control-panel validation.
- New tool `engagement_update_overrides` saves partial per-entry overrides directly. It needs control-panel access, view and save rights on the entry, and an editable field, and it respects the field's override switches.
- No guest session hashes, voter IDs or per-user vote data are exposed. Does not use MCP Review. No moderation tool and no UI changes.
- Works with both tool spellings (5.12.0 `elements.get`, 5.12.1+ `elements_get`). Engagement never matches tool names.
- MCP usage is documented in the README's "MCP support" section.

Implementation: `src/mcp/Integration.php` hooks Craft's `ElementSerializer::EVENT_SERIALIZING` and registers the tool. `src/mcp/FieldData.php` builds the read model and validates overrides. `src/mcp/Overrides.php` is the tool. `src/Plugin.php` registers these only when the MCP classes exist (Craft 5.12+).

## Risks
- OAuth HTTP access was not tried live; only stdio `craft mcp/serve` was. Craft's source requires the write scope for this tool and the admin scope for field settings.
- Drafts, multisite, and conditional or read-only layouts are covered by mocked unit tests only, not a live database.
- A full Craft 5.12.0 install was not tested. Live checks ran on 5.12.3 and unit tests on 5.12.1.
- Craft core quirk: after a rejected field-settings update, the same MCP session can show the rejected value until it restarts. Nothing is saved.
- Existing behavior: entry saves (control panel or MCP) store the full effective configuration. Turning on `allowEditorOverrides` later makes those stored values take effect.
- `main` gitignores `docs/`, so these agent notes may be dropped on merge.

## Verify
- [ ] As an admin MCP user, call `elements_get` on an entry with the Engagement fields requested. Check that `totals` match the CP counts.
- [ ] Use `configuration_update` with `type: fields` to change a field setting, then confirm it on the CP field settings page.
- [ ] As an editor with save rights, call `engagement_update_overrides`. Confirm the change in the entry editor.
- [ ] As a user without save rights, call the same tool. Expect "Entry not found or not editable." and no change.

## Preview
- Field settings: https://devbox.tail9f2cf6.ts.net:8443/admin/settings/fields
- Engagement CP: https://devbox.tail9f2cf6.ts.net:8443/admin/engagement
- Note: the preview loads the server checkout on `main`, not this branch. MCP behavior was checked in the disposable Docker testbench, not on the preview.

## Tests
- `tests/docker/run integration` — PASS, 19 tests and 77 assertions, 6 of them new MCP database tests (Craft 5.12.3, MySQL 8).
- `composer test:unit` (Docker, PHP 8.2) — PASS, 59 tests and 202 assertions.
- `vendor/bin/phpstan analyse --memory-limit=1G` — PASS (4 errors in the new code fixed this pass).
- `vendor/bin/ecs check` on the MCP files — PASS.
- Live `craft mcp/serve` as admin, editor, viewer and member — tool discovery, totals, settings save and rejection, override save and rejection, and role denials all as expected. See `docs/passes.md`.
- `composer audit` (testbench, Craft 5.12.3) — no advisories. `npm audit` — 0 vulnerabilities.
