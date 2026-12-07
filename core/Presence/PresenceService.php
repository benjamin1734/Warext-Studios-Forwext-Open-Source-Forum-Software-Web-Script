<?php

declare(strict_types=1);

namespace Forwext\Core\Presence;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Infrastructure\Clock;
use Forwext\Core\Infrastructure\SystemClock;

final readonly class PresenceService
{
    private const ONLINE_WINDOW_SECONDS = 300;

    public function __construct(
        private DatabasePresenceRepository $repository,
        private Clock $clock = new SystemClock(),
    ) {
    }

    public function heartbeat(EntityId $userId, ?string $activityType = null, ?string $activityId = null): void
    {
        $this->repository->touch($userId, $this->clock->now(), $activityType, $activityId);
    }

    public function setVisibility(EntityId $userId, PresenceVisibility $visibility): void
    {
        $this->repository->setVisibility($userId, $visibility, $this->clock->now());
    }

    public function visibility(EntityId $userId): PresenceVisibility
    {
        return $this->repository->visibility($userId);
    }

    /** @return list<OnlineUser> */
    public function online(bool $viewerAuthenticated, int $limit = 50, ?EntityId $viewerId = null): array
    {
        return $this->onlineDirectory($viewerAuthenticated, $limit, $viewerId)->users;
    }

    public function onlineDirectory(bool $viewerAuthenticated, int $limit = 50, ?EntityId $viewerId = null): OnlineDirectoryResult
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        return $this->repository->onlineDirectory(
            $viewerAuthenticated,
            $now->sub(new DateInterval('PT' . self::ONLINE_WINDOW_SECONDS . 'S')),
            $limit,
            $viewerId,
        );
    }
}
