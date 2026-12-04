<?php

namespace upskillpros\churchsync\services;

use Craft;
use craft\elements\Entry;
use craft\helpers\Db;
use craft\helpers\ElementHelper;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\models\EventOccurrence;
use upskillpros\churchsync\models\PcoGroup;
use upskillpros\churchsync\models\SyncResult;
use upskillpros\churchsync\Plugin;
use upskillpros\churchsync\records\LinkRecord;
use upskillpros\churchsync\records\RunRecord;
use yii\base\Component;

/**
 * Writes Planning Center data into Craft entries.
 *
 * The rules, in one place:
 * - Planning Center is the source of truth. Synced fields are overwritten.
 * - An entry is only rewritten when Planning Center's updated_at moved (or
 *   with $force), so an hourly sync of an unchanged calendar writes nothing.
 * - Something that stops being public in Planning Center is DISABLED, never
 *   deleted. Disabling is reversible; a deleted entry loses its id and any
 *   links pointing at it.
 * - If it comes back, the sync re-enables it, but only if the sync was the
 *   one that disabled it. An entry a person disabled stays disabled.
 * - Past events are left alone, as a record. Events beyond the days-ahead
 *   window are left alone too: not seeing them isn't evidence they're gone.
 * - A trashed entry stays trashed. A person removed it on purpose.
 */
class SyncService extends Component
{
    public const TYPE_EVENT = 'event';
    public const TYPE_GROUP = 'group';

    private const MUTEX = 'church-events-groups';

    /**
     * @param string $scope "all", "events" or "groups"
     * @param string $source "cp", "console" or "queue", for the run history
     * @param callable(float, string): void|null $progress
     * @return SyncResult[]
     * @throws PlanningCenterException
     */
    public function run(string $scope = 'all', bool $force = false, string $source = 'console', ?callable $progress = null): array
    {
        if (!Plugin::getInstance()->getSetup()->isSetUp()) {
            throw new PlanningCenterException('The Events and Groups sections don’t exist yet. Run setup first, from Utilities → Church Events & Groups Sync.');
        }

        if (!Plugin::getInstance()->getSettings()->useSampleData && !Plugin::getInstance()->getConnection()->isConnected()) {
            throw new PlanningCenterException('This site isn’t connected to Planning Center yet. Go to Utilities → Church Events & Groups Sync and press Connect Planning Center.');
        }

        $mutex = Craft::$app->getMutex();
        if (!$mutex->acquire(self::MUTEX)) {
            throw new PlanningCenterException('A sync is already running. Wait for it to finish, then try again.');
        }

        $run = new RunRecord([
            'scope' => $scope,
            'source' => $source,
            'startedAt' => Db::prepareDateForDb(new DateTimeImmutable()),
        ]);
        $run->save(false);

        $results = [];
        try {
            if ($scope === 'all' || $scope === 'events') {
                $progress && $progress(0.0, 'Syncing events');
                $results[] = $this->syncEvents($force);
            }
            if ($scope === 'all' || $scope === 'groups') {
                $progress && $progress(0.5, 'Syncing groups');
                $results[] = $this->syncGroups($force);
            }
            $run->success = !array_filter($results, fn(SyncResult $r) => $r->errors);
            $run->message = implode(' ', array_map(fn(SyncResult $r) => $r->summary(), $results));
        } catch (Throwable $e) {
            $run->success = false;
            $run->message = $e instanceof PlanningCenterException ? $e->getMessage() : 'The sync stopped with an unexpected error. Details are in the Craft logs.';
            Craft::error('Planning Center sync failed: ' . $e->getMessage() . "\n" . $e->getTraceAsString(), 'church-events-groups');
            throw $e;
        } finally {
            foreach ($results as $r) {
                $run->created += $r->created;
                $run->updated += $r->updated;
                $run->unchanged += $r->unchanged;
                $run->disabled += $r->disabled;
            }
            $run->finishedAt = Db::prepareDateForDb(new DateTimeImmutable());
            $run->save(false);
            $this->pruneRuns();
            $mutex->release(self::MUTEX);
        }

        return $results;
    }

    public function syncEvents(bool $force = false): SyncResult
    {
        $plugin = Plugin::getInstance();
        $days = $plugin->getSettings()->eventDaysAhead;
        $occurrences = $plugin->getClient()->getUpcomingEvents($days);
        $result = new SyncResult('events');
        $seen = [];

        foreach ($occurrences as $occurrence) {
            $key = $this->key($occurrence->instanceId);
            $seen[$key] = true;
            $this->upsert(self::TYPE_EVENT, $key, $occurrence->updatedAt, $occurrence->startsAt, $force, $result,
                fn(Entry $entry, bool $isNew) => $this->applyEvent($entry, $occurrence, $isNew),
                $occurrence->name);
        }

        // Only links for events that should have been in this fetch: starting
        // from now up to the window's end. Past events and events further out
        // are deliberately outside this check.
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $horizon = $now->add(new DateInterval("P{$days}D"));
        $candidates = LinkRecord::find()
            ->where(['pcoType' => self::TYPE_EVENT])
            ->andWhere(['>=', 'startsAt', Db::prepareDateForDb($now)])
            ->andWhere(['<=', 'startsAt', Db::prepareDateForDb($horizon)])
            ->all();
        $this->disableMissing($candidates, $seen, $result);

        return $result;
    }

    public function syncGroups(bool $force = false): SyncResult
    {
        $groups = Plugin::getInstance()->getClient()->getPublicGroups();
        $result = new SyncResult('groups');
        $seen = [];

        foreach ($groups as $group) {
            $key = $this->key($group->id);
            $seen[$key] = true;
            // The Group resource has no updated_at, so every sync compares
            // the synced values field by field instead (see setValues()).
            $this->upsert(self::TYPE_GROUP, $key, null, null, $force, $result,
                fn(Entry $entry, bool $isNew) => $this->applyGroup($entry, $group),
                $group->name);
        }

        $this->disableMissing(LinkRecord::find()->where(['pcoType' => self::TYPE_GROUP])->all(), $seen, $result);

        return $result;
    }

    /**
     * Create or update one entry and its link row.
     *
     * @param callable(Entry, bool): bool $apply Sets field values; returns true if anything changed.
     */
    private function upsert(
        string $type,
        string $key,
        ?DateTimeImmutable $pcoUpdatedAt,
        ?DateTimeImmutable $startsAt,
        bool $force,
        SyncResult $result,
        callable $apply,
        string $label,
    ): void {
        $link = LinkRecord::findOne(['pcoType' => $type, 'pcoKey' => $key]);
        $entry = $link ? $this->findEntry($link->entryId) : null;

        if ($link && $entry === null) {
            // Link exists but the entry is in the trash. Respect that.
            if (Entry::find()->id($link->entryId)->status(null)->trashed()->exists()) {
                $result->unchanged++;
                return;
            }
            // Entry vanished some other way; start fresh.
            $link->delete();
            $link = null;
        }

        $isNew = $entry === null;
        if ($isNew) {
            $section = Craft::$app->getEntries()->getSectionByHandle(
                $type === self::TYPE_EVENT ? SetupService::EVENTS_SECTION : SetupService::GROUPS_SECTION
            );
            $entry = new Entry([
                'sectionId' => $section->id,
                'typeId' => $section->getEntryTypes()[0]->id,
                'enabled' => true,
            ]);
        }

        $reEnable = !$isNew && $link->disabledBySync && !$entry->enabled;
        $stampChanged = $pcoUpdatedAt === null
            || $link?->pcoUpdatedAt === null
            || new DateTimeImmutable($link->pcoUpdatedAt, new DateTimeZone('UTC')) != $pcoUpdatedAt;

        if (!$isNew && !$force && !$reEnable && !$stampChanged) {
            $result->unchanged++;
            return;
        }

        $changed = $apply($entry, $isNew);

        if ($reEnable) {
            $entry->enabled = true;
            $changed = true;
        }

        // $force re-saves even when every value matches: that's what the
        // "Rewrite every entry" checkbox promises, and it's how a church
        // regenerates entry URLs after changing the events or groups path.
        if (!$isNew && !$changed && !$force) {
            $result->unchanged++;
        } else {
            if (!Craft::$app->getElements()->saveElement($entry)) {
                $result->errors[] = sprintf('Couldn’t save "%s": %s', $label, implode(' ', $entry->getFirstErrors()));
                return;
            }
            $isNew ? $result->created++ : $result->updated++;
        }

        $link ??= new LinkRecord(['pcoType' => $type, 'pcoKey' => $key]);
        $link->entryId = $entry->id;
        $link->pcoUpdatedAt = $pcoUpdatedAt ? Db::prepareDateForDb($pcoUpdatedAt) : null;
        $link->startsAt = $startsAt ? Db::prepareDateForDb($startsAt) : null;
        if ($reEnable) {
            $link->disabledBySync = false;
        }
        $link->save(false);
    }

    /** @param LinkRecord[] $links */
    private function disableMissing(array $links, array $seen, SyncResult $result): void
    {
        foreach ($links as $link) {
            // Sample-mode links only count against sample-mode fetches, and
            // live links against live ones. Flipping the sample switch must
            // not disable a church's real entries (or the other way round).
            if ($this->isSampleKey($link->pcoKey) !== $this->sampleMode()) {
                continue;
            }
            if (isset($seen[$link->pcoKey])) {
                continue;
            }

            $entry = $this->findEntry($link->entryId);
            if ($entry === null || !$entry->enabled) {
                continue;
            }

            $entry->enabled = false;
            if (!Craft::$app->getElements()->saveElement($entry)) {
                $result->errors[] = sprintf('Couldn’t disable "%s": %s', $entry->title, implode(' ', $entry->getFirstErrors()));
                continue;
            }
            $link->disabledBySync = true;
            $link->save(false);
            $result->disabled++;
        }
    }

    private function applyEvent(Entry $entry, EventOccurrence $o, bool $isNew): bool
    {
        if ($isNew) {
            // Date in the slug: a weekly service is one name with many dates,
            // and each needs a distinct, stable URL. Set once, so later
            // renames in Planning Center don't break links people shared.
            $tz = new DateTimeZone(Craft::$app->getTimeZone());
            $entry->slug = ElementHelper::normalizeSlug($o->name . ' ' . $o->startsAt->setTimezone($tz)->format('Y-m-d'));
        }

        return $this->setValues($entry, $o->name, [
            'pcoStartDate' => $o->startsAt,
            'pcoEndDate' => $o->endsAt,
            'pcoAllDay' => $o->allDay,
            'pcoLocation' => $o->location,
            'pcoSummary' => $o->summary,
            'pcoDescription' => $o->descriptionHtml,
            'pcoImageUrl' => $o->imageUrl,
            'pcoChurchCenterUrl' => $o->churchCenterUrl,
            'pcoRegistrationUrl' => $o->registrationUrl,
            'pcoFeatured' => $o->featured,
            'pcoRecurrence' => $o->recurrenceDescription,
        ]);
    }

    private function applyGroup(Entry $entry, PcoGroup $g): bool
    {
        return $this->setValues($entry, $g->name, [
            'pcoGroupType' => $g->groupTypeName,
            'pcoSchedule' => $g->schedule,
            'pcoDescription' => $g->descriptionHtml,
            'pcoImageUrl' => $g->imageUrl,
            'pcoContactEmail' => $g->contactEmail,
            'pcoIsOnline' => $g->isVirtual,
            'pcoOnlineUrl' => $g->virtualLocationUrl,
            'pcoChurchCenterUrl' => $g->churchCenterUrl,
            'pcoMemberCount' => $g->membershipsCount,
        ]);
    }

    /**
     * Sets title and fields, and reports whether anything actually differs,
     * so an unchanged record never creates a needless save.
     */
    private function setValues(Entry $entry, string $title, array $values): bool
    {
        $changed = $entry->title !== $title;
        $entry->title = $title;

        foreach ($values as $handle => $value) {
            if ($this->normalize($entry->getFieldValue($handle)) !== $this->normalize($value)) {
                $changed = true;
            }
            $entry->setFieldValue($handle, $value);
        }

        return $changed;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        if ($value === '' ) {
            return null;
        }
        if (is_numeric($value)) {
            return (float)$value;
        }
        return $value;
    }

    private function findEntry(int $id): ?Entry
    {
        return Entry::find()->id($id)->status(null)->one();
    }

    private function key(string $id): string
    {
        return ($this->sampleMode() ? 'sample:' : '') . $id;
    }

    private function isSampleKey(string $key): bool
    {
        return str_starts_with($key, 'sample:');
    }

    private function sampleMode(): bool
    {
        return Plugin::getInstance()->getSettings()->useSampleData;
    }

    /** Keep the last 50 runs. Older history has no use and grows forever under an hourly cron. */
    private function pruneRuns(): void
    {
        $keep = RunRecord::find()->select('id')->orderBy(['id' => SORT_DESC])->limit(50)->column();
        if ($keep) {
            RunRecord::deleteAll(['not in', 'id', $keep]);
        }
    }
}
