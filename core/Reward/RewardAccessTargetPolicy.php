<?php

declare(strict_types=1);

namespace Forwext\Core\Reward;

use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Access\Permission\RestrictedPermissionAssignmentPolicy;
use Forwext\Core\Domain\Entity\EntityId;

/** @deprecated Use RestrictedPermissionAssignmentPolicy. */
final class RewardAccessTargetPolicy
{
    /** @return array<string,true> */
    public static function restrictedSubjectIds(QueryExecutor $database, string $subjectType): array
    {
        return RestrictedPermissionAssignmentPolicy::restrictedSubjectIds($database, $subjectType);
    }

    public static function isRewardable(
        QueryExecutor $database,
        string $subjectType,
        EntityId $subjectId,
    ): bool {
        return RestrictedPermissionAssignmentPolicy::isRewardable($database, $subjectType, $subjectId);
    }

    public static function isRestrictedPermission(string $permission): bool
    {
        return RestrictedPermissionAssignmentPolicy::isRestrictedPermission($permission);
    }
}
