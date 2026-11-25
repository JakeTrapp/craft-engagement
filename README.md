# Engagement

Turn passive content into active content.

**Engagement** gives Craft sites production-ready Ratings, Likes/Dislikes, and Favorites fields with flexible guest handling, per-entry editor overrides, and front-end template control.

If you want higher dwell time, clearer audience signals, and easy social proof without custom plugin development, this is the fastest path.

## Why teams buy this plugin

- Adds 3 high-impact interaction systems in one install
- Works with guests and logged-in users
- Gives editors safe per-entry control without developer tickets
- Includes moderation and recount tools for confidence at scale
- Supports full front-end template overrides when you want custom UX

## Requirements

- Craft CMS 5+
- PHP 8.2+

## Documentation

Full technical documentation is available at https://www.jtdevelop.com/development/plugins/engagement

## MCP support

Craft 5.12 and later include an MCP server, so AI agents can work with a site as a signed-in Craft user. Engagement plugs into it. On earlier Craft versions nothing is registered and the plugin works as before. MCP can't be used to vote or moderate.

### Read totals

Use Craft's `elements_get` or `elements_list` (called `elements.get` and `elements.list` in Craft 5.12.0) and request the Engagement field handles. Each field comes back as an object instead of Craft's default JSON string:

```json
{
  "rating": {
    "totals": {"average": 4.5, "count": 2},
    "configuration": {"enabled": true, "scale": 5, "icon": "star", "...": "..."},
    "editableOverrides": ["enabled", "scale", "headingText"]
  },
  "likes": {"totals": {"likeCount": 3, "dislikeCount": 1}, "...": "..."},
  "favorites": {"totals": {"favoriteCount": 7}, "...": "..."}
}
```

- `totals` are the stored counts for that element and site. Rating `count` is the number of votes.
- `configuration` holds the settings actually in effect for the entry: the field defaults, plus any overrides the field allows.
- `editableOverrides` lists the override keys allowed by the field's settings. Saving also requires the entry and field permissions described below.

Only fields the user can already see, and that were requested, are changed. Public MCP output stays as Craft serializes it. No voter data is returned: no guest session hashes, voter IDs, individual votes or the current user's vote or favorite.

### Field settings

Field settings use Craft's own tools. Call `configuration_get` or `configuration_update` with `"type": "fields"`; Craft 5.12.0 names them `configuration.get` and `configuration.update`. For example:

```json
{"type": "fields", "identifier": {"handle": "rating"},
 "attributes": {"settings": {"allowGuestRatings": true, "allowEditorOverrides": true, "icon": "heart"}}}
```

The rules match the control panel. Reading field settings requires an admin. Changing them also needs `allowAdminChanges` enabled, plus the MCP admin scope when connecting over OAuth. The field's control-panel validators run on every change, so for example an unknown icon is rejected. Settings you leave out stay as they are.

### Per-entry overrides: `engagement_update_overrides`

```json
{"entryId": 123, "siteId": 1, "fieldHandle": "rating",
 "overrides": {"enabled": true, "scale": 10, "headingText": "Rate this article"}}
```

- Only the keys you send change. The change is saved right away (it doesn't go through MCP Review). The response contains `entryId`, `siteId`, `field`, `totals`, `configuration` and `editableOverrides`.
- The acting user needs control-panel access, permission to view and save the entry in that site, and the field must be editable for them in the entry's field layout. Over OAuth, the MCP write scope is also needed. If any check fails, nothing is saved.
- The allowed keys come from the field's `allowEditorOverrides` setting and its individual `allowOverride…` switches. Read `editableOverrides` first.
- Input is checked the same way the control panel checks it. Booleans must be real JSON booleans and `scale` must be an integer within the configured maximum. Strings must be strings; nullable text accepts `null`, which falls back to the field default. Unknown keys, counts and invalid icons are rejected. So is a custom SVG or emoji icon mode that has no icon set.

| Field | Override keys (when the field allows them) |
| --- | --- |
| All | `enabled`, `icon`, `headingText` |
| Ratings | `emojiIcon`, `scale`, `customSvg`, `allowGuestRatings`, `allowUserRatingChange`, `clickToRateText`, `yourRatingText` |
| Likes | `likeEmojiIcon`, `dislikeEmojiIcon`, `likeCustomSvg`, `dislikeCustomSvg`, `beforeLikeColor`, `afterLikeColor`, `beforeDislikeColor`, `afterDislikeColor`, `allowGuestInteractions`, `allowUserVoteChange`, `likeText`, `dislikeText` |
| Favorites | `emojiIcon`, `customSvg`, `beforeFavoriteColor`, `afterFavoriteColor`, `allowGuestInteractions`, `favoriteText`, `unfavoriteText` |

Likes includes the legacy `emojiIcon` alias in its read configuration. Set `likeEmojiIcon` and `dislikeEmojiIcon` to change its icons.
