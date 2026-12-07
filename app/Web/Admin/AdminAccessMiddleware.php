<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Auth\StaffAccessDeniedResponse;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Admin\Navigation\AdminNavigationRegistry;
use Forwext\Core\Http\Middleware\MiddlewareInterface;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final readonly class AdminAccessMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private AdminNavigationRegistry $navigation,
        private BasePath $basePath,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $next): Response
    {
        $path = parse_url($request->uri(), PHP_URL_PATH);
        $path = is_string($path) ? $this->basePath->strip($path) : null;
        if (is_string($path) && $path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }
        // Moderation workspaces are forum-native. Only the dedicated summary
        // remains under /admin and requires ACP access.
        $adminPath = $path === '/admin' || (is_string($path) && str_starts_with($path, '/admin/'));
        $managementFeature = $path === '/admin' ? null : (is_string($path) ? $this->navigation->forPath($path) : null);
        $adminSupportTicketDetail = is_string($path)
            && preg_match('~^/admin/support/tickets/[0-9a-f]{32}$~D', $path) === 1;
        $adminSupportTicketAttachment = is_string($path)
            && preg_match('~^/admin/support/tickets/[0-9a-f]{32}/attachments/[0-9a-f]{32}$~D', $path) === 1;
        $supportTicketOperation = is_string($path)
            && ($path === '/admin/support/tickets' || str_starts_with($path, '/admin/support/tickets/'));
        // Bug-report staff work is a forum-native workflow. The bug-report
        // permission is checked by its handler and does not grant ACP access.
        $forumNativeBugStaffPath = is_string($path)
            && ($path === '/bugs/staff' || str_starts_with($path, '/bugs/staff/'));
        // The management-team support queue is also a forum-native workflow.
        // Its handler checks support.ticket.management_team directly; it must
        // not inherit the ACP permission attached to the shared navigation item.
        $forumNativeSupportStaffPath = $path === '/support/staff';
        if (!$adminPath && $managementFeature === null && !$adminSupportTicketDetail && !$adminSupportTicketAttachment) {
            return $next->handle($request);
        }

        $actor = $this->viewers->resolve($request);
        if (($adminPath || $managementFeature !== null || $adminSupportTicketDetail || $adminSupportTicketAttachment) && $actor === null) {
            $title = $adminPath ? 'Yönetim paneli' : 'Yetkili aracı';
            $description = $adminPath
                ? 'Yönetim paneline erişmek için giriş yapmalısın.'
                : 'Bu yönetim veya moderasyon aracını kullanmak için giriş yapmalısın.';

            return Response::html(AuthenticationRequiredHtml::page($title, $description, $this->basePath), 401)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }
        if ($adminPath && $actor !== null
            && !$this->authorizer->allows($actor, PermissionKey::fromString('acp.access'))
        ) {
            return $this->denied($path, false, $actor);
        }

        // ACP membership gates every route under /admin; each section then has
        // its own permission below. Forum-native staff workflows remain outside
        // /admin and rely on their own narrower permissions.
        if (($adminSupportTicketDetail || $adminSupportTicketAttachment) && $actor !== null && !$this->canManageSupportTickets($actor)) {
            return $this->denied($path, true, $actor);
        }

        if ($path === '/admin' && $actor !== null && !$this->navigation->hasAccessibleAdminItems($actor)) {
            return $this->denied($path, true, $actor);
        }

        // The sidebar endpoint only returns permissions-filtered navigation.
        // Treating it as the menu editor incorrectly requires acp.manage and
        // hides all module links from limited ACP staff.
        $sidebarNavigation = $path === '/admin/sidebar-navigation';
        if ($supportTicketOperation && $actor !== null && !$this->canManageSupportTickets($actor)) {
            return $this->denied($path, true, $actor);
        }

        // The support dashboard reports SLA and category metrics, while an
        // individual ticket is an operational task. Keep report.view on the
        // dashboard and authorize ticket routes by the narrower ticket duties.
        if ($managementFeature !== null && !$sidebarNavigation && !$forumNativeBugStaffPath
            && !$forumNativeSupportStaffPath && !$supportTicketOperation && $actor !== null
            && !$this->navigation->allowsItem($actor, $managementFeature)
        ) {
            $hasAdminAccess = $this->authorizer->allows($actor, PermissionKey::fromString('acp.access'));

            return $this->denied($path, $hasAdminAccess, $actor);
        }

        if ($adminPath) {
            $feature = !$sidebarNavigation ? $managementFeature : null;
            if ($path !== '/admin' && !$sidebarNavigation && $feature === null && !$supportTicketOperation) {
                return $this->denied($path, true, $actor);
            }
        }

        $response = $next->handle($request);
        if ($response->status() === 403 && in_array(trim($response->body()), ['Forbidden', 'Forbidden.'], true)) {
            if ($adminPath) {
                return $this->denied($path, true, $actor);
            }
            if ($managementFeature !== null && $actor !== null) {
                $hasAdminAccess = $this->authorizer->allows($actor, PermissionKey::fromString('acp.access'));

                return $this->denied($path, $hasAdminAccess, $actor);
            }
        }

        return $response;
    }

    private function canManageSupportTickets(\Forwext\Core\Domain\Entity\EntityId $actor): bool
    {
        foreach ([
            'acp.access',
            'support.ticket.management_team',
            'support.ticket.view_all',
        ] as $permission) {
            if (!$this->authorizer->allows($actor, PermissionKey::fromString($permission))) {
                return false;
            }
        }

        return true;
    }

    private function denied(?string $path, bool $hasAdminAccess, EntityId $actor): Response
    {
        $isModerationPath = is_string($path) && ($path === '/moderation' || str_starts_with($path, '/moderation/'));
        $canReturnToModeration = $isModerationPath
            && $this->authorizer->allows($actor, PermissionKey::fromString('moderation.access'));
        $returnPath = $canReturnToModeration ? '/moderation' : ($hasAdminAccess ? '/admin' : '/');

        return StaffAccessDeniedResponse::create($this->basePath, $hasAdminAccess, $returnPath);
    }
}


