# Engagement through Craft MCP

Requires Craft 5.12 or newer and an authenticated Craft MCP connection. On earlier Craft 5 versions the plugin works normally without registering MCP handlers. Moderation and voting through MCP are outside this feature.

## What Craft already provides

The implementation was compared with Craft's tagged 5.12.0 source and the project's locked 5.12.1 dependencies before adding tools:

- `elements_get` and `elements_list` authorize the element and serialize only requested, visible fields. By default Engagement's `serializeValue()` returns a JSON **string** containing editor configuration; it omits aggregate counts. No voter rows are serialized.
- `configuration_get` and `configuration_update`, with `type: "fields"`, already read and save each Engagement field's settings, including defaults, guest handling, icon mode, and editor override switches. They use Craft's field service and the field's CP validation rules. No additional Engagement settings tool is needed.
- Native `elements_update` accepts the field's serialized configuration, but does not describe individual Engagement overrides. Engagement adds one structured partial-update tool with explicit override validation that saves directly, independently of any entry adapter's review workflow.

Craft 5.12.0 calls the native tools `elements.get`, `elements.list`, `configuration.get`, and `configuration.update`. Craft 5.12.1 uses the underscore names above. Discover the names offered by your server. Engagement uses the shared serialization event, without matching or replacing native tool names, so both spellings receive the same output. Its own tool is named `engagement_update_overrides` on both versions.

Source references: [Craft 5.12.0 element serializer](https://github.com/craftcms/cms/blob/5.12.0/src/mcp/serializers/ElementSerializer.php), [5.12.1 configuration tools](https://github.com/craftcms/cms/blob/5.12.1/src/mcp/capabilities/Configuration.php), [native field operations](https://github.com/craftcms/cms/blob/5.12.1/src/mcp/capabilities/Fields.php).

## Read totals and editor configuration

Call `elements_get` with the element type, ID, site, and the field handles you want:

```json
{"type":"entries","id":123,"siteId":1,"fields":["rating","likes","favorites"]}
```

The Engagement fields in the returned element are objects:

```json
{
  "rating": {
    "totals": {"average":4.5,"count":2},
    "configuration": {"enabled":true,"scale":5,"icon":"star"},
    "editableOverrides": ["enabled","scale","icon"]
  },
  "likes": {"totals":{"likeCount":3,"dislikeCount":1}},
  "favorites": {"totals":{"favoriteCount":7}}
}
```

This example abbreviates configuration and override lists; each field includes all three keys. `configuration` is the **effective** editor value after applying defaults and the field's override policy, rather than raw stored data or a record of which values were inherited. Rating `count` is the vote count. Totals come from the existing field aggregate services for that element and site.

The serializer retains Craft's field selection behavior: `fields: []` returns metadata only, and explicitly selected or default-included visible Engagement fields receive structured values. Hidden or omitted fields are never added. Public MCP output is unchanged. Database storage and normal front-end field rendering are unchanged.

Only aggregate totals and editor configuration are returned. Guest session identifiers/hashes, voter IDs, individual votes, current-user votes, and current-user favorite state are excluded.

## Read or change field settings

First call `configuration_schema` with `{"type":"fields","operation":"update"}` for the server's accepted attributes. Read a field:

```json
{"type":"fields","identifier":{"handle":"rating"}}
```

Use `configuration_get` for that request, then `configuration_update` to change settings:

```json
{
  "type":"fields",
  "identifier":{"handle":"rating"},
  "attributes":{"settings":{"allowGuestRatings":true,"allowEditorOverrides":true,"icon":"heart"}}
}
```

Where supported, pass the `revision` returned by the read as `expectedRevision` to prevent overwriting a newer change. Omitted settings are retained. Read the returned settings to confirm the result. The CP's native rights apply: an administrator can read field configuration; changing it also requires `allowAdminChanges`. Craft's MCP admin OAuth scope is required. These are the same restrictions used by the CP field management controller, not a new plugin permission.

## Change an entry's overrides

Call `engagement_update_overrides`:

```json
{
  "entryId":123,
  "siteId":1,
  "fieldHandle":"rating",
  "overrides":{"enabled":true,"headingText":"Rate this article","scale":10}
}
```

`entryId`, `fieldHandle`, and the `overrides` object are required. `siteId` is optional and uses Craft's native entry lookup default when omitted; specify it for multisite content. Saved drafts can be addressed by their own entry ID under Craft's draft permissions.

The response includes `entryId`, `siteId`, `field`, `totals`, `configuration`, and `editableOverrides`. Only supplied override keys change. This saves the entry immediately through Craft's element service and does not queue a suggestion or call MCP Review. It does not edit field settings or vote records.

Read `editableOverrides` first: the field's `allowEditorOverrides` and each `allowOverride…` switch determine the available keys. The possible keys are:

| Fields | Override keys |
| --- | --- |
| All three | `enabled`, `icon`, `emojiIcon`, `customSvg` (where present), `headingText` |
| Ratings | `scale`, `allowGuestRatings`, `allowUserRatingChange`, `clickToRateText`, `yourRatingText` |
| Likes | `likeEmojiIcon`, `dislikeEmojiIcon`, `likeCustomSvg`, `dislikeCustomSvg`, `beforeLikeColor`, `afterLikeColor`, `beforeDislikeColor`, `afterDislikeColor`, `allowGuestInteractions`, `allowUserVoteChange`, `likeText`, `dislikeText` |
| Favorites | `beforeFavoriteColor`, `afterFavoriteColor`, `allowGuestInteractions`, `favoriteText`, `unfavoriteText` |

Likes' `emojiIcon` is a legacy alias; prefer `likeEmojiIcon` and `dislikeEmojiIcon`. Likes has separate SVG keys instead of `customSvg`. Boolean inputs must be JSON booleans; scale must be an integer. String properties accept strings, and nullable string properties also accept null. Null follows the existing field normalizer's fallback-to-default behavior. Unknown keys, totals, voter data, disallowed switches, invalid types, invalid icons, and invalid scale values are rejected before saving. CP field validators check the merged configuration, including required SVG/emoji values. Existing field normalization and rendering sanitization still apply.

The acting user needs CP access, permission to view and save the entry in that site, and an editable Engagement field in its conditional field layout. Native MCP discovery also enforces the write OAuth scope. Entry save authorization is checked again after applying values. Save validation errors are returned as tool errors.

## Verification scope

`composer test:unit` covers the real native serializers and field settings operations with mocked application/database boundaries, all three Engagement types, registration/schema discovery, override validation, and allowed/denied authorization. See [passes.md](passes.md) for commands, results, and remaining database/live-server checks; these unit tests do not prove database persistence or OAuth transport behavior.
