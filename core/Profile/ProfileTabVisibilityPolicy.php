<?php

declare(strict_types=1);

namespace Forwext\Core\Profile;

use Forwext\Core\Domain\Entity\EntityId;

final class ProfileTabVisibilityPolicy
{
    public static function allows(
        UserProfile $profile,
        ProfileTab $tab,
        ?EntityId $viewerId,
        ProfileAccessPolicy $accessPolicy,
    ): bool {
        return $tab->enabled
            && $accessPolicy->canViewSection($profile, $tab->visibility, $viewerId);
    }
}
