<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use Forwext\Core\Domain\Entity\EntityId;

final readonly class CommunityGroupDiscussion
{
    public function __construct(
        public EntityId $discussionId,
        public EntityId $groupId,
        public EntityId $authorUserId,
        public string $authorUsername,
        public string $title,
        public string $body,
        public bool $pinned,
        public int $replyCount,
        public ?string $lastReply,
        public ?string $lastReplyAuthor,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
