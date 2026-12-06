<?php

declare(strict_types=1);

namespace jtdev\craftengagement\mcp;

use Craft;
use craft\base\Element;
use craft\elements\Entry;
use craft\mcp\attributes\RequiresPermission;
use craft\mcp\Authorization;
use craft\mcp\elements\ElementAdapterRegistry;
use craft\mcp\McpActor;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;

final class Overrides
{
    public function __construct(private McpActor $actor, private ElementAdapterRegistry $adapters)
    {
    }

    /** @param array<string, mixed> $overrides */
    #[McpTool(
        name: 'engagement_update_overrides',
        description: 'Saves per-entry Engagement editor overrides directly. Read the field through elements_get first for configuration and editableOverrides. Does not change field settings or votes; does not use MCP Review.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false),
    )]
    #[RequiresPermission('accessCp')]
    public function update(
        int $entryId,
        string $fieldHandle,
        #[Schema(type: 'object', additionalProperties: true)]
        array $overrides,
        ?int $siteId = null,
    ): array {
        $actor = $this->actor->user();
        if (!$actor->can('accessCp')) {
            throw new ToolCallException('Control panel access is required.');
        }
        $adapter = $this->adapters->find('entries');
        if ($adapter === null) {
            throw new ToolCallException('Entry support is unavailable.');
        }
        $entry = $adapter->find($entryId, null, $siteId);
        if (!$entry instanceof Entry || !$adapter->canView($actor, $entry) || !Authorization::allows($actor, 'save', $entry)) {
            throw new ToolCallException('Entry not found or not editable.');
        }
        $field = null;
        foreach ($entry->getFieldLayout()?->getEditableCustomFieldElements($entry) ?? [] as $layoutField) {
            $candidate = $layoutField->getField();
            if ($candidate->handle === $fieldHandle && FieldData::supports($candidate)) {
                $field = $candidate;
                break;
            }
        }
        if ($field === null) {
            throw new ToolCallException('Engagement field not found or not editable.');
        }
        $entry->setFieldValue($fieldHandle, FieldData::patch($field, $entry, $overrides));
        // Recheck permissions after changing values, as native MCP does.
        if (!Authorization::allows($actor, 'save', $entry)) {
            throw new ToolCallException('Entry is not editable.');
        }
        // Existing drafts may be incomplete, just as in Craft's native MCP save path.
        $entry->setScenario($entry->getIsDraft() ? Element::SCENARIO_ESSENTIALS : Element::SCENARIO_LIVE);
        if (!Craft::$app->getElements()->saveElement($entry)) {
            throw new ToolCallException(implode("\n", $entry->getErrorSummary(true)) ?: 'Entry could not be saved.');
        }
        return ['entryId' => $entry->id, 'siteId' => $entry->siteId, 'field' => $fieldHandle, ...FieldData::read($field, $entry)];
    }
}
