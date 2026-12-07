<?php

declare(strict_types=1);

namespace Forwext\Core\Presence;

final readonly class OnlineDirectoryResult
{
    /** @param list<OnlineUser> $users */
    public function __construct(
        public array $users,
        public bool $available,
    ) {
    }
}
