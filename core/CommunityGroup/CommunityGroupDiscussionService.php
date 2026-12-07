<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use Forwext\Core\Domain\Access\Permission\PermissionDecision;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

final readonly class CommunityGroupDiscussionService
{
    public function __construct(private CommunityGroupDiscussionRepository $discussions, private CommunityGroupService $groups) {}
    public function recent(EntityId $groupId):array{return $this->discussions->recent($groupId);}
    public function create(EntityId $actor,EntityId $groupId,string $title,string $body,DateTimeImmutable $now):EntityId
    {
        $this->requireMember($actor,$groupId);
        $title=trim($title);$body=trim($body);
        if($title===''||mb_strlen($title)>160||$body===''||mb_strlen($body)>12000)throw new InvalidArgumentException('Discussion fields are invalid.');
        return $this->discussions->create($groupId,$actor,$title,$body,$now);
    }
    public function reply(EntityId $actor,EntityId $groupId,EntityId $discussionId,string $body,DateTimeImmutable $now):void
    {
        $this->requireMember($actor,$groupId);$body=trim($body);
        if($body===''||mb_strlen($body)>6000)throw new InvalidArgumentException('Reply is invalid.');
        $this->discussions->reply($groupId,$discussionId,$actor,$body,$now);
    }
    public function setPinned(EntityId $actor,EntityId $groupId,EntityId $discussionId,bool $pinned,DateTimeImmutable $now):void
    {
        $group=$this->groups->detail($groupId,$actor);
        if(!$this->groups->canManage($actor,$group))throw new PermissionDeniedException(PermissionDecision::deny('group_manager_required'));
        $this->discussions->setPinned($groupId,$discussionId,$pinned,$now);
    }
    private function requireMember(EntityId $actor,EntityId $groupId):void
    {
        $this->groups->detail($groupId,$actor);$membership=$this->groups->membership($groupId,$actor);
        if($membership===null||!$membership->active())throw new PermissionDeniedException(PermissionDecision::deny('group_membership_required'));
    }
}
