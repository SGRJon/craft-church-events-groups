<?php

namespace upskillpros\churchsync;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use craft\services\Utilities;
use upskillpros\churchsync\api\PlanningCenterClient;
use upskillpros\churchsync\api\transports\HttpTransport;
use upskillpros\churchsync\api\transports\SampleTransport;
use upskillpros\churchsync\models\Settings;
use upskillpros\churchsync\services\ConnectionService;
use upskillpros\churchsync\services\SetupService;
use upskillpros\churchsync\services\SyncService;
use upskillpros\churchsync\utilities\SyncUtility;
use upskillpros\churchsync\variables\ChurchSyncVariable;
use yii\base\Event;

/**
 * Church Events & Groups Sync.
 *
 * Step 1 is deliberately thin: the plugin installs, exposes a settings screen
 * for the Planning Center credentials, and nothing else. Sync services, the
 * queue job and the console command arrive in step 2, so a broken sync can
 * never block someone from simply installing and configuring the plugin.
 *
 * Do not move or rename this class after the first Plugin Store release.
 * Craft records the class path at install time.
 *
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    /**
     * Bump this only when a release ships a migration. Craft compares it to the
     * installed value to decide whether migrations need to run.
     */
    public string $schemaVersion = '1.0.0';

    public bool $hasCpSettings = true;

    public static function config(): array
    {
        return [
            'components' => [
                'setup' => SetupService::class,
                'sync' => SyncService::class,
                'connection' => ConnectionService::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        // Console commands live under console/controllers, so they're
        // reachable as `php craft church-events-groups/<controller>/<action>`.
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'upskillpros\\churchsync\\console\\controllers';
        }

        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = SyncUtility::class;
        });

        // Front-end templates live under the "church-events-groups/" prefix.
        // Craft checks the site's own templates folder first, so a church
        // overrides any of them by copying the file, never by editing ours.
        Event::on(View::class, View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS, function(RegisterTemplateRootsEvent $event) {
            $event->roots['church-events-groups'] = __DIR__ . '/templates/site';
        });

        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function(\yii\base\Event $event) {
            /** @var CraftVariable $variable */
            $variable = $event->sender;
            $variable->set('churchSync', ChurchSyncVariable::class);
        });

        // Listing pages. Craft matches entry URIs before these rules, so a
        // church that already has its own page at /events keeps it.
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $settings = $this->getSettings();
            if ($settings->eventsPath !== '') {
                $event->rules[$settings->eventsPath] = ['template' => 'church-events-groups/events'];
            }
            if ($settings->groupsPath !== '') {
                $event->rules[$settings->groupsPath] = ['template' => 'church-events-groups/groups'];
            }
        });
    }

    public function getSetup(): SetupService
    {
        /** @var SetupService */
        return $this->get('setup');
    }

    public function getConnection(): ConnectionService
    {
        /** @var ConnectionService */
        return $this->get('connection');
    }

    public function getSync(): SyncService
    {
        /** @var SyncService */
        return $this->get('sync');
    }

    /**
     * Builds a client for the current settings. Not cached as a component, so
     * a settings change (or flipping sample mode) applies to the next call
     * without a request boundary.
     *
     * @param int|null $perPage Override page size. Only the preview command
     *   uses this, to exercise paging against the small sample data set.
     */
    public function getClient(?int $perPage = null): PlanningCenterClient
    {
        $settings = $this->getSettings();

        $transport = $settings->useSampleData
            ? new SampleTransport()
            : new HttpTransport($this->getConnection(), $settings->apiBaseUrl);

        return new PlanningCenterClient($transport, $perPage ?? PlanningCenterClient::MAX_PER_PAGE);
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('church-events-groups/settings', [
            'settings' => $this->getSettings(),
        ]);
    }
}
