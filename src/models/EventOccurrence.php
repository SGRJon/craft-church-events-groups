<?php

namespace upskillpros\churchsync\models;

use DateTimeImmutable;

/**
 * One dated occurrence of a Planning Center event, already filtered to what a
 * church would show publicly. Planning Center splits this across EventInstance
 * (when and where) and Event (what); the sync only ever wants both together.
 *
 * Keyed on the instance id, not the event id: a weekly service is one Event
 * with many instances, and each date needs its own entry.
 */
final class EventOccurrence
{
    public function __construct(
        public readonly string $instanceId,
        public readonly string $eventId,
        public readonly string $name,
        public readonly DateTimeImmutable $startsAt,
        public readonly DateTimeImmutable $endsAt,
        public readonly bool $allDay,
        public readonly ?string $location,
        public readonly ?string $summary,
        public readonly ?string $descriptionHtml,
        public readonly ?string $imageUrl,
        public readonly ?string $churchCenterUrl,
        public readonly ?string $registrationUrl,
        public readonly bool $featured,
        public readonly ?string $recurrenceDescription,
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }
}
