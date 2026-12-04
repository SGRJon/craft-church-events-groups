<?php

namespace upskillpros\churchsync\models;

use craft\base\Model;

/**
 * Plugin settings.
 *
 * There are no Planning Center credentials here on purpose. Planning Center's
 * developer terms forbid a product sold to many churches from asking for
 * their Personal Access Tokens, so the site connects through OAuth instead
 * (Utilities → Church Events & Groups Sync → Connect Planning Center), and
 * the resulting keys live encrypted in the plugin's own table. Plugin
 * settings land in project config, which is committed to git, so keys must
 * never be stored here.
 */
class Settings extends Model
{
    /**
     * Serve the bundled fictional church data instead of calling Planning
     * Center. Lets a buyer (or an agency building a site before the church
     * hands over a token) see the whole plugin working with no account.
     */
    public bool $useSampleData = false;

    /**
     * How far ahead to sync events. Weekly services have dates generated far
     * into the future, and nobody wants three years of Sundays as entries.
     */
    public int $eventDaysAhead = 180;

    /**
     * The site's own layout template for the bundled pages to extend, e.g.
     * "_layout". It must define a "content" block. Blank uses the plugin's
     * own minimal layout, which is fine for trying things out but won't carry
     * the church's header and footer.
     */
    public string $layoutTemplate = '';

    /**
     * URL paths for the listing pages. Blank turns that page off, for sites
     * that build their own listing from the bundled components instead.
     * An existing entry at the same URI always wins over these routes.
     */
    public string $eventsPath = 'events';
    public string $groupsPath = 'groups';

    /*
     * The three below are for development and testing only. They aren't shown
     * in the control panel; override them in config/church-events-groups.php.
     */

    /** The sign-in relay, as the admin's browser reaches it. */
    public string $connectUrl = 'https://connect.upskillpros.com';

    /**
     * The sign-in relay as this server reaches it, if different. Only needed
     * when Craft runs in Docker and the relay runs on the host machine.
     */
    public string $connectServerUrl = '';

    /** Planning Center's API. Pointed at a fake in local end-to-end tests. */
    public string $apiBaseUrl = 'https://api.planningcenteronline.com';

    public function getConnectServerUrl(): string
    {
        return rtrim($this->connectServerUrl ?: $this->connectUrl, '/');
    }

    public function attributeLabels(): array
    {
        return [
            'useSampleData' => 'Use sample data',
            'eventDaysAhead' => 'Days ahead',
            'layoutTemplate' => 'Layout template',
            'eventsPath' => 'Events page path',
            'groupsPath' => 'Groups page path',
        ];
    }

    protected function defineRules(): array
    {
        return [
            [['useSampleData'], 'boolean'],
            [['eventDaysAhead'], 'integer', 'min' => 7, 'max' => 730],
            [['layoutTemplate', 'eventsPath', 'groupsPath'], 'trim'],
            [['eventsPath', 'groupsPath'], 'filter', 'filter' => fn($v) => trim((string)$v, '/')],
            [['eventsPath', 'groupsPath'], 'match', 'pattern' => '#^[a-z0-9\-_/]*$#',
                'message' => '{attribute} can only use lowercase letters, numbers, dashes and slashes.'],
            [['layoutTemplate'], 'validateLayout'],
            [['connectUrl', 'connectServerUrl', 'apiBaseUrl'], 'trim'],
            [['connectUrl', 'apiBaseUrl'], 'url'],
            [['connectServerUrl'], 'url', 'skipOnEmpty' => true],        ];
    }

    public function validateLayout(string $attribute): void
    {
        $template = $this->$attribute;
        if ($template !== '' && !\Craft::$app->getView()->doesTemplateExist($template, \craft\web\View::TEMPLATE_MODE_SITE)) {
            $this->addError($attribute, "There's no template called \"{$template}\" in your templates folder. Check the spelling, or leave this blank.");
        }
    }
}
