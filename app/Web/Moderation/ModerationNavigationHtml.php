<?php

declare(strict_types=1);

namespace Forwext\App\Web\Moderation;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;

final class ModerationNavigationHtml
{
    public static function render(
        BasePath $basePath,
        string $active,
        bool $canViewAudit,
        bool $canManage = false,
        bool $canViewDiscipline = false,
        bool $canViewAbuse = false,
        bool $canViewWorkspace = true,
    ): string
    {
        $links = [];
        if ($canViewWorkspace) {
            $links['workspace'] = ['/moderation', 'Çalışma alanı'];
        }
        if ($canManage && $canViewWorkspace) {
            $links['approval'] = ['/moderation/approval', 'Onay kuyruğu'];
        }
        if ($canViewDiscipline && $canViewWorkspace) {
            $links['discipline'] = ['/moderation/discipline', 'Disiplin'];
        }
        if ($canViewAbuse && $canViewWorkspace) {
            $links['abuse'] = ['/moderation/abuse', 'Kötüye kullanım'];
        }
        if ($canViewAudit) {
            $links['audit'] = ['/moderation/audit', 'Audit'];
            $links['oversight'] = ['/moderation/oversight', 'Bağımsız denetim'];
        }

        $html = '<nav class="moderation-nav" aria-label="Moderasyon gezinmesi">';
        foreach ($links as $key => [$path, $label]) {
            $html .= '<a href="' . self::e($basePath->prepend($path)) . '"'
                . ($active === $key ? ' aria-current="page"' : '') . '>' . self::e($label) . '</a>';
        }
        return $html . '</nav>';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
