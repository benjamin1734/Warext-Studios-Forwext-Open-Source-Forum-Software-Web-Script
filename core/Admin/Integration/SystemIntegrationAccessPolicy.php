<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Integration;

use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;

/** Central permission policy for ACP integration settings and secrets. */
final class SystemIntegrationAccessPolicy
{
    public const LEGACY_PERMISSION = 'integration.manage';
    public const SECRET_PERMISSION = 'integration.secrets.manage';

    public static function canManageSection(
        EntityId $actor,
        IntegrationSection $section,
        PermissionAuthorizer $authorizer,
    ): bool {
        return self::allows($actor, self::LEGACY_PERMISSION, $authorizer)
            || self::allows($actor, $section->permissionKey(), $authorizer);
    }

    public static function canManageSecrets(
        EntityId $actor,
        IntegrationSection $section,
        PermissionAuthorizer $authorizer,
    ): bool {
        if (self::allows($actor, self::LEGACY_PERMISSION, $authorizer)) {
            return true;
        }

        return self::allows($actor, $section->permissionKey(), $authorizer)
            && self::allows($actor, self::SECRET_PERMISSION, $authorizer);
    }

    /** @return list<string> */
    public static function navigationPermissions(): array
    {
        $permissions = [self::LEGACY_PERMISSION];
        foreach (IntegrationSection::cases() as $section) {
            $permissions[] = $section->permissionKey();
        }

        return array_values(array_unique($permissions));
    }

    private static function allows(EntityId $actor, string $permission, PermissionAuthorizer $authorizer): bool
    {
        return $authorizer->allows($actor, PermissionKey::fromString($permission));
    }
}
