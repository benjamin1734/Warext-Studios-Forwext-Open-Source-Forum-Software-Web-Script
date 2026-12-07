<?php
declare(strict_types=1);
require $argv[1] . '/vendor/autoload.php';
$mode = $argv[2] ?? 'all';
$repo = new class($mode) implements Forwext\Core\Domain\Access\Permission\PermissionRuleRepository {
    public function __construct(private string $mode) {}

    public function definition(Forwext\Core\Domain\Access\Permission\PermissionKey $key): ?Forwext\Core\Domain\Access\Permission\PermissionDefinition { return new Forwext\Core\Domain\Access\Permission\PermissionDefinition($key, Forwext\Core\Domain\Access\Permission\PermissionValueType::Flag); }
    public function rules(Forwext\Core\Domain\Access\Permission\PermissionKey $key, Forwext\Core\Domain\Access\UserAccessAssignment $assignment, ?Forwext\Core\Domain\Entity\EntityId $nodeId): array {
        $allowed = match ($this->mode) {
            'forum-only' => ['acp.access', 'moderation.access'],
            'support-management' => ['acp.access', 'support.ticket.management_team', 'support.ticket.view_all'],
            default => null,
        };
        if ($allowed !== null && !in_array($key->value(), $allowed, true)) { return []; }
        return [new Forwext\Core\Domain\Access\Permission\PermissionRule(Forwext\Core\Domain\Access\Permission\PermissionSubjectType::User,$assignment->userId(),Forwext\Core\Domain\Access\Permission\PermissionEffect::Allow)];
    }
};
$auth = new Forwext\Core\Domain\Access\Permission\PermissionAuthorizer(
    new Forwext\Core\Domain\Access\Permission\PermissionEngine($repo),
    new class implements Forwext\Core\Domain\Access\UserAccessAssignmentProvider {
        public function find(Forwext\Core\Domain\Entity\EntityId $userId): ?Forwext\Core\Domain\Access\UserAccessAssignment { return new Forwext\Core\Domain\Access\UserAccessAssignment($userId,Forwext\Core\Domain\Entity\EntityId::fromString('00000000000000000000000000000001')); }
    }
);
$nav=Forwext\Core\Admin\Navigation\AdminNavigationRegistry::withCoreDefaults($auth);
$actor=Forwext\Core\Domain\Entity\EntityId::fromString('00000000000000000000000000000002');
$visibleAdminItems = $nav->visibleAdminItems($actor);
$visibleItems = $nav->visible($actor);
echo json_encode([
    'mode'=>$mode,
    'admin_root'=>$nav->forPath('/admin')?->key,
    'has_any_management_items'=>$nav->hasAccessibleItems($actor),
    'has_acp_items'=>$nav->hasAccessibleAdminItems($actor),
    'acp_navigation_paths'=>array_map(static fn ($item): string => $item->path, $visibleAdminItems),
    'non_acp_management_paths'=>array_values(array_map(
        static fn ($item): string => $item->path,
        array_filter($visibleItems, static fn ($item): bool => !str_starts_with($item->path, '/admin/')),
    )),
    'staff_links'=>Forwext\App\Web\Profile\StaffNavigation::links($actor,$auth),
    'theme_path'=>$nav->forPath('/admin/appearance/themes')?->key,
], JSON_THROW_ON_ERROR), PHP_EOL;

