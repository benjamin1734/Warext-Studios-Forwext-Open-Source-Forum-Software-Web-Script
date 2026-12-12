<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\Core\Routing\BasePath;
use Forwext\Core\Admin\Integration\SystemIntegrationAccessPolicy;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;

final class AdminPlatformNavHtml
{
    public static function render(
        BasePath $basePath,
        string $active,
        EntityId $actor,
        PermissionAuthorizer $authorizer,
    ): string
    {
        $items = [
            'navigation' => ['Navigasyon', '/admin/navigation', 'acp.navigation.manage'],
            'modules' => ['Modüller', '/admin/modules', 'module.manage'],
            'integrations' => ['Entegrasyonlar', '/admin/integrations', null],
        ];

        $visible = [];
        foreach ($items as $key => [$label, $path, $permission]) {
            $canAccessItem = false;
            if ($permission !== null) {
                $canAccessItem = $authorizer->allows($actor, PermissionKey::fromString($permission));
            } else {
                foreach (SystemIntegrationAccessPolicy::navigationPermissions() as $candidate) {
                    if ($authorizer->allows($actor, PermissionKey::fromString($candidate))) {
                        $canAccessItem = true;
                        break;
                    }
                }
            }
            if (!$authorizer->allows($actor, PermissionKey::fromString('acp.access')) || !$canAccessItem) {
                continue;
            }

            $visible[$key] = [$label, $path];
        }
        if ($visible === []) {
            return '';
        }

        $html = '<nav class="platform-tabs" aria-label="Platform yönetimi">';
        foreach ($visible as $key => [$label, $path]) {
            $html .= '<a class="platform-tab" href="' . self::escape($basePath->prepend($path)) . '"'
                . ($active === $key ? ' aria-current="page"' : '') . '>'
                . self::escape($label) . '</a>';
        }

        return $html . '</nav>';
    }

    public static function stat(string $label, int $value, string $detail): string
    {
        return '<article class="platform-stat"><span>' . self::escape($label) . '</span><strong>'
            . $value . '</strong><small>' . self::escape($detail) . '</small></article>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
