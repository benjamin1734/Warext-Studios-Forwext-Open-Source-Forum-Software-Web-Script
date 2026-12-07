<?php

declare(strict_types=1);

namespace Forwext\Core\Profile\Activity;

use DateTimeImmutable;

interface ActivityFeedRepository
{
    /**
     * @param null|list<ActivityFeedType> $types
     * @return list<ActivityFeedEntry>
     */
    public function candidates(int $limit = 100, int $offset = 0, ?array $types = null, ?DateTimeImmutable $since = null): array;
}
