<?php

namespace upskillpros\pcosync;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use upskillpros\pcosync\models\Settings;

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

    public function init(): void
    {
        parent::init();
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
