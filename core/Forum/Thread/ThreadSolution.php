<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Thread;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;

final readonly class ThreadSolution
{
    public DateTimeImmutable $markedAt;

    public function __construct(
        public EntityId $threadId,
        public EntityId $postId,
        public EntityId $markedByUserId,
        public int $postPosition,
        DateTimeImmutable $markedAt,
    ) {
        if ($postPosition < 2) {
            throw new \InvalidArgumentException('A thread solution must be a reply, not the opening post.');
        }
        $this->markedAt = $markedAt->setTimezone(new DateTimeZone('UTC'));
    }
}
