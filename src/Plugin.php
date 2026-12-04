<?php

namespace upskillpros\pcosync;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\services\Utilities;
use upskillpros\pcosync\api\PlanningCenterClient;
use upskillpros\pcosync\api\transports\HttpTransport;
use upskillpros\pcosync\api\transports\SampleTransport;
use upskillpros\pcosync\models\Settings;
use upskillpros\pcosync\services\SetupService;
use upskillpros\pcosync\services\SyncService;
use upskillpros\pcosync\utilities\SyncUtility;
use yii\base\Event;

/**
 * Planning Center Sync.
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
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        // Console commands live under console/controllers, so they're
        // reachable as `php craft planning-center-sync/<controller>/<action>`.
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'upskillpros\\pcosync\\console\\controllers';
        }

        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = SyncUtility::class;
        });
    }

    public function getSetup(): SetupService
    {
        /** @var SetupService */
        return $this->get('setup');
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
            : new HttpTransport($settings->getParsedAppId(), $settings->getParsedSecret());

        return new PlanningCenterClient($transport, $perPage ?? PlanningCenterClient::MAX_PER_PAGE);
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('planning-center-sync/settings', [
            'settings' => $this->getSettings(),
        ]);
    }
}
