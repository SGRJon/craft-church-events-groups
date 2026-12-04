<?php

namespace upskillpros\churchsync\variables;

use Craft;
use craft\elements\db\EntryQuery;
use craft\elements\Entry;
use craft\helpers\Db;
use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use upskillpros\churchsync\Plugin;
use upskillpros\churchsync\services\SetupService;

/**
 * craft.churchSync in templates.
 *
 * Date logic lives here, not in Twig, because it's the part that's easy to
 * get wrong: all-day end times are exclusive, multi-day events cross month
 * boundaries, and everything must be shown in the site's time zone.
 */
class ChurchSyncVariable
{
    /** The layout the bundled pages extend. */
    public function layout(): string
    {
        return Plugin::getInstance()->getSettings()->layoutTemplate ?: 'church-events-groups/_layout';
    }

    public function eventsUrl(): ?string
    {
        $path = Plugin::getInstance()->getSettings()->eventsPath;
        return $path !== '' ? \craft\helpers\UrlHelper::siteUrl($path) : null;
    }

    public function groupsUrl(): ?string
    {
        $path = Plugin::getInstance()->getSettings()->groupsPath;
        return $path !== '' ? \craft\helpers\UrlHelper::siteUrl($path) : null;
    }

    /**
     * Upcoming (or in-progress) live events, soonest first.
     *
     * Options: limit (int), featured (bool), days (int, only events starting
     * within this many days).
     */
    public function upcomingEvents(array $options = []): EntryQuery
    {
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $query = Entry::find()
            ->section(SetupService::EVENTS_SECTION)
            // Ends in the future, so a weekend retreat stays listed on Saturday.
            ->pcoEndDate('>= ' . $now->format(DateTimeInterface::ATOM))
            ->orderBy(['pcoStartDate' => SORT_ASC]);

        if (!empty($options['featured'])) {
            $query->pcoFeatured(true);
        }
        if (!empty($options['days'])) {
            $until = (clone $now)->add(new DateInterval('P' . (int)$options['days'] . 'D'));
            $query->pcoStartDate('<= ' . $until->format(DateTimeInterface::ATOM));
        }
        if (!empty($options['limit'])) {
            $query->limit((int)$options['limit']);
        }

        return $query;
    }

    /**
     * Live groups. Options: type (group type name), online (bool).
     */
    public function groups(array $options = []): EntryQuery
    {
        $query = Entry::find()->section(SetupService::GROUPS_SECTION)->orderBy(['title' => SORT_ASC]);

        if (!empty($options['type'])) {
            $query->pcoGroupType(Db::escapeParam((string)$options['type']));
        }
        if (isset($options['online']) && $options['online'] !== '' && $options['online'] !== null) {
            $query->pcoIsOnline((bool)$options['online']);
        }

        return $query;
    }

    /** @return string[] Distinct group type names, for a filter menu. */
    public function groupTypes(): array
    {
        $types = array_filter(array_map(
            fn(Entry $e) => $e->pcoGroupType,
            Entry::find()->section(SetupService::GROUPS_SECTION)->all(),
        ));
        $types = array_values(array_unique($types));
        sort($types, SORT_NATURAL | SORT_FLAG_CASE);
        return $types;
    }

    /**
     * A month grid for a calendar view.
     *
     * @param string|null $ym "YYYY-MM". Anything else (including a hand-edited
     *   URL) falls back to the current month rather than erroring.
     * @return array{label: string, ym: string, prev: string, next: string, weeks: array, weekdays: string[]}
     */
    public function month(?string $ym = null): array
    {
        $tz = new DateTimeZone(Craft::$app->getTimeZone());
        $today = new DateTimeImmutable('today', $tz);

        $first = ($ym && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $ym))
            ? new DateTimeImmutable($ym . '-01', $tz)
            : $today->modify('first day of this month');

        // Weeks start on Sunday, the norm for church calendars.
        $gridStart = $first->modify('-' . (int)$first->format('w') . ' days');
        $last = $first->modify('last day of this month');
        $gridEnd = $last->modify('+' . (6 - (int)$last->format('w')) . ' days');

        // One query for the whole visible grid, then bucket by local date.
        $events = Entry::find()
            ->section(SetupService::EVENTS_SECTION)
            ->pcoStartDate('< ' . $gridEnd->modify('+1 day')->format(DateTimeInterface::ATOM))
            ->pcoEndDate('> ' . $gridStart->format(DateTimeInterface::ATOM))
            ->orderBy(['pcoStartDate' => SORT_ASC])
            ->all();

        $byDay = [];
        foreach ($events as $event) {
            [$start, $end] = $this->localSpan($event, $tz);
            for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
                $byDay[$d->format('Y-m-d')][] = $event;
            }
        }

        $days = [];
        for ($d = $gridStart; $d <= $gridEnd; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $days[] = [
                'date' => $d,
                'inMonth' => $d->format('m') === $first->format('m'),
                'isToday' => $key === $today->format('Y-m-d'),
                'events' => $byDay[$key] ?? [],
            ];
        }

        return [
            'label' => $first->format('F Y'),
            'ym' => $first->format('Y-m'),
            'prev' => $first->modify('-1 month')->format('Y-m'),
            'next' => $first->modify('+1 month')->format('Y-m'),
            'weekdays' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'weeks' => array_chunk($days, 7),
        ];
    }

    /**
     * Human date and time for an event, in the site's time zone.
     * "Sunday, December 6 · 9:30 – 11:00am", "Friday, January 22 – Sunday, January 24".
     */
    public function when(Entry $event): string
    {
        $tz = new DateTimeZone(Craft::$app->getTimeZone());
        $start = $this->local($event->pcoStartDate, $tz);
        $end = $this->local($event->pcoEndDate, $tz);
        if (!$start) {
            return '';
        }

        $dayFmt = $start->format('Y') === (new DateTimeImmutable('now', $tz))->format('Y') ? 'l, F j' : 'l, F j, Y';

        if ($event->pcoAllDay) {
            [, $lastDay] = $this->localSpan($event, $tz);
            return $lastDay->format('Y-m-d') === $start->format('Y-m-d')
                ? $start->format($dayFmt)
                : $start->format($dayFmt) . ' – ' . $lastDay->format($dayFmt);
        }

        if (!$end) {
            return $start->format($dayFmt) . ' · ' . self::time($start);
        }

        if ($end->format('Y-m-d') !== $start->format('Y-m-d')) {
            return $start->format($dayFmt) . ', ' . self::time($start) . ' – ' . $end->format($dayFmt) . ', ' . self::time($end);
        }

        $sameHalf = $start->format('a') === $end->format('a');
        return $start->format($dayFmt) . ' · ' . self::time($start, !$sameHalf) . ' – ' . self::time($end);
    }

    /** Machine-readable start for <time datetime="">. */
    public function isoStart(Entry $event): string
    {
        return $event->pcoStartDate?->format(DateTimeInterface::ATOM) ?? '';
    }

    /**
     * First and last local calendar day an event covers. All-day events end
     * at midnight of the day AFTER, so one second is taken off the end; a
     * Fri–Sun retreat would otherwise also show on Monday.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable} both at local midnight
     */
    private function localSpan(Entry $event, DateTimeZone $tz): array
    {
        $start = $this->local($event->pcoStartDate, $tz) ?? new DateTimeImmutable('now', $tz);
        $end = $this->local($event->pcoEndDate, $tz) ?? $start;
        if ($event->pcoAllDay && $end > $start) {
            $end = $end->modify('-1 second');
        }
        return [$start->setTime(0, 0), max($start, $end)->setTime(0, 0)];
    }

    private function local(?DateTimeInterface $dt, DateTimeZone $tz): ?DateTimeImmutable
    {
        return $dt ? DateTimeImmutable::createFromInterface($dt)->setTimezone($tz) : null;
    }

    /** "9:30am", "9am", or without the am/pm suffix when the range shares it. */
    private static function time(DateTimeImmutable $t, bool $withSuffix = true): string
    {
        $s = $t->format('i') === '00' ? $t->format('g') : $t->format('g:i');
        return $withSuffix ? $s . $t->format('a') : $s;
    }
}
