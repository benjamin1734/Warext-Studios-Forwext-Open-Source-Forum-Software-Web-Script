<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use Forwext\Core\Domain\Entity\EntityId;

final readonly class CommunityGroupEvent
{
    public function __construct(
        public EntityId $eventId,
        public EntityId $groupId,
        public EntityId $creatorUserId,
        public string $title,
        public string $description,
        public string $location,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
        public int $attendingCount,
        public int $interestedCount,
        public string $state,
    ) {
    }
}
