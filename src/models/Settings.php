<?php

namespace upskillpros\pcosync\models;

use craft\base\Model;
use craft\helpers\App;

/**
 * Plugin settings.
 *
 * Why env vars: Craft writes plugin settings into project config
 * (config/project/*.yaml), and most sites commit that folder to git. A token
 * pasted straight into this screen would end up in the church's repository and
 * in every deploy log that prints it. So the raw properties hold a reference
 * like "$PCO_APP_ID", and code that talks to Planning Center must read the
 * parsed value through the getters below, never the raw properties.
 *
 * A literal value still works (some small sites have no .env workflow), but the
 * settings screen warns when it sees one.
 */
class Settings extends Model
{
    /** Planning Center Personal Access Token "Application ID", or an env var reference. */
    public string $appId = '';

    /** Planning Center Personal Access Token "Secret", or an env var reference. */
    public string $secret = '';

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

    public function getParsedAppId(): string
    {
        return self::parse($this->appId);
    }

    public function getParsedSecret(): string
    {
        return self::parse($this->secret);
    }

    /** True when the raw value is an env var reference rather than a pasted secret. */
    public function usesEnvVar(string $attribute): bool
    {
        return str_starts_with((string)$this->$attribute, '$');
    }

    public function attributeLabels(): array
    {
        return [
            'appId' => 'Application ID',
            'secret' => 'Secret',
            'useSampleData' => 'Use sample data',
            'eventDaysAhead' => 'Days ahead',
        ];
    }

    protected function defineRules(): array
    {
        return [
            [['appId', 'secret'], 'trim'],
            [['useSampleData'], 'boolean'],
            [['eventDaysAhead'], 'integer', 'min' => 7, 'max' => 730],
            [['appId', 'secret'], 'validateCredential', 'skipOnEmpty' => false],
        ];
    }

    /**
     * Checks the value the API client will actually use, not the raw input.
     *
     * Craft's EnvAttributeParserBehavior was tried first and rejected: it
     * swaps the parsed value into the property mid-validation (null for an
     * unset variable, which crashed typed properties), and its error read
     * "Secret cannot be blank. ()" with no hint that the real problem was a
     * missing line in .env. This rule names the variable instead.
     */
    public function validateCredential(string $attribute): void
    {
        // Credentials aren't used in sample mode, so don't block saving on them.
        if ($this->useSampleData) {
            return;
        }

        $raw = trim((string)$this->$attribute);
        $label = $this->getAttributeLabel($attribute);

        if ($raw === '') {
            $this->addError($attribute, "{$label} is required.");
            return;
        }

        if ($this->usesEnvVar($attribute) && self::parse($raw) === '') {
            $this->addError(
                $attribute,
                "{$raw} isn't set on this server. Add it to your .env file, or check the spelling.",
            );
        }
    }

    private static function parse(string $value): string
    {
        $parsed = App::parseEnv($value);
        return is_string($parsed) ? $parsed : '';
    }
}
