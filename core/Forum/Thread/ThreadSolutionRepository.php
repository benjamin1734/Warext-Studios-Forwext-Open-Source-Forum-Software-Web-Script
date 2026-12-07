<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Thread;

use Forwext\Core\Domain\Entity\EntityId;

interface ThreadSolutionRepository
{
    public function findForThread(EntityId $threadId): ?ThreadSolution;

    public function mark(EntityId $threadId, EntityId $postId, EntityId $actorId, \DateTimeImmutable $at): ThreadSolution;

    public function remove(EntityId $threadId): void;
}
