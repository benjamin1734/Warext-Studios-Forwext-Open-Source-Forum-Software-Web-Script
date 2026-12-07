<?php

declare(strict_types=1);

namespace Forwext\Core\Social\Interaction;

use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Post\PostId;

final readonly class ReactionReceivedEntry
{
    public function __construct(
        public PostId $postId,
        public string $reactorUsername,
        public string $reactionKey,
        public string $reactionLabel,
        public string $reactedAtUtc,
        public EntityId $threadId,
        public string $threadTitle,
        public int $postPosition,
    ) {
    }
}
