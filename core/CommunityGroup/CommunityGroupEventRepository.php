<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use Forwext\Core\Domain\Entity\EntityId;

interface CommunityGroupEventRepository
{
    /** @return list<CommunityGroupEvent> */
    public function upcoming(EntityId $groupId, int $limit = 8): array;

    public function create(
        EntityId $groupId,
        EntityId $creatorUserId,
        string $title,
        string $description,
        string $location,
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        DateTimeImmutable $now,
    ): EntityId;

    public function cancel(EntityId $groupId, EntityId $eventId, DateTimeImmutable $now): void;

    public function respond(
        EntityId $groupId,
        EntityId $eventId,
        EntityId $userId,
        string $response,
        DateTimeImmutable $now,
    ): void;

    public function response(EntityId $eventId, EntityId $userId): ?string;
}
