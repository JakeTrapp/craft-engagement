<?php

namespace jtdev\craftengagement;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\elements\db\ElementQuery;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use jtdev\craftengagement\fields\FavoritesField;
use jtdev\craftengagement\fields\LikesField;
use jtdev\craftengagement\fields\RatingField;
use jtdev\craftengagement\helpers\EngagementQueryHelper;
use jtdev\craftengagement\models\Settings;
use jtdev\craftengagement\services\FavoritesAggregateService;
use jtdev\craftengagement\services\FavoritesEntryService;
use jtdev\craftengagement\services\LikesAggregateService;
use jtdev\craftengagement\services\LikesVoteService;
use jtdev\craftengagement\services\RatingAggregateService;
use jtdev\craftengagement\services\RatingVoteService;
use jtdev\craftengagement\services\TwigService;
use jtdev\craftengagement\variables\EngagementVariable;
use yii\base\Event;

/**
 * Engagement plugin
 *
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 * @property-read RatingAggregateService $ratingAggregates
 * @property-read RatingAggregateService $aggregates
 * @property-read TwigService $twig
 * @property-read RatingVoteService $ratingVotes
 * @property-read RatingVoteService $votes
 * @property-read LikesAggregateService $likesAggregates
 * @property-read LikesVoteService $likesVotes
 * @property-read LikesVoteService $likes
 * @property-read FavoritesAggregateService $favoritesAggregates
 * @property-read FavoritesEntryService $favoritesEntries
 * @property-read FavoritesEntryService $favorites
 * @author JTDev <jake.trapp02@gmail.com>
 * @copyright JTDev
 * @license https://craftcms.github.io/license/ Craft License
 */
class Plugin extends BasePlugin
{
    public const PERMISSION_DELETE_VOTES = 'engagement-deleteVotes';

    // Advance the database schema so Craft runs the guest-ID migration on upgrade.
    public string $schemaVersion = '1.0.2';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public static function config(): array
    {
        return [
            'components' => [
                'ratingAggregates' => RatingAggregateService::class,
                'aggregates' => RatingAggregateService::class,
                'twig' => TwigService::class,
                'ratingVotes' => RatingVoteService::class,
                'votes' => RatingVoteService::class,
                'likesAggregates' => LikesAggregateService::class,
                'likesVotes' => LikesVoteService::class,
                'likes' => LikesVoteService::class,
                'favoritesAggregates' => FavoritesAggregateService::class,
                'favoritesEntries' => FavoritesEntryService::class,
                'favorites' => FavoritesEntryService::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'jtdev\\craftengagement\\console\\controllers';
        }

        $this->attachEventHandlers();
        // Keep Craft 5.0–5.11 compatible: MCP classes are only available from 5.12.
        if (class_exists(\craft\mcp\serializers\ElementSerializer::class)) {
            \jtdev\craftengagement\mcp\Integration::register();
        }

        // Any code that creates an element query or loads Twig should be deferred until
        // after Craft is fully initialized, to avoid conflicts with other plugins/modules
        Craft::$app->onInit(function() {
            // ...
        });
    }

    protected function createSettingsModel(): ?Model
    {
        return Craft::createObject(Settings::class);
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->view->renderTemplate('engagement/_settings.twig', [
            'plugin' => $this,
            'settings' => $this->getSettings(),
        ]);
    }

    // public function getCpNavItem(): array
    // {
    //     $item = parent::getCpNavItem();
    //     $item['subnav'] = [
    //         'moderation' => ['label' => Craft::t('engagement', 'Moderation'), 'url' => 'engagement/moderation'],
    //     ];

    //     return $item;
    // }

    private function attachEventHandlers(): void
    {
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            static function(RegisterComponentTypesEvent $event): void {
                $event->types[] = RatingField::class;
                $event->types[] = LikesField::class;
                $event->types[] = FavoritesField::class;
            }
        );

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function(Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('engagement', EngagementVariable::class);
            }
        );

        Event::on(
            ElementQuery::class,
            ElementQuery::EVENT_BEFORE_PREPARE,
            static function(Event $event): void {
                /** @var ElementQuery $query */
                $query = $event->sender;
                EngagementQueryHelper::rewriteOrderBy($query);
            }
        );

        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function(RegisterUserPermissionsEvent $event): void {
                $event->permissions[] = [
                    'heading' => Craft::t('engagement', 'Engagement'),
                    'permissions' => [
                        self::PERMISSION_DELETE_VOTES => [
                            'label' => Craft::t('engagement', 'Delete ratings, likes and favorites from moderation'),
                        ],
                    ],
                ];
            }
        );

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function(RegisterUrlRulesEvent $event): void {
                $event->rules['engagement'] = 'engagement/moderation/index';
                $event->rules['engagement/moderation'] = 'engagement/moderation/index';
                $event->rules['engagement/moderation/<tab:(all|ratings|likes|favorites)>'] = 'engagement/moderation/index';
                $event->rules['engagement/moderation/<type:(ratings|likes|favorites)>/<id:\\d+>'] = 'engagement/moderation/detail';
                $event->rules['engagement/moderation/<type:(ratings|likes|favorites)>/<id:\\d+>/delete'] = 'engagement/moderation/delete-rows';
            }
        );
    }
}
