<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionDecision;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

final readonly class CommunityGroupEventService
{
    public function __construct(
        private CommunityGroupEventRepository $events,
        private CommunityGroupService $groups,
        private PermissionAuthorizer $authorizer,
    ) {
    }

    /** @return list<CommunityGroupEvent> */
    public function upcoming(EntityId $groupId): array
    {
        return $this->events->upcoming($groupId);
    }

    public function response(EntityId $eventId, EntityId $userId): ?string
    {
        return $this->events->response($eventId,$userId);
    }

    public function create(
        EntityId $actor,
        EntityId $groupId,
        string $title,
        string $description,
        string $location,
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        DateTimeImmutable $now,
    ): EntityId {
        $group = $this->groups->detail($groupId, $actor);
        $this->requireManager($actor, $group);
        if (!$group->isActive()) {
            throw new InvalidArgumentException('Archived groups cannot create events.');
        }
        $title = trim($title);
        $description = trim($description);
        $location = trim($location);
        if ($title === '' || mb_strlen($title) > 120 || $description === '' || mb_strlen($description) > 4000
            || mb_strlen($location) > 240) {
            throw new InvalidArgumentException('Community group event fields are invalid.');
        }
        $now = $now->setTimezone(new \DateTimeZone('UTC'));
        $startsAt = $startsAt->setTimezone(new \DateTimeZone('UTC'));
        $endsAt = $endsAt?->setTimezone(new \DateTimeZone('UTC'));
        if ($startsAt <= $now || $startsAt > $now->modify('+5 years') || ($endsAt !== null && $endsAt <= $startsAt)) {
            throw new InvalidArgumentException('Community group event time range is invalid.');
        }
        return $this->events->create($groupId,$actor,$title,$description,$location,$startsAt,$endsAt,$now);
    }

    public function cancel(EntityId $actor, EntityId $groupId, EntityId $eventId, DateTimeImmutable $now): void
    {
        $group = $this->groups->detail($groupId, $actor);
        $this->requireManager($actor, $group);
        $this->events->cancel($groupId,$eventId,$now);
    }

    public function respond(
        EntityId $actor,
        EntityId $groupId,
        EntityId $eventId,
        string $response,
        DateTimeImmutable $now,
    ): void {
        $this->groups->detail($groupId, $actor);
        $membership = $this->groups->membership($groupId,$actor);
        if ($membership === null || !$membership->active()) {
            throw new PermissionDeniedException(PermissionDecision::deny('group_membership_required'));
        }
        $this->events->respond($groupId,$eventId,$actor,$response,$now);
    }

    private function requireManager(EntityId $actor, CommunityGroup $group): void
    {
        if (!$this->groups->canManage($actor,$group)) {
            throw new PermissionDeniedException(
                $this->authorizer->resolve($actor, PermissionKey::fromString('group.moderate_any')),
            );
        }
    }
}
