<?php

declare(strict_types=1);

namespace jtdev\craftengagement\mcp;

use craft\base\ElementInterface;
use craft\base\FieldInterface;
use craft\helpers\Json;
use jtdev\craftengagement\fields\FavoritesField;
use jtdev\craftengagement\fields\LikesField;
use jtdev\craftengagement\fields\RatingField;
use Mcp\Exception\ToolCallException;

final class FieldData
{
    public static function supports(FieldInterface $field): bool
    {
        return $field instanceof RatingField || $field instanceof LikesField || $field instanceof FavoritesField;
    }

    /** Effective editor configuration, without aggregates or voter identity. */
    public static function configuration(FieldInterface $field, ElementInterface $element): array
    {
        return Json::decode($field->serializeValue($element->getFieldValue($field->handle), $element));
    }

    public static function read(FieldInterface $field, ElementInterface $element): array
    {
        $value = $element->getFieldValue($field->handle);
        $totals = match (true) {
            $field instanceof RatingField => ['average' => $value->average, 'count' => $value->voteCount],
            $field instanceof LikesField => ['likeCount' => $value->likeCount, 'dislikeCount' => $value->dislikeCount],
            $field instanceof FavoritesField => ['favoriteCount' => $value->favoriteCount],
            default => throw new ToolCallException('Not an Engagement field.'),
        };
        return [
            'totals' => $totals,
            'configuration' => self::configuration($field, $element),
            'editableOverrides' => self::editableKeys($field),
        ];
    }

    /** Keys follow the same switches as normalizeValue() and the CP editor. */
    public static function editableKeys(FieldInterface $field): array
    {
        if (!($field instanceof RatingField || $field instanceof LikesField || $field instanceof FavoritesField) || !$field->allowEditorOverrides) {
            return [];
        }
        $keys = ['enabled' => 'allowOverrideWidgetEnabled'];
        $configuration = Json::decode($field->serializeValue($field->normalizeValue(null, null), null));
        foreach (array_keys($configuration) as $key) {
            // Likes serializes this legacy alias for reads, but its explicit
            // like/dislike values take precedence when normalizing a saved patch.
            if ($field instanceof LikesField && $key === 'emojiIcon') {
                continue;
            }
            $keys[$key] ??= match (true) {
                in_array($key, ['icon', 'emojiIcon', 'likeEmojiIcon', 'dislikeEmojiIcon', 'customSvg', 'likeCustomSvg', 'dislikeCustomSvg'], true) => 'allowOverrideIconAppearance',
                str_ends_with($key, 'Color') => 'allowOverrideIconColors',
                str_starts_with($key, 'allow') => 'allowOverride' . substr($key, 5),
                default => 'allowOverride' . ucfirst($key),
            };
        }
        return array_keys(array_filter($keys, static fn(string $switch): bool => $field->$switch ?? false));
    }

    /** Reject unknown keys/types before the CP normalizer can coerce them. */
    public static function patch(FieldInterface $field, ElementInterface $element, array $patch): array
    {
        $configuration = self::configuration($field, $element);
        $editable = self::editableKeys($field);
        $candidate = clone $field;
        $attributes = [];
        foreach ($patch as $key => $value) {
            if (!in_array($key, $editable, true)) {
                throw new ToolCallException("Override '$key' is unavailable for this field.");
            }
            $property = $key === 'enabled' ? 'defaultEnabled' : $key;
            $type = (new \ReflectionProperty($candidate, $property))->getType();
            $valid = match ($type instanceof \ReflectionNamedType ? $type->getName() : null) {
                'bool' => is_bool($value),
                'int' => is_int($value),
                'string' => is_string($value) || ($value === null && $type->allowsNull()),
                default => false,
            };
            if (!$valid) {
                throw new ToolCallException("Invalid type for '$key'.");
            }
        }
        foreach (array_replace($configuration, $patch) as $key => $value) {
            $property = $key === 'enabled' ? 'defaultEnabled' : $key;
            // Rating resolves a null SVG override to the field default. Validate
            // that effective value, while keeping the null reset in the patch.
            $candidate->$property = $field instanceof RatingField && $key === 'customSvg' && $value === null
                ? $field->customSvg
                : $value;
            $attributes[] = $property;
        }
        // Use the field's CP validators (including allowed icons and scale limits).
        if (!$candidate->validate($attributes)) {
            throw new ToolCallException(implode("\n", $candidate->getErrorSummary(true)));
        }
        return array_replace($configuration, $patch);
    }
}
