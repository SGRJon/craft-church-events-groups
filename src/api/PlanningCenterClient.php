<?php

namespace upskillpros\churchsync\api;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use upskillpros\churchsync\models\EventOccurrence;
use upskillpros\churchsync\models\PcoGroup;

/**
 * Reads public events and groups from Planning Center.
 *
 * Every "is this public?" decision lives here, in one place, so the sync
 * service and the templates never have to know Planning Center's rules.
 * Getting one wrong means a hidden staff meeting or a private elder board
 * shows up on a church's public website, so these filters are deliberately
 * strict and each one is commented.
 */
class PlanningCenterClient
{
    // Pinned so a Planning Center release can't silently rename a field under
    // a live site. Groups 2026-11-10 replaced the old listed/publicly_visible
    // flags with `visibility`, which the group filter below depends on.
    // Calendar 2026-10-19 was still beta (it renames instance status fields).
    public const CALENDAR_VERSION = '2026-06-22';
    public const GROUPS_VERSION = '2026-11-10';

    // Planning Center's documented maximum.
    public const MAX_PER_PAGE = 100;

    // A runaway-loop guard, not a business limit: 50 pages of 100 is far more
    // than any church's public calendar or group list.
    private const MAX_PAGES = 50;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly int $perPage = self::MAX_PER_PAGE,
    ) {
    }

    /**
     * Upcoming public event occurrences, soonest first.
     *
     * @param int $daysAhead Stop at occurrences starting after this many days.
     *   Needed because a weekly service can have instances generated far into
     *   the future, and nobody wants 3 years of Sundays as entries.
     * @return EventOccurrence[]
     */
    public function getUpcomingEvents(int $daysAhead = 180): array
    {
        $horizon = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->add(new DateInterval("P{$daysAhead}D"));
        $results = [];

        $pages = $this->paginate('calendar', 'event_instances', [
            'filter' => 'future',
            'include' => 'event',
            'order' => 'starts_at',
        ], self::CALENDAR_VERSION);

        foreach ($pages as $page) {
            $events = $this->indexIncluded($page, 'Event');

            foreach ($page['data'] ?? [] as $instance) {
                $a = $instance['attributes'] ?? [];
                $startsAt = new DateTimeImmutable($a['starts_at']);

                // Results are ordered by start time, so the first one past the
                // horizon means everything after it is too. Stop paging.
                if ($startsAt > $horizon) {
                    return $results;
                }

                $eventId = $instance['relationships']['event']['data']['id'] ?? null;
                $event = $eventId !== null ? ($events[$eventId] ?? null) : null;
                if ($event === null || !$this->isPublicOccurrence($a, $event)) {
                    continue;
                }

                $results[] = new EventOccurrence(
                    instanceId: (string)$instance['id'],
                    eventId: (string)$eventId,
                    name: (string)($a['name'] ?? $event['name'] ?? ''),
                    startsAt: $startsAt,
                    endsAt: new DateTimeImmutable($a['ends_at']),
                    allDay: (bool)($a['all_day_event'] ?? false),
                    location: self::blankToNull($a['location'] ?? null),
                    summary: self::blankToNull($event['summary'] ?? null),
                    descriptionHtml: self::blankToNull($event['description'] ?? null),
                    imageUrl: self::safeUrl($event['image_url'] ?? null),
                    churchCenterUrl: self::safeUrl($a['church_center_url'] ?? null),
                    registrationUrl: self::safeUrl($event['registration_url'] ?? null),
                    featured: (bool)($event['featured'] ?? false),
                    recurrenceDescription: self::blankToNull($a['compact_recurrence_description'] ?? null),
                    updatedAt: self::latest($a['updated_at'] ?? null, $event['updated_at'] ?? null),
                );
            }
        }

        return $results;
    }

    /**
     * Public, active groups, in Planning Center's name order.
     *
     * @return PcoGroup[]
     */
    public function getPublicGroups(): array
    {
        $results = [];

        $pages = $this->paginate('groups', 'groups', [
            'include' => 'group_type',
            'order' => 'name',
            // Asking the server to filter saves paging through private groups.
            // isPublicGroup() below still checks, because this must never fail open.
            'where[visibility]' => 'public',
            'where[archive_status]' => 'not_archived',
        ], self::GROUPS_VERSION);

        foreach ($pages as $page) {
            $types = $this->indexIncluded($page, 'GroupType');

            foreach ($page['data'] ?? [] as $group) {
                $a = $group['attributes'] ?? [];
                if (!$this->isPublicGroup($a)) {
                    continue;
                }

                $typeId = $group['relationships']['group_type']['data']['id'] ?? null;
                $image = $a['header_image'] ?? [];

                $results[] = new PcoGroup(
                    id: (string)$group['id'],
                    name: (string)($a['name'] ?? ''),
                    descriptionHtml: self::blankToNull($a['description'] ?? null),
                    descriptionText: self::blankToNull($a['description_as_plain_text'] ?? null),
                    // Respect the group leader's choice to hide the meeting time.
                    schedule: ($a['publicly_display_meeting_schedule'] ?? true) ? self::blankToNull($a['schedule'] ?? null) : null,
                    groupTypeName: $typeId !== null ? self::blankToNull($types[$typeId]['name'] ?? null) : null,
                    imageUrl: is_array($image) ? self::safeUrl($image['medium'] ?? $image['original'] ?? null) : null,
                    contactEmail: self::blankToNull($a['contact_email'] ?? null),
                    isVirtual: ($a['location_type_preference'] ?? null) === 'virtual',
                    virtualLocationUrl: self::safeUrl($a['virtual_location_url'] ?? null),
                    churchCenterUrl: self::safeUrl($a['public_church_center_web_url'] ?? null),
                    membershipsCount: (int)($a['memberships_count'] ?? 0),
                    createdAt: isset($a['created_at']) ? new DateTimeImmutable($a['created_at']) : null,
                );
            }
        }

        return $results;
    }

    /**
     * An occurrence is public only when every one of these holds:
     * - the event is published to Church Center (not "Hidden"),
     * - the event is approved (A), not pending or rejected,
     * - the event isn't link-only (shared privately by URL),
     * - this particular date isn't canceled.
     */
    private function isPublicOccurrence(array $instance, array $event): bool
    {
        return ($event['visible_in_church_center'] ?? false) === true
            && ($event['approval_status'] ?? null) === 'A'
            && ($event['link_only'] ?? false) !== true
            && ($instance['canceled'] ?? false) !== true;
    }

    /** Public directory groups only. Link-only and private groups stay off the website. */
    private function isPublicGroup(array $group): bool
    {
        return ($group['visibility'] ?? null) === 'public'
            && empty($group['archived_at']);
    }

    /**
     * Pages by offset until a short page comes back. Planning Center's docs
     * don't pin down the links/meta keys for the next page, and counting rows
     * works whatever those keys turn out to be.
     *
     * @return Generator<array<string, mixed>>
     */
    private function paginate(string $app, string $path, array $query, string $version): Generator
    {
        $query['per_page'] = $this->perPage;

        for ($page = 0, $offset = 0; $page < self::MAX_PAGES; $page++, $offset += $this->perPage) {
            $query['offset'] = $offset;
            $body = $this->transport->get($app, $path, $query, $version);
            yield $body;

            if (count($body['data'] ?? []) < $this->perPage) {
                return;
            }
        }

        throw new PlanningCenterException("Stopped after {$page} pages from Planning Center {$app}. That's more data than expected, so the sync was halted to be safe.");
    }

    /** @return array<string, array<string, mixed>> attributes of included resources, keyed by id */
    private function indexIncluded(array $page, string $type): array
    {
        $out = [];
        foreach ($page['included'] ?? [] as $resource) {
            if (($resource['type'] ?? null) === $type) {
                $out[(string)$resource['id']] = $resource['attributes'] ?? [];
            }
        }
        return $out;
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;
        return $value === '' ? null : $value;
    }

    /**
     * Only http(s) URLs get through. These values end up in href and src
     * attributes on a public page, so a "javascript:" link typed into
     * Planning Center must not become a clickable script on the church site.
     */
    private static function safeUrl(mixed $value): ?string
    {
        $value = self::blankToNull($value);
        if ($value === null || !preg_match('#^https?://#i', $value)) {
            return null;
        }
        return filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : null;
    }

    /** Either side changing should count as a change, so take the later stamp. */
    private static function latest(?string ...$stamps): DateTimeImmutable
    {
        $dates = array_map(fn($s) => new DateTimeImmutable($s), array_filter($stamps));
        return $dates ? max($dates) : new DateTimeImmutable('@0');
    }
}
