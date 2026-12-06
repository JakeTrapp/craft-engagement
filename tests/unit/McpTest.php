<?php

declare(strict_types=1);

use craft\config\GeneralConfig;
use craft\elements\Entry;
use craft\elements\User;
use craft\fieldlayoutelements\CustomField;
use craft\mcp\CapabilityRegistry;
use craft\mcp\elements\adapters\EntryAdapter;
use craft\mcp\elements\ElementAdapterRegistry;
use craft\mcp\events\ElementSerializing;
use craft\mcp\McpActor;
use craft\mcp\serializers\ElementSerializer;
use craft\models\FieldLayout;
use craft\services\Config;
use craft\services\Elements;
use craft\web\Application;
use jtdev\craftengagement\fields\FavoritesField;
use jtdev\craftengagement\fields\LikesField;
use jtdev\craftengagement\fields\RatingField;
use jtdev\craftengagement\mcp\FieldData;
use jtdev\craftengagement\mcp\Integration;
use jtdev\craftengagement\mcp\Overrides;
use jtdev\craftengagement\models\Favorite;
use jtdev\craftengagement\models\Like;
use jtdev\craftengagement\models\Rating;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class McpTest extends TestCase
{
    private mixed $previousApp;
    private Application $app;
    private Elements $elements;

    protected function setUp(): void
    {
        $this->previousApp = Craft::$app;
        $this->app = $this->getMockBuilder(Application::class)->disableOriginalConstructor()
            ->onlyMethods(['getConfig', 'getElements', 'getI18n'])->getMock();
        $i18n = $this->createMock(\yii\i18n\I18N::class);
        $i18n->method('translate')->willReturnCallback(static fn($category, $message) => $message);
        $this->app->method('getI18n')->willReturn($i18n);
        $this->app->language = 'en-US';
        $config = $this->createMock(Config::class);
        $config->method('getGeneral')->willReturn(new GeneralConfig());
        $config->method('getConfigFromFile')->willReturn([]);
        $this->app->method('getConfig')->willReturn($config);
        $this->elements = $this->createMock(Elements::class);
        $this->app->method('getElements')->willReturn($this->elements);
        Craft::$app = $this->app;
    }

    protected function tearDown(): void
    {
        Craft::$app = $this->previousApp;
    }

    public static function types(): array
    {
        return [
            'ratings' => [RatingField::class, Rating::class, ['average' => 4.5, 'count' => 2]],
            'likes' => [LikesField::class, Like::class, ['likeCount' => 3, 'dislikeCount' => 1]],
            'favorites' => [FavoritesField::class, Favorite::class, ['favoriteCount' => 7]],
        ];
    }

    #[DataProvider('types')]
    public function testNativeSerializerEnrichesOnlyRequestedVisibleFields(string $fieldClass, string $modelClass, array $totals): void
    {
        $field = new $fieldClass(['handle' => 'engagement', 'allowEditorOverrides' => true]);
        $value = new $modelClass($field instanceof RatingField ? ['average' => 4.5, 'voteCount' => 2] : $totals);
        // 'count' is an output name, not a Rating model property.
        [$entry, $layout] = $this->entry($field, $value);
        $serializer = new ElementSerializer(new McpActor());
        $native = $serializer->serialize($entry, data: [], fields: ['engagement']);
        self::assertIsString($native['engagement'], 'Core serializes Engagement to a configuration JSON string.');
        Integration::register();
        try {
            $enriched = $serializer->serialize($entry, data: [], fields: ['engagement']);
            self::assertSame($totals, $enriched['engagement']['totals']);
            self::assertIsArray($enriched['engagement']['configuration']);
            self::assertContains('enabled', $enriched['engagement']['editableOverrides']);
            self::assertSame([], $serializer->serialize($entry, data: [], fields: []));
            $json = json_encode($enriched);
            foreach (['session', 'userVote', 'isFavorited', 'userId', 'elementId', 'fieldId'] as $private) {
                self::assertStringNotContainsString($private, $json);
            }
        } finally {
            \yii\base\Event::off(ElementSerializer::class, ElementSerializer::EVENT_SERIALIZING);
            \yii\base\Event::off(\craft\services\Mcp::class, \craft\services\Mcp::EVENT_REGISTER_CAPABILITY_TYPES);
        }
    }

    public function testHookDoesNotAddHiddenFieldsOrChangePublicResponses(): void
    {
        $field = new LikesField(['handle' => 'likes']);
        [$entry] = $this->entry($field, new Like(), false);
        $event = new ElementSerializing(['element' => $entry, 'serializedData' => []]);
        Integration::serialize($event);
        self::assertSame([], $event->serializedData);
        $event->public = true;
        $event->serializedData = ['likes' => 'native'];
        Integration::serialize($event);
        self::assertSame(['likes' => 'native'], $event->serializedData);
    }

    #[DataProvider('types')]
    public function testPartialOverrideValidationAndSwitches(string $fieldClass, string $modelClass): void
    {
        $field = new $fieldClass(['handle' => 'engagement', 'allowEditorOverrides' => true]);
        [$entry] = $this->entry($field, new $modelClass(['headingText' => 'Keep me']));
        $patch = FieldData::patch($field, $entry, ['enabled' => false]);
        self::assertFalse($patch['enabled']);
        self::assertSame('Keep me', $patch['headingText']);
        $field->allowOverrideWidgetEnabled = false;
        self::assertNotContains('enabled', FieldData::editableKeys($field));
        $this->expectException(ToolCallException::class);
        FieldData::patch($field, $entry, ['enabled' => true]);
    }

    public function testLikesOffersCanonicalEmojiOverridesAndRejectsTheReadAlias(): void
    {
        $field = new LikesField(['handle' => 'likes', 'allowEditorOverrides' => true]);
        [$entry] = $this->entry($field, new Like());
        self::assertNotContains('emojiIcon', FieldData::editableKeys($field));
        self::assertContains('likeEmojiIcon', FieldData::editableKeys($field));
        self::assertContains('dislikeEmojiIcon', FieldData::editableKeys($field));
        $value = $field->normalizeValue(FieldData::patch($field, $entry, [
            'icon' => 'emoji', 'likeEmojiIcon' => '🔥', 'dislikeEmojiIcon' => '❄️',
        ]));
        self::assertSame('🔥', $value->likeEmojiIcon);
        self::assertSame('❄️', $value->dislikeEmojiIcon);
        $this->expectException(ToolCallException::class);
        FieldData::patch($field, $entry, ['emojiIcon' => '🔥']);
    }

    public function testRatingSvgResetValidatesDefaultAndPreservesNullPatch(): void
    {
        $field = new RatingField([
            'handle' => 'rating', 'allowEditorOverrides' => true, 'icon' => 'customSvg',
            'customSvg' => '<svg><path d="M0 0h10v10z"/></svg>',
        ]);
        [$entry] = $this->entry($field, new Rating(['icon' => 'customSvg', 'customSvg' => '<svg><circle r="5"/></svg>']));
        $patch = FieldData::patch($field, $entry, ['customSvg' => null]);
        self::assertNull($patch['customSvg']);
        self::assertSame($field->customSvg, $field->normalizeValue($patch)->customSvg);

        $field->customSvg = null;
        $this->expectException(ToolCallException::class);
        FieldData::patch($field, $entry, ['customSvg' => null]);
    }

    public static function invalidPatches(): array
    {
        return [
            'unknown key' => [['sessionId' => 'private']],
            'aggregate write' => [['likeCount' => 999]],
            'bool coercion' => [['enabled' => 'false']],
            'invalid icon' => [['icon' => 'invalid']],
            'missing svg' => [['icon' => 'customSvg']],
            'array text' => [['headingText' => ['x']]],
        ];
    }

    #[DataProvider('invalidPatches')]
    public function testInvalidOverridesAreRejected(array $patch): void
    {
        $field = new LikesField(['handle' => 'likes', 'allowEditorOverrides' => true]);
        [$entry] = $this->entry($field, new Like());
        $this->expectException(ToolCallException::class);
        FieldData::patch($field, $entry, $patch);
    }

    public static function permissions(): array
    {
        return [
            'allowed' => [true, true, true, true, true, true],
            'no CP access' => [false, true, true, true, true, false],
            'cannot view entry' => [true, false, true, true, true, false],
            'cannot save entry' => [true, true, false, true, true, false],
            'field hidden/read only' => [true, true, true, false, true, false],
            'overrides disabled' => [true, true, true, true, false, false],
        ];
    }

    #[DataProvider('permissions')]
    public function testOverrideToolChecksAllPermissions(bool $cp, bool $view, bool $save, bool $editable, bool $overrides, bool $allowed): void
    {
        $field = new LikesField(['handle' => 'likes', 'allowEditorOverrides' => $overrides]);
        [$entry] = $this->entry($field, new Like(), $editable);
        $actor = $this->createMock(User::class);
        $actor->method('can')->with('accessCp')->willReturn($cp);
        $mcpActor = $this->createMock(McpActor::class);
        $mcpActor->method('user')->willReturn($actor);
        $adapter = $this->createMock(EntryAdapter::class);
        $adapter->method('find')->with(42, null, 2)->willReturn($entry);
        $adapter->method('canView')->with($actor, $entry)->willReturn($view);
        $registry = $this->createMock(ElementAdapterRegistry::class);
        $registry->method('find')->with('entries')->willReturn($adapter);
        $this->elements->method('canSave')->with($entry, $actor)->willReturn($save);
        $this->elements->expects($allowed ? self::once() : self::never())->method('saveElement')->with($entry)->willReturn(true);
        $entry->expects($allowed ? self::once() : self::never())->method('setScenario')->with(\craft\base\Element::SCENARIO_LIVE);
        if (!$allowed) {
            $this->expectException(ToolCallException::class);
        }
        $result = (new Overrides($mcpActor, $registry))->update(42, 'likes', ['enabled' => false], 2);
        self::assertFalse($result['configuration']['enabled']);
    }

    public function testToolIsDiscoverableWithObjectInputAndWriteAnnotation(): void
    {
        $definitions = (new CapabilityRegistry([Overrides::class]))->definitions()->getTools();
        self::assertCount(1, $definitions);
        $tool = array_values($definitions)[0]->tool;
        self::assertSame('engagement_update_overrides', $tool->name);
        self::assertFalse($tool->annotations->readOnlyHint);
        self::assertSame('object', $tool->inputSchema['properties']['overrides']['type']);
    }

    public static function settingPermissions(): array
    {
        return [
            'admin reads' => [true, false, false, true],
            'admin writes' => [true, true, true, true],
            'admin changes disabled' => [true, false, true, false],
            'member reads denied' => [false, true, false, false],
            'member writes denied' => [false, true, true, false],
        ];
    }

    #[DataProvider('settingPermissions')]
    public function testNativeSettingsAuthorization(bool $admin, bool $adminChanges, bool $write, bool $allowed): void
    {
        $actor = $this->getMockBuilder(User::class)->disableOriginalConstructor()->getMock();
        $actor->admin = $admin;
        $mcpActor = $this->createMock(McpActor::class);
        $mcpActor->method('user')->willReturn($actor);
        $container = $this->createMock(\craft\mcp\CapabilityContainer::class);
        // A schema call exercises native authorization before any configuration is read or written.
        $configuration = new \craft\mcp\capabilities\Configuration(
            $mcpActor,
            new GeneralConfig(['allowAdminChanges' => $adminChanges]),
            new \craft\mcp\schema\ConfigurationSchema(new \Mcp\Capability\Discovery\SchemaGenerator(new \Mcp\Capability\Discovery\DocBlockParser())),
            new \Mcp\Capability\Discovery\SchemaValidator(),
            $container,
            $this->createMock(\craft\services\ProjectConfig::class),
        );
        if (!$allowed) {
            $this->expectException(ToolCallException::class);
        }
        $schema = $configuration->schema(
            \craft\mcp\enums\ConfigurationType::Fields,
            $write ? \craft\mcp\enums\ConfigurationOperation::Update : \craft\mcp\enums\ConfigurationOperation::Get,
        );
        self::assertNotEmpty($schema);
    }

    #[DataProvider('types')]
    public function testNativeFieldToolsReadAndUpdatePluginSettings(string $fieldClass): void
    {
        $field = new $fieldClass(['id' => 12, 'name' => 'Engagement', 'handle' => 'engagement']);
        $fields = $this->getMockBuilder(\craft\services\Fields::class)
            ->onlyMethods(['getFieldByHandle', 'saveField'])->getMock();
        $fields->method('getFieldByHandle')->with('engagement')->willReturn($field);
        $fields->expects(self::once())->method('saveField')->willReturnCallback(static function($candidate) {
            // Exercise the same CP settings validators without a project-config/database write.
            return $candidate->validate(array_keys($candidate->getSettings()));
        });
        $native = new \craft\mcp\capabilities\Fields($fields, new \craft\mcp\SensitiveValues(new \craft\services\Security()));
        $read = $native->get(handle: 'engagement')['field'];
        self::assertFalse($read['settings']['allowEditorOverrides']);
        self::assertTrue($read['settings']['defaultEnabled']);
        self::assertArrayHasKey('icon', $read['settings']);
        $session = $this->createMock(\Mcp\Server\Session\SessionInterface::class);
        $request = new \Mcp\Schema\Request\CallToolRequest('fields.update', ['settings' => ['defaultEnabled' => false, 'allowEditorOverrides' => true]]);
        $context = new \Mcp\Server\RequestContext($session, $request);
        $saved = $native->update($context, currentHandle: 'engagement', settings: $request->arguments['settings'])['field'];
        self::assertFalse($saved['settings']['defaultEnabled']);
        self::assertTrue($saved['settings']['allowEditorOverrides']);
        self::assertSame($read['settings']['icon'], $saved['settings']['icon']);
    }

    public function testAnonymousOverrideCallIsDeniedBeforeLookingUpAnEntry(): void
    {
        $actor = $this->createMock(McpActor::class);
        $actor->method('user')->willThrowException(new ToolCallException('Authentication is required.'));
        $registry = $this->createMock(ElementAdapterRegistry::class);
        $registry->expects(self::never())->method('find');
        $this->elements->expects(self::never())->method('saveElement');
        $this->expectException(ToolCallException::class);
        (new Overrides($actor, $registry))->update(42, 'likes', ['enabled' => false]);
    }

    private function entry($field, $value, bool $visible = true): array
    {
        $entry = $this->getMockBuilder(Entry::class)->disableOriginalConstructor()
            ->onlyMethods(['getFieldLayout', 'getFieldValue', 'setFieldValue', 'setScenario'])->getMock();
        $layout = $this->createMock(FieldLayout::class);
        $layout->method('getVisibleCustomFields')->willReturn($visible ? [$field] : []);
        $custom = $this->createMock(CustomField::class);
        $custom->method('getField')->willReturn($field);
        $layout->method('getEditableCustomFieldElements')->willReturn($visible ? [$custom] : []);
        $entry->method('getFieldLayout')->willReturn($layout);
        $entry->method('getFieldValue')->willReturnCallback(static function() use (&$value) {
            return $value;
        });
        $entry->method('setFieldValue')->willReturnCallback(static function($handle, $input) use (&$value, $field) {
            $value = $field->normalizeValue($input);
        });
        return [$entry, $layout];
    }
}
