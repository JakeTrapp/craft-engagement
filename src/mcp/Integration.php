<?php

declare(strict_types=1);

namespace jtdev\craftengagement\mcp;

use craft\events\RegisterComponentTypesEvent;
use craft\mcp\events\ElementSerializing;
use craft\mcp\serializers\ElementSerializer;
use craft\services\Mcp;
use yii\base\Event;

final class Integration
{
    public static function register(): void
    {
        Event::on(Mcp::class, Mcp::EVENT_REGISTER_CAPABILITY_TYPES, static function(RegisterComponentTypesEvent $event): void {
            $event->types[] = Overrides::class;
        });
        Event::on(ElementSerializer::class, ElementSerializer::EVENT_SERIALIZING, self::serialize(...));
    }

    public static function serialize(ElementSerializing $event): void
    {
        // Public MCP has its own policy. Only enrich authenticated, already-visible,
        // already-requested fields; never add a hidden or omitted field to the response.
        if ($event->public) {
            return;
        }
        foreach ($event->element->getFieldLayout()?->getVisibleCustomFields($event->element) ?? [] as $field) {
            if (FieldData::supports($field) && array_key_exists($field->handle, $event->serializedData)) {
                $event->serializedData[$field->handle] = FieldData::read($field, $event->element);
            }
        }
    }
}
