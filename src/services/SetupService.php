<?php

namespace upskillpros\churchsync\services;

use Craft;
use craft\base\FieldInterface;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fieldlayoutelements\Tip;
use craft\fields\Date;
use craft\fields\Lightswitch;
use craft\fields\Number;
use craft\fields\PlainText;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use RuntimeException;
use yii\base\Component;

/**
 * Creates the Events and Groups sections, their entry types and fields.
 *
 * Runs only when someone asks (the utility button or the setup command), never
 * on install: quietly adding sections to a live church site would surprise
 * whoever manages it, and the changes land in project config, which they need
 * to commit and deploy like any other schema change.
 *
 * Safe to run again. Anything that already exists with the expected handle is
 * reused, so a second run only fills in what's missing.
 *
 * URLs: each section gets {path}/{slug} URLs rendered by the bundled
 * templates. An existing section that has no URLs (from an earlier version
 * of this plugin) is given them; one that already has URLs is left exactly
 * as the church configured it.
 */
class SetupService extends Component
{
    public const EVENTS_SECTION = 'pcoEvents';
    public const GROUPS_SECTION = 'pcoGroups';
    public const EVENT_TYPE = 'pcoEvent';
    public const GROUP_TYPE = 'pcoGroup';

    private const SYNCED_NOTE = 'Synced from Planning Center.';

    /**
     * Field handle => [class, name, settings]. All prefixed "pco" so they
     * can't collide with a church's own fields named "location" or "summary".
     * URLs and emails are plain text, not Link/Email fields: the values come
     * from Planning Center, are already checked by the client, and a stricter
     * field would make an entire sync fail over one odd value.
     */
    private const FIELDS = [
        'pcoStartDate' => [Date::class, 'Starts', ['showDate' => true, 'showTime' => true]],
        'pcoEndDate' => [Date::class, 'Ends', ['showDate' => true, 'showTime' => true]],
        'pcoAllDay' => [Lightswitch::class, 'All day', []],
        'pcoFeatured' => [Lightswitch::class, 'Featured', []],
        'pcoLocation' => [PlainText::class, 'Location', []],
        'pcoSummary' => [PlainText::class, 'Summary', ['multiline' => true, 'initialRows' => 2]],
        'pcoDescription' => [PlainText::class, 'Description (HTML)', ['multiline' => true, 'initialRows' => 6, 'code' => true]],
        'pcoRecurrence' => [PlainText::class, 'Repeats', []],
        'pcoImageUrl' => [PlainText::class, 'Image URL', []],
        'pcoChurchCenterUrl' => [PlainText::class, 'Church Center URL', []],
        'pcoRegistrationUrl' => [PlainText::class, 'Registration URL', []],
        'pcoSchedule' => [PlainText::class, 'Meeting schedule', []],
        'pcoGroupType' => [PlainText::class, 'Group type', []],
        'pcoContactEmail' => [PlainText::class, 'Contact email', []],
        'pcoIsOnline' => [Lightswitch::class, 'Meets online', []],
        'pcoOnlineUrl' => [PlainText::class, 'Online meeting URL', []],
        'pcoMemberCount' => [Number::class, 'Members', ['decimals' => 0, 'min' => 0]],
    ];

    private const EVENT_FIELDS = [
        'pcoStartDate', 'pcoEndDate', 'pcoAllDay', 'pcoLocation', 'pcoSummary', 'pcoDescription',
        'pcoImageUrl', 'pcoChurchCenterUrl', 'pcoRegistrationUrl', 'pcoFeatured', 'pcoRecurrence',
    ];

    private const GROUP_FIELDS = [
        'pcoGroupType', 'pcoSchedule', 'pcoDescription', 'pcoImageUrl', 'pcoContactEmail',
        'pcoIsOnline', 'pcoOnlineUrl', 'pcoChurchCenterUrl', 'pcoMemberCount',
    ];

    public function isSetUp(): bool
    {
        $entries = Craft::$app->getEntries();
        return $entries->getSectionByHandle(self::EVENTS_SECTION) !== null
            && $entries->getSectionByHandle(self::GROUPS_SECTION) !== null;
    }

    /**
     * @return string[] Human-readable list of what was created or reused.
     * @throws RuntimeException with a message for the admin when it can't proceed.
     */
    public function run(): array
    {
        if (!Craft::$app->getConfig()->getGeneral()->allowAdminChanges) {
            throw new RuntimeException("This environment doesn't allow schema changes. Run setup on your local or development site, then deploy the project config changes.");
        }

        $log = [];
        $fields = [];
        foreach (self::FIELDS as $handle => [$class, $name, $settings]) {
            $fields[$handle] = $this->ensureField($handle, $class, $name, $settings, $log);
        }

        $eventType = $this->ensureEntryType(self::EVENT_TYPE, 'Planning Center Event', 'calendar', array_map(fn($h) => $fields[$h], self::EVENT_FIELDS), $log);
        $groupType = $this->ensureEntryType(self::GROUP_TYPE, 'Planning Center Group', 'users', array_map(fn($h) => $fields[$h], self::GROUP_FIELDS), $log);

        $settings = \upskillpros\churchsync\Plugin::getInstance()->getSettings();
        $this->ensureSection(self::EVENTS_SECTION, 'Events', $eventType, ($settings->eventsPath ?: 'events') . '/{slug}', 'church-events-groups/event', $log);
        $this->ensureSection(self::GROUPS_SECTION, 'Groups', $groupType, ($settings->groupsPath ?: 'groups') . '/{slug}', 'church-events-groups/group', $log);

        return $log;
    }

    private function ensureField(string $handle, string $class, string $name, array $settings, array &$log): FieldInterface
    {
        $fieldsService = Craft::$app->getFields();
        $existing = $fieldsService->getFieldByHandle($handle);

        if ($existing !== null) {
            if (!$existing instanceof $class) {
                throw new RuntimeException(sprintf(
                    'A field with the handle "%s" already exists but is a %s field. Rename that field, then run setup again.',
                    $handle,
                    $existing::displayName(),
                ));
            }
            $log[] = "Field {$name} ({$handle}): already exists, reused.";
            return $existing;
        }

        /** @var FieldInterface $field */
        $field = $fieldsService->createField(array_merge([
            'type' => $class,
            'name' => $name,
            'handle' => $handle,
            'instructions' => self::SYNCED_NOTE,
            'searchable' => in_array($handle, ['pcoLocation', 'pcoSummary', 'pcoDescription', 'pcoSchedule', 'pcoGroupType'], true),
        ], $settings));

        if (!$fieldsService->saveField($field)) {
            throw new RuntimeException("Couldn't create the {$name} field: " . implode(' ', $field->getFirstErrors()));
        }

        $log[] = "Field {$name} ({$handle}): created.";
        return $field;
    }

    /** @param FieldInterface[] $fields */
    private function ensureEntryType(string $handle, string $name, string $icon, array $fields, array &$log): EntryType
    {
        $entries = Craft::$app->getEntries();
        $existing = $entries->getEntryTypeByHandle($handle);
        if ($existing !== null) {
            $log[] = "Entry type {$name}: already exists, reused.";
            return $existing;
        }

        $entryType = new EntryType([
            'name' => $name,
            'handle' => $handle,
            'icon' => $icon,
            'description' => 'Created by Church Events & Groups Sync. Entries are kept up to date automatically.',
        ]);

        $layout = new FieldLayout(['type' => Entry::class]);
        $elements = [
            new Tip([
                'style' => Tip::STYLE_WARNING,
                'tip' => 'This entry is kept in sync with Planning Center. Make changes in Planning Center. Edits made here are replaced at the next sync. You can still disable this entry to hide it from the site, and the sync will leave it disabled.',
            ]),
            new EntryTitleField(),
        ];
        foreach ($fields as $field) {
            $elements[] = new CustomField($field);
        }
        $layout->setTabs([
            new FieldLayoutTab([
                'name' => 'Planning Center',
                'layout' => $layout,
                'elements' => $elements,
            ]),
        ]);
        $entryType->setFieldLayout($layout);

        if (!$entries->saveEntryType($entryType)) {
            throw new RuntimeException("Couldn't create the {$name} entry type: " . implode(' ', $entryType->getFirstErrors()));
        }

        $log[] = "Entry type {$name}: created.";
        return $entryType;
    }

    private function ensureSection(string $handle, string $name, EntryType $entryType, string $uriFormat, string $template, array &$log): void
    {
        $entries = Craft::$app->getEntries();
        $existing = $entries->getSectionByHandle($handle);
        if ($existing !== null) {
            $this->ensureUrls($existing, $uriFormat, $template, $log);
            return;
        }

        $siteSettings = [];
        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $siteSettings[$site->id] = new Section_SiteSettings([
                'siteId' => $site->id,
                'enabledByDefault' => true,
                'hasUrls' => true,
                'uriFormat' => $uriFormat,
                'template' => $template,
            ]);
        }

        $section = new Section([
            'name' => $name,
            'handle' => $handle,
            'type' => Section::TYPE_CHANNEL,
            // Keep revisions small: every sync that changes an entry would
            // otherwise add one, forever.
            'enableVersioning' => false,
        ]);
        $section->setEntryTypes([$entryType]);
        $section->setSiteSettings($siteSettings);

        if (!$entries->saveSection($section)) {
            throw new RuntimeException("Couldn't create the {$name} section: " . implode(' ', $section->getFirstErrors()));
        }

        $log[] = "Section {$name} ({$handle}): created.";
    }

    private function ensureUrls(Section $section, string $uriFormat, string $template, array &$log): void
    {
        $siteSettings = $section->getSiteSettings();
        $hasAnyUrls = (bool)array_filter($siteSettings, fn(Section_SiteSettings $s) => $s->hasUrls);
        if ($hasAnyUrls) {
            $log[] = "Section {$section->name} ({$section->handle}): already exists, reused.";
            return;
        }

        foreach ($siteSettings as $s) {
            $s->hasUrls = true;
            $s->uriFormat = $uriFormat;
            $s->template = $template;
        }
        $section->setSiteSettings($siteSettings);

        if (!Craft::$app->getEntries()->saveSection($section)) {
            throw new RuntimeException("Couldn't turn on URLs for the {$section->name} section: " . implode(' ', $section->getFirstErrors()));
        }
        $log[] = "Section {$section->name} ({$section->handle}): URLs turned on.";
    }
}
