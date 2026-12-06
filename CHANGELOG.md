# Release Notes for Engagement
## 1.2.0 - 2026-12-06

### Added
- MCP support for Craft 5.12 and later. AI agents connected to Craft's MCP server can read Rating, Likes and Favorites totals (rating average and count, like and dislike counts, favorite count) and each field's effective settings through Craft's element tools. No voter data is included.
- Added the `engagement_update_overrides` MCP tool, which saves per-entry editor overrides. It requires control panel access, permission to save the entry, and an editable field, and it validates input the same way the control panel does.
- Engagement field settings can be read and changed through Craft's own MCP configuration tools, with the same admin rules and validation as the control panel.

On Craft versions before 5.12, no MCP features are registered and the plugin works as before.

## 1.1.0 - 2026-11-24

> [!IMPORTANT]
> This release includes a one-way database migration that hashes stored guest session IDs. Back up your database before upgrading, then run `php craft migrate/all` (or apply the update in the control panel). The front end returns 503 until migrations have run. Grant the new delete permission to any non-admin moderators.

### Security
- Votes on nested Matrix entries now require a published owner chain in the requested site, preventing votes on content inside disabled, pending or expired pages.
- Guest-ID migration now converts raw 64-character hexadecimal session IDs too, and the database schema advances so Craft actually runs the migration on existing installations.
- Vote updates, moderation deletion and recounts now lock their aggregate before reading totals, preventing concurrent rating changes and like/dislike switches from corrupting counters.
- Moderation actions now require a control panel request and the “Access Engagement” permission. Previously any logged-in front-end user could reach them through `actions/engagement/moderation/*`, including deleting votes.
- Added a new “Delete ratings, likes and favorites from moderation” user permission, required to delete rows. Admins have it automatically; grant it to any non-admin moderators.
- Custom SVG icons are now passed through Craft’s SVG sanitizer before rendering, on the front end and in control panel previews. Editor-supplied SVGs could previously run scripts.
- Icon colors are now limited to plain CSS color values, so style attributes can’t be injected.
- Inline widget scripts now always hex-encode `<`, `>`, `&` and quotes in JSON values.
- Vote endpoints now reject drafts, revisions, and disabled, pending or expired elements. They also check that the site exists and that the field belongs to the element’s field layout.
- Guest votes are now keyed by an HMAC of the session ID rather than the raw PHP session ID. A migration converts existing rows, so guests keep their votes.
- The Login URL setting must be a relative path or an http(s) URL.

### Fixed
- Restored the PHPStan command by explicitly installing its development dependency.
- Added a Docker-only test runtime for devboxes without host PHP or DDEV, and corrected fresh testbench materialization, PHP-router handling of index.php actions, URL matching, and control-panel login waits.
- Fixed a race where concurrent un-like/un-favorite requests could decrement counters twice.
- Vote endpoints now resolve the field through the element’s field layout, so fields with a layout-specific handle work.

## 1.0.2 - 2026-08-07
- Added opt-in `mode: 'deferred'` rendering for Blitz-safe Ratings, Likes, and Favorites widgets.
- Added the external `Engagement.init(root)` initializer and the bubbling `engagement:ready` browser event.
- Added `craft.engagement.registerDeferredAssets()` for loading the initializer from a cached outer template.
- Deferred widgets now carry token-free client configuration and fetch a fresh session CSRF token only when an allowed interaction is submitted.
- HTML and CSS template overrides run in normal and deferred modes; JS overrides remain unchanged in normal mode and are intentionally omitted in deferred mode.

## 1.0.1 - 2026-04-24

### Fixed
- Fixed entry editor icon mode panel visibility in side-panel editing contexts for Ratings, Likes, and Favorites (emoji/custom icon sections now reliably show and hide when switching modesas well as color selections).

### Improved
- Improved plugin settings and field settings help text.
- Added documentation links and clearer tooltip messaging for guest interactions, icon modes, editor overrides, and widget previews.
- Changed Default Enabled State for the 3 fields to true
- Accessibility Updates for front end rendered widgets
