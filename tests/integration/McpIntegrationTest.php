<?php

declare(strict_types=1);

namespace Tests\integration;

use Codeception\Test\Unit;
use Craft;
use craft\base\Element;
use craft\elements\Entry;
use craft\elements\User;
use craft\fields\PlainText;
use craft\helpers\StringHelper;
use craft\mcp\capabilities\Fields as NativeFields;
use craft\mcp\elements\ElementAdapterRegistry;
use craft\mcp\McpActor;
use craft\mcp\SensitiveValues;
use craft\mcp\serializers\ElementSerializer;
use craft\models\Section_SiteSettings;
use craft\models\Site;
use jtdev\craftengagement\fields\FavoritesField;
use jtdev\craftengagement\fields\LikesField;
use jtdev\craftengagement\fields\RatingField;
use jtdev\craftengagement\mcp\Overrides;
use jtdev\craftengagement\models\FavoritesAggregate;
use jtdev\craftengagement\models\LikesAggregate;
use jtdev\craftengagement\models\RatingAggregate;
use jtdev\craftengagement\models\RatingVote;
use jtdev\craftengagement\Plugin;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Server\RequestContext;
use Mcp\Server\Session\SessionInterface;
use Tests\Support\TestProject;

/**
 * Exercises the MCP integration against a real Craft install and database:
 * aggregate reads, persisted entry overrides with real user permissions, and
 * native field-settings updates through Craft's own MCP field operations.
 */
final class McpIntegrationTest extends Unit
{
    protected function _before(): void
    {
        Craft::$app->getIsMultiSite(true);
        Craft::$app->getIsMultiSite(true, true);
    }

    protected function _after(): void
    {
        Craft::$app->getUser()->setIdentity(null);
    }

    public function testNativeToolNamesAndPluginRegistration(): void
    {
        $registered = Craft::$app->get('mcp')->getCapabilityRegistry()->types();
        self::assertContains(Overrides::class, $registered);
        // Native tools are scanned separately from plugin registrations by Craft.
        $tools = (new \craft\mcp\CapabilityRegistry([
            \craft\mcp\capabilities\Elements::class,
            \craft\mcp\capabilities\Configuration::class,
            ...$registered,
        ]))->definitions()->getTools();
        $names = array_map(static fn($definition) => $definition->tool->name, array_values($tools));
        $separator = version_compare(Craft::$app->getVersion(), '5.12.1', '<') ? '.' : '_';
        self::assertContains('elements' . $separator . 'get', $names);
        self::assertContains('configuration' . $separator . 'update', $names);
        self::assertContains('engagement_update_overrides', $names);
    }

    public function testElementsSerializerReturnsDatabaseTotalsWithoutVoterData(): void
    {
        $project = TestProject::create([
            new RatingField(['name' => 'Rating', 'handle' => 'rating', 'scale' => 5]),
            new LikesField(['name' => 'Likes', 'handle' => 'likes']),
            new FavoritesField(['name' => 'Favorites', 'handle' => 'favorites']),
        ]);
        $entry = $project['entry'];
        $siteId = $project['siteId'];
        $plugin = Plugin::getInstance();
        $rating = $plugin->ratingAggregates->add(new RatingAggregate([
            'elementId' => (int)$entry->id, 'fieldId' => (int)$project['fields']['rating']->id, 'siteId' => $siteId,
            'ratingSum' => 9, 'voteCount' => 2, 'scale' => 5,
        ]));
        $plugin->ratingVotes->add(new RatingVote(['aggregateId' => $rating->id, 'sessionId' => str_repeat('a', 64), 'rating' => 5]));
        $plugin->likesAggregates->add(new LikesAggregate([
            'elementId' => (int)$entry->id, 'fieldId' => (int)$project['fields']['likes']->id, 'siteId' => $siteId,
            'likeCount' => 3, 'dislikeCount' => 1,
        ]));
        $plugin->favoritesAggregates->add(new FavoritesAggregate([
            'elementId' => (int)$entry->id, 'fieldId' => (int)$project['fields']['favorites']->id, 'siteId' => $siteId,
            'favoriteCount' => 7,
        ]));
        Craft::$app->getUser()->setIdentity($this->admin());

        $handles = array_map(static fn($field) => $field->handle, $project['fields']);
        $data = (new ElementSerializer(new McpActor()))->serialize(TestProject::reload($entry), data: [], fields: array_values($handles));

        self::assertEqualsWithDelta(4.5, $data[$handles['rating']]['totals']['average'], 0.001);
        self::assertSame(2, $data[$handles['rating']]['totals']['count']);
        self::assertSame(['likeCount' => 3, 'dislikeCount' => 1], $data[$handles['likes']]['totals']);
        self::assertSame(['favoriteCount' => 7], $data[$handles['favorites']]['totals']);
        self::assertSame(5, $data[$handles['rating']]['configuration']['scale']);
        $json = json_encode($data);
        self::assertStringNotContainsString(str_repeat('a', 64), $json, 'Guest session hashes must not be serialized.');
        foreach ($handles as $fieldHandle) {
            self::assertSame(['totals', 'configuration', 'editableOverrides'], array_keys($data[$fieldHandle]));
        }
        foreach (['"sessionId"', '"userId"', '"userRating"', '"userVote"', '"isFavorited"', '"elementId"', '"fieldId"'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
    }

    public function testEditorWithEntryRightsSavesOverridesToTheDatabase(): void
    {
        $project = TestProject::create(
            [new RatingField(['name' => 'Rating', 'handle' => 'rating', 'scale' => 5, 'allowEditorOverrides' => true])],
            ['rating' => ['headingText' => 'Keep me']],
        );
        $handle = $project['fields']['rating']->handle;
        Craft::$app->getUser()->setIdentity($this->editor($project, save: true));

        $result = $this->tool()->update((int)$project['entry']->id, $handle, ['scale' => 10, 'enabled' => false], $project['siteId']);

        self::assertSame(10, $result['configuration']['scale']);
        $stored = TestProject::reload($project['entry'])->getFieldValue($handle);
        self::assertSame(10, $stored->scale);
        self::assertFalse($stored->enabled);
        self::assertSame('Keep me', $stored->headingText, 'Partial updates keep other overrides.');
    }

    public function testMultisiteOverridesRespectTargetSiteAndSitePermissions(): void
    {
        $sites = Craft::$app->getSites();
        $primary = $sites->getPrimarySite();
        $secondary = new Site([
            'groupId' => $primary->groupId,
            'name' => 'MCP second site',
            'handle' => 'mcpSecond' . StringHelper::randomString(6),
            'language' => 'fr',
            'hasUrls' => false,
        ]);
        self::assertTrue($sites->saveSite($secondary));
        self::assertTrue(Craft::$app->getIsMultiSite(true));
        self::assertTrue(Craft::$app->getIsMultiSite(true, true));
        $project = TestProject::create([
            new RatingField(['name' => 'Rating', 'handle' => 'rating', 'translationMethod' => RatingField::TRANSLATION_METHOD_SITE, 'allowEditorOverrides' => true]),
        ], ['rating' => ['headingText' => 'Primary heading']]);
        $entry = $project['entry'];
        $handle = $project['fields']['rating']->handle;
        $section = $entry->getSection();
        $section->setSiteSettings([
            ...array_values($section->getSiteSettings()),
            new Section_SiteSettings(['siteId' => $secondary->id, 'hasUrls' => false]),
        ]);
        self::assertTrue(Craft::$app->getEntries()->saveSection($section));
        self::assertTrue(Craft::$app->getElements()->saveElement(TestProject::reload($entry)));
        $reloadSecondary = static fn() => Entry::find()->id($entry->id)->siteId($secondary->id)->status(null)->one();
        self::assertNotNull($reloadSecondary(), 'The same entry must exist in the second site.');

        $editor = $this->editor($project, save: true);
        $permissions = Craft::$app->getUserPermissions()->getPermissionsByUserId((int)$editor->id);
        self::assertTrue(Craft::$app->getUserPermissions()->saveUserPermissions((int)$editor->id, [
            ...$permissions, "editSite:$primary->uid",
        ]));
        Craft::$app->getUser()->setIdentity(User::find()->id($editor->id)->status(null)->one());
        self::assertFalse(Craft::$app->getUser()->getIdentity()->can("editSite:$secondary->uid"));
        self::assertTrue(Craft::$app->getIsMultiSite());
        self::assertSame($secondary->uid, $reloadSecondary()->getSite()->uid);
        self::assertFalse(Craft::$app->getElements()->canSave($reloadSecondary(), Craft::$app->getUser()->getIdentity()), 'Native site permission must deny this user.');
        try {
            $this->tool()->update((int)$entry->id, $handle, ['headingText' => 'Denied'], (int)$secondary->id);
            self::fail('Entry rights alone must not allow editing the second site.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('not editable', $e->getMessage());
        }
        self::assertSame('Primary heading', $reloadSecondary()->getFieldValue($handle)->headingText);

        self::assertTrue(Craft::$app->getUserPermissions()->saveUserPermissions((int)$editor->id, [
            ...$permissions, "editSite:$primary->uid", "editSite:$secondary->uid",
        ]));
        Craft::$app->getUser()->setIdentity(User::find()->id($editor->id)->status(null)->one());
        $result = $this->tool()->update((int)$entry->id, $handle, ['headingText' => 'Second site heading'], (int)$secondary->id);
        self::assertSame((int)$secondary->id, (int)$result['siteId']);
        self::assertSame('Second site heading', $reloadSecondary()->getFieldValue($handle)->headingText);
        self::assertSame('Primary heading', TestProject::reload($entry)->getFieldValue($handle)->headingText);
    }

    public function testIncompleteDraftOverrideSavesWithoutPublishing(): void
    {
        $project = TestProject::create([
            new RatingField(['name' => 'Rating', 'handle' => 'rating', 'allowEditorOverrides' => true]),
            new PlainText(['name' => 'Required', 'handle' => 'requiredText']),
        ], ['requiredText' => 'Canonical text']);
        $entry = $project['entry'];
        $handle = $project['fields']['rating']->handle;
        $requiredHandle = $project['fields']['requiredText']->handle;
        $type = $entry->getType();
        foreach ($type->getFieldLayout()->getCustomFieldElements() as $layoutField) {
            if ($layoutField->getField()->handle === $requiredHandle) {
                $layoutField->required = true;
            }
        }
        self::assertTrue(Craft::$app->getEntries()->saveEntryType($type));
        $admin = $this->admin();
        Craft::$app->getUser()->setIdentity($admin);
        $draft = Craft::$app->getDrafts()->createDraft(TestProject::reload($entry), (int)$admin->id, 'Incomplete draft');
        $draft->setFieldValue($requiredHandle, '');
        $draft->setScenario(Element::SCENARIO_LIVE);
        self::assertFalse($draft->validate(), 'The incomplete draft must fail live validation.');
        $draft->setScenario(Element::SCENARIO_ESSENTIALS);
        self::assertTrue(Craft::$app->getElements()->saveElement($draft));

        $result = $this->tool()->update((int)$draft->id, $handle, ['headingText' => 'Draft heading'], $project['siteId']);

        self::assertSame('Draft heading', $result['configuration']['headingText']);
        $saved = Entry::find()->id($draft->id)->drafts()->status(null)->one();
        self::assertNotNull($saved);
        self::assertTrue($saved->getIsDraft());
        self::assertSame('Draft heading', $saved->getFieldValue($handle)->headingText);
        self::assertEmpty($saved->getFieldValue($requiredHandle));
        self::assertNotSame('Draft heading', TestProject::reload($entry)->getFieldValue($handle)->headingText);
        self::assertSame('Canonical text', TestProject::reload($entry)->getFieldValue($requiredHandle));
    }

    public function testRatingSvgOverrideCanResetToFieldDefault(): void
    {
        $default = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h10v10z"/></svg>';
        $override = '<svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>';
        $project = TestProject::create([
            new RatingField(['name' => 'Rating', 'handle' => 'rating', 'allowEditorOverrides' => true, 'icon' => 'customSvg', 'customSvg' => $default]),
        ], ['rating' => ['customSvg' => $override]]);
        $handle = $project['fields']['rating']->handle;
        Craft::$app->getUser()->setIdentity($this->editor($project, save: true));
        self::assertSame($override, TestProject::reload($project['entry'])->getFieldValue($handle)->customSvg);

        $result = $this->tool()->update((int)$project['entry']->id, $handle, ['customSvg' => null], $project['siteId']);

        self::assertSame($default, $result['configuration']['customSvg']);
        self::assertSame($default, TestProject::reload($project['entry'])->getFieldValue($handle)->customSvg);
    }

    public function testEditorWithoutSaveRightsIsDeniedAndNothingChanges(): void
    {
        $project = TestProject::create(
            [new LikesField(['name' => 'Likes', 'handle' => 'likes', 'allowEditorOverrides' => true])],
            ['likes' => ['headingText' => 'Original']],
        );
        $handle = $project['fields']['likes']->handle;
        Craft::$app->getUser()->setIdentity($this->editor($project, save: false));

        try {
            $this->tool()->update((int)$project['entry']->id, $handle, ['headingText' => 'Changed'], $project['siteId']);
            self::fail('A viewer without save rights must not change overrides.');
        } catch (ToolCallException $e) {
            self::assertStringContainsString('not editable', $e->getMessage());
        }
        self::assertSame('Original', TestProject::reload($project['entry'])->getFieldValue($handle)->headingText);
    }

    public function testAnonymousCallerIsDenied(): void
    {
        $project = TestProject::create([new FavoritesField(['name' => 'Favorites', 'handle' => 'favorites', 'allowEditorOverrides' => true])]);
        $this->expectException(ToolCallException::class);
        $this->tool()->update((int)$project['entry']->id, $project['fields']['favorites']->handle, ['enabled' => false], $project['siteId']);
    }

    public function testInvalidOverrideIsRejectedWithoutSaving(): void
    {
        $project = TestProject::create([new RatingField(['name' => 'Rating', 'handle' => 'rating', 'scale' => 5, 'allowEditorOverrides' => true])]);
        $handle = $project['fields']['rating']->handle;
        Craft::$app->getUser()->setIdentity($this->editor($project, save: true));

        try {
            $this->tool()->update((int)$project['entry']->id, $handle, ['scale' => 1000], $project['siteId']);
            self::fail('Scale above maxScale must be rejected.');
        } catch (ToolCallException) {
        }
        self::assertSame(5, TestProject::reload($project['entry'])->getFieldValue($handle)->scale);
    }

    public function testNativeFieldToolPersistsAndValidatesEngagementSettings(): void
    {
        $project = TestProject::create([new LikesField(['name' => 'Likes', 'handle' => 'likes'])]);
        $field = $project['fields']['likes'];
        $native = new NativeFields(Craft::$app->getFields(), new SensitiveValues(Craft::$app->getSecurity()));

        $settings = ['allowGuestInteractions' => true, 'icon' => 'emoji', 'likeEmojiIcon' => '🎉', 'allowEditorOverrides' => true];
        $native->update($this->context($settings), id: (int)$field->id, settings: $settings);
        Craft::$app->getFields()->refreshFields();
        $saved = Craft::$app->getFields()->getFieldById((int)$field->id);
        self::assertTrue($saved->allowGuestInteractions);
        self::assertSame('emoji', $saved->icon);
        self::assertSame('🎉', $saved->likeEmojiIcon);
        self::assertTrue($saved->allowEditorOverrides);

        try {
            $native->update($this->context(['icon' => 'bogus']), id: (int)$field->id, settings: ['icon' => 'bogus']);
            self::fail('The CP icon validator must reject unknown icons.');
        } catch (ToolCallException) {
        }
        Craft::$app->getFields()->refreshFields();
        self::assertSame('emoji', Craft::$app->getFields()->getFieldById((int)$field->id)->icon);
    }

    private function tool(): Overrides
    {
        return new Overrides(new McpActor(), Craft::$container->get(ElementAdapterRegistry::class));
    }

    private function context(array $settings): RequestContext
    {
        return new RequestContext($this->createMock(SessionInterface::class), new CallToolRequest('fields_update', ['settings' => $settings]));
    }

    private function admin(): User
    {
        $user = $this->user();
        $user->admin = true;
        self::assertTrue(Craft::$app->getElements()->saveElement($user, false));
        return $user;
    }

    private function editor(array $project, bool $save): User
    {
        $user = $this->user();
        $uid = $project['entry']->getSection()->uid;
        $permissions = ['accessCp', "viewEntries:$uid", "viewPeerEntries:$uid"];
        if ($save) {
            array_push($permissions, "saveEntries:$uid", "savePeerEntries:$uid");
        }
        self::assertTrue(Craft::$app->getUserPermissions()->saveUserPermissions((int)$user->id, $permissions));
        return User::find()->id($user->id)->status(null)->one();
    }

    private function user(): User
    {
        $suffix = strtolower(StringHelper::randomString(8));
        $user = new User(['username' => "mcp$suffix", 'email' => "mcp$suffix@example.test", 'active' => true]);
        self::assertTrue(Craft::$app->getElements()->saveElement($user, false));
        return $user;
    }
}
