<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Admin\AdminInformationArchitectureService;
use Forwext\Core\Admin\Navigation\AdminNavigationRegistry;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Routing\BasePath;

/** Permission-filtered staff destinations shared by every public page shell. */
final class StaffNavigation
{
    /**
     * @return list<array{0:string,1:string}>
     */
    public static function links(EntityId $actor, PermissionAuthorizer $authorizer): array
    {
        $links = [];
        $adminNavigation = AdminNavigationRegistry::withCoreDefaults($authorizer);
        if ($authorizer->allows($actor, PermissionKey::fromString(AdminInformationArchitectureService::ACCESS_PERMISSION))
            && $adminNavigation->hasAccessibleAdminItems($actor)
        ) {
            $links[] = ['Yönetim paneli', '/admin'];
        }
        if ($authorizer->allows($actor, PermissionKey::fromString('moderation.access'))) {
            $links[] = ['Moderasyon', '/moderation'];
        }
        if ($authorizer->allows($actor, PermissionKey::fromString('moderation.appeal.review'))) {
            $links[] = ['İtirazlar', '/moderation/appeals'];
        }
        if ($authorizer->allows($actor, PermissionKey::fromString('audit.view'))) {
            $links[] = ['Denetim raporları', '/moderation/oversight/reports'];
        }

        if ($authorizer->allows($actor, PermissionKey::fromString('support.forum.access'))) {
            $links[] = ['Destek · Forum', '/forums'];
        }

        $canManageSupport = $authorizer->allows($actor, PermissionKey::fromString('support.ticket.management_team'))
            && $authorizer->allows($actor, PermissionKey::fromString('support.ticket.view_all'));
        if ($canManageSupport) {
            $links[] = ['Destek talepleri', '/support/staff'];
            if ($authorizer->allows($actor, PermissionKey::fromString('acp.access'))) {
                $links[] = ['Destek · ACP', '/admin/support'];
            }
        }
        if ($authorizer->allows($actor, PermissionKey::fromString('bug.report.view_all'))) {
            $links[] = ['Hata bildirimleri', '/bugs/staff'];
        }

        return $links;
    }

    /**
     * Keep the utility row compact while exposing every accessible forum-side
     * staff workspace in the account menu, including capability-only roles.
     *
     * @param list<array{0:string,1:string}> $links
     * @return list<array{0:string,1:string}>
     */
    public static function accountLinks(
        array $links,
        EntityId $actor,
        PermissionAuthorizer $authorizer,
    ): array {
        $paths = [];
        foreach ($links as [, $path]) {
            $paths[$path] = true;
        }

        $registry = AdminNavigationRegistry::withCoreDefaults($authorizer);
        $hasModerationWorkspace = isset($paths['/moderation']);
        $accountWorkspaceKeys = [
            'admin.content.manager',
            'admin.faq',
            'admin.referrals',
            'admin.giveaways',
        ];
        if (!$hasModerationWorkspace) {
            $accountWorkspaceKeys = [
                ...$accountWorkspaceKeys,
                'admin.moderation.approvals',
                'admin.moderation.freshness',
                'admin.moderation.freshness.policy',
                'admin.moderation.discipline',
                'admin.moderation.abuse',
                'admin.moderation.audit',
                'admin.moderation.oversight',
            ];
        }

        foreach ($accountWorkspaceKeys as $key) {
            $item = $registry->find($key);
            if ($item === null || str_starts_with($item->path, '/admin/')
                || isset($paths[$item->path]) || !$registry->allowsItem($actor, $item)
            ) {
                continue;
            }
            $links[] = [$item->label, $item->path];
            $paths[$item->path] = true;
        }

        return $links;
    }

    /** @param list<array{0:string,1:string}> $links */
    public static function render(array $links, BasePath $basePath): string
    {
        if ($links === []) {
            return '';
        }

        $html = '<span class="utility-staff-shortcuts" role="group" aria-label="Yetkili araçları">';
        foreach ($links as [$label, $path]) {
            $href = htmlspecialchars($basePath->prepend($path), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $text = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= '<a class="utility-staff-link" href="' . $href . '">' . $text . '</a>';
        }
        return $html . '</span>';
    }

    /** @param list<array{0:string,1:string}> $links */
    public static function renderAccountGroup(array $links, BasePath $basePath): string
    {
        if ($links === []) {
            return '';
        }

        $items = '';
        foreach ($links as [$label, $path]) {
            $href = htmlspecialchars($basePath->prepend($path), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $text = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $items .= '<a class="nav-account-link" href="' . $href . '">' . $text . '</a>';
        }

        return '<section class="nav-account-group nav-account-group--staff" data-account-group="staff">'
            . '<strong class="nav-account-group-title">Yetkili araçları</strong>'
            . '<div class="nav-account-group-links">' . $items . '</div></section>';
    }

    /** @param list<array{0:string,1:string}> $links */
    public static function renderMobileMenu(array $links, BasePath $basePath): string
    {
        if ($links === []) {
            return '';
        }

        $items = '';
        foreach ($links as [$label, $path]) {
            $href = htmlspecialchars($basePath->prepend($path), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $text = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $items .= '<a class="nav-primary-staff-link" href="' . $href . '">' . $text . '</a>';
        }

        return '<details class="nav-primary-menu nav-primary-menu--staff" data-staff-tools-menu>'
            . '<summary><span class="nav-primary-menu-label">Yetkili araçları</span>'
            . '<span class="nav-primary-menu-caret" aria-hidden="true"></span></summary>'
            . '<div class="nav-primary-popover" aria-label="Yetkili araçları">' . $items . '</div></details>';
    }
}
