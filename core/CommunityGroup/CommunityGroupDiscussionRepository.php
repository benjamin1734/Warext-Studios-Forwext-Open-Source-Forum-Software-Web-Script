<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use Forwext\Core\Domain\Entity\EntityId;

interface CommunityGroupDiscussionRepository
{
    /** @return list<CommunityGroupDiscussion> */
    public function recent(EntityId $groupId, int $limit = 12): array;
    public function create(EntityId $groupId, EntityId $author, string $title, string $body, \DateTimeImmutable $now): EntityId;
    public function reply(EntityId $groupId, EntityId $discussionId, EntityId $author, string $body, \DateTimeImmutable $now): void;
    public function setPinned(EntityId $groupId, EntityId $discussionId, bool $pinned, \DateTimeImmutable $now): void;
}
