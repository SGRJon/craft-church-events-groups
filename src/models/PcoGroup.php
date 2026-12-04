<?php

namespace upskillpros\churchsync\models;

use DateTimeImmutable;

/**
 * One public Planning Center group. Named PcoGroup, not Group, to avoid
 * confusion with Craft's own user groups in code that imports both.
 */
final class PcoGroup
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $descriptionHtml,
        public readonly ?string $descriptionText,
        public readonly ?string $schedule,
        public readonly ?string $groupTypeName,
        public readonly ?string $imageUrl,
        public readonly ?string $contactEmail,
        public readonly bool $isVirtual,
        public readonly ?string $virtualLocationUrl,
        public readonly ?string $churchCenterUrl,
        public readonly int $membershipsCount,
        public readonly ?DateTimeImmutable $createdAt,
    ) {
    }
}
