<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Community;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Audit\AuditAction;
use Forwext\Core\Audit\AuditEvent;
use Forwext\Core\Audit\AuditRecorder;
use Forwext\Core\Audit\AuditRequestId;
use Forwext\Core\Audit\AuditScope;
use Forwext\Core\Audit\CoreAuditService;
use Forwext\Core\Audit\DatabaseAuditEventStore;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Domain\Access\AccessIdentifier;
use Forwext\Core\Domain\Access\Appearance\RoleAppearance;
use Forwext\Core\Domain\Access\Appearance\RoleAppearanceRepository;
use Forwext\Core\Domain\Access\Permission\Analyzer\PermissionAnalysis;
use Forwext\Core\Domain\Access\Permission\Analyzer\PermissionAnalyzer;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionEffect;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Access\Permission\PermissionValueType;
use Forwext\Core\Domain\Access\Role;
use Forwext\Core\Domain\Access\RoleKind;
use Forwext\Core\Domain\Access\UserAccessAssignmentProvider;
use Forwext\Core\Domain\Access\UserGroup;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Discord\DiscordRoleSyncService;
use Forwext\Core\Registration\DatabaseRegistrationAccessProvisioner;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeType;
use InvalidArgumentException;

final readonly class AdminCommunityService
{
    public const MANAGE_PERMISSION_RULES = 'acp.permissions.manage';
    public const MANAGE_USERS = 'acp.users.manage';
    public const MANAGE_FORUMS = 'acp.forums.manage';
    public const VIEW_CONTENT = 'acp.content.view';
    public const VIEW_MODERATION = 'acp.moderation.view';

    public function __construct(
        private DatabaseConnection $database,
        private UserRepository $users,
        private UserAccessAssignmentProvider $assignments,
        private PermissionAnalyzer $permissionAnalyzer,
        private RoleAppearanceRepository $roleAppearances,
        private ForumNodeRepository $nodes,
        private PermissionAuthorizer $authorizer,
        private AuditRecorder $audit,
        private DatabaseRegistrationAccessProvisioner $registrationAccess,
        private ?DiscordRoleSyncService $discordRoleSync = null,
    ) {
    }

    /**
     * @return array{
     *   users:list<array<string,mixed>>,
     *   selected:?\Forwext\Core\Domain\User\User,
     *   selected_history:list<\Forwext\Core\Domain\User\UserHistoryEntry>,
     *   access:array{primary:?string,secondary:list<string>,roles:list<string>},
     *   search:string,
     *   group_filter:?string,
     *   role_filter:?string
     * }
     */
    public function usersSnapshot(
        EntityId $actor,
        string $search,
        ?EntityId $selectedUserId,
        int $page = 1,
        string $status = 'all',
        int $perPage = 50,
        ?string $groupFilter = null,
        ?string $roleFilter = null,
    ): array
    {
        $this->requirePermission($actor, self::MANAGE_USERS);
        $search = trim($search);
        if (strlen($search) > 80 || preg_match('//u', $search) !== 1) {
            throw new InvalidArgumentException('ACP user search is invalid.');
        }
        if ($page < 1 || $page > 100000) {
            throw new InvalidArgumentException('ACP user page is out of range.');
        }
        if ($status !== 'all' && UserStatus::tryFrom($status) === null) {
            throw new InvalidArgumentException('ACP user status filter is invalid.');
        }
        if (!in_array($perPage, [25, 50, 100], true)) {
            throw new InvalidArgumentException('ACP user page size is invalid.');
        }
        if ($groupFilter !== null) {
            self::assertStoredIdentifier($groupFilter);
        }
        if ($roleFilter !== null) {
            self::assertStoredIdentifier($roleFilter);
        }

        $parameters = [];
        $conditions = [];
        if ($search !== '') {
            // Treat user input literally. Without an explicit escape character,
            // percent and underscore in a username/email become LIKE wildcards.
            $needle = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = '(u.username LIKE :username_search ESCAPE \'!\' '
                . 'OR u.email LIKE :email_search ESCAPE \'!\' OR u.user_id = :user_id_search)';
            $parameters['username_search'] = $needle;
            $parameters['email_search'] = $needle;
            $parameters['user_id_search'] = $search;
        }
        if ($status !== 'all') {
            $conditions[] = 'u.status = :status_filter';
            $parameters['status_filter'] = $status;
        }
        if ($groupFilter !== null) {
            $conditions[] = '(EXISTS (SELECT 1 FROM forwext_user_primary_groups pg '
                . 'WHERE pg.user_id=u.user_id AND pg.group_id=:primary_group_filter) '
                . 'OR EXISTS (SELECT 1 FROM forwext_user_secondary_groups sg '
                . 'WHERE sg.user_id=u.user_id AND sg.group_id=:secondary_group_filter))';
            $parameters['primary_group_filter'] = $groupFilter;
            $parameters['secondary_group_filter'] = $groupFilter;
        }
        if ($roleFilter !== null) {
            $conditions[] = 'EXISTS (SELECT 1 FROM forwext_user_role_assignments ra '
                . 'WHERE ra.user_id=u.user_id AND ra.role_id=:role_filter)';
            $parameters['role_filter'] = $roleFilter;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        $total = max(0, (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_users u' . $where,
            $parameters,
        )));
        $pageCount = max(1, intdiv(max(0, $total - 1), $perPage) + 1);
        $page = min($page, $pageCount);
        $offset = ($page - 1) * $perPage;

        // Only integer-derived LIMIT/OFFSET enter SQL; arbitrary query strings are
        // bound separately. Stable ID ordering prevents duplicates on tied timestamps.
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT u.user_id,u.username,u.email,u.status,u.locale,u.timezone,u.created_at_utc,u.updated_at_utc,'
            . '(SELECT g.name FROM forwext_user_primary_groups pg '
            . 'INNER JOIN forwext_user_groups g ON g.group_id=pg.group_id '
            . 'WHERE pg.user_id=u.user_id LIMIT 1) AS primary_group_name,'
            . '(SELECT GROUP_CONCAT(r.name ORDER BY r.priority DESC,r.name SEPARATOR \' · \') '
            . 'FROM forwext_user_role_assignments ra '
            . 'INNER JOIN forwext_roles r ON r.role_id=ra.role_id WHERE ra.user_id=u.user_id) AS role_names '
            . 'FROM forwext_users u' . $where
            . ' ORDER BY u.updated_at_utc DESC,u.user_id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $parameters,
        ));

        $selectedUserId = self::selectedUserId($selectedUserId, $rows);
        $selected = $selectedUserId === null ? null : $this->users->find($selectedUserId);
        if ($selectedUserId !== null && $selected === null) {
            throw new InvalidArgumentException('ACP user was not found.');
        }

        return [
            'users'=>$rows,
            'selected'=>$selected,
            'selected_history'=>$selected === null ? [] : $this->users->history($selected->id(), 50),
            'access'=>$selected === null ? ['primary'=>null,'secondary'=>[],'roles'=>[]]
                : $this->directAccess($selected->id()),
            'search'=>$search,
            'page'=>$page,
            'per_page'=>$perPage,
            'page_count'=>$pageCount,
            'total'=>$total,
            'status_filter'=>$status,
            'group_filter'=>$groupFilter,
            'role_filter'=>$roleFilter,
        ];
    }

    /**
     * @return array{
     *   groups:list<array<string,mixed>>,
     *   roles:list<array<string,mixed>>,
     *   permissions:list<array<string,mixed>>,
     *   nodes:list<array<string,mixed>>,
     *   users:list<array<string,mixed>>,
     *   selected_group:?array<string,mixed>,
     *   selected_role:?array<string,mixed>,
     *   selected_appearance:?RoleAppearance,
     *   scope_node_id:?string,
     *   selected_node_rules:array<string,array{effect:string,numeric_limit:?int}>,
     *   analysis:?PermissionAnalysis
     * }
     */
    public function accessSnapshot(
        EntityId $actor,
        ?string $selectedGroupId,
        ?string $selectedRoleId,
        ?EntityId $analyzeUserId,
        string $permissionKey,
        ?EntityId $nodeId,
        ?EntityId $scopeNodeId = null,
    ): array {
        $this->requirePermissionRuleManagement($actor);

        $groups = $this->database->fetchAll(new CompiledQuery(
            'SELECT g.group_id,g.group_key,g.name,g.is_system,g.sort_order,'
            . '(SELECT COUNT(*) FROM forwext_user_primary_groups pg WHERE pg.group_id=g.group_id) AS primary_members,'
            . '(SELECT COUNT(*) FROM forwext_user_secondary_groups sg WHERE sg.group_id=g.group_id) AS secondary_members '
            . 'FROM forwext_user_groups g ORDER BY g.sort_order,g.name,g.group_id',
        ));
        $roles = $this->database->fetchAll(new CompiledQuery(
            'SELECT r.role_id,r.role_key,r.name,r.kind,r.is_protected,r.priority,'
            . '(SELECT COUNT(*) FROM forwext_user_role_assignments ra WHERE ra.role_id=r.role_id) AS direct_members '
            . 'FROM forwext_roles r ORDER BY r.priority DESC,r.name,r.role_id',
        ));
        $permissions = $this->database->fetchAll(new CompiledQuery(
            'SELECT permission_key,value_type,description FROM forwext_permissions ORDER BY permission_key LIMIT 1000',
        ));
        $selectedRules = [];
        $ruleSubjectType = null;
        $ruleSubjectId = null;
        if ($selectedGroupId !== null && $selectedGroupId !== '') {
            $ruleSubjectType = 'group';
            $ruleSubjectId = $selectedGroupId;
        } elseif ($selectedRoleId !== null && $selectedRoleId !== '') {
            $ruleSubjectType = 'role';
            $ruleSubjectId = $selectedRoleId;
        }
        if ($ruleSubjectType !== null && $ruleSubjectId !== null) {
            foreach ($this->database->fetchAll(new CompiledQuery(
                'SELECT permission_key,effect,numeric_limit FROM forwext_permission_global_rules '
                . 'WHERE subject_type=:subject_type AND subject_id=:subject_id',
                ['subject_type'=>$ruleSubjectType,'subject_id'=>$ruleSubjectId],
            )) as $rule) {
                $selectedRules[(string) $rule['permission_key']] = [
                    'effect'=>(string) $rule['effect'],
                    'numeric_limit'=>$rule['numeric_limit'],
                ];
            }
        }
        $nodes = $this->database->fetchAll(new CompiledQuery(
            'SELECT node_id,title,node_type FROM forwext_nodes ORDER BY sort_order,title,node_id',
        ));
        $selectedNodeRules = [];
        if ($scopeNodeId !== null && $ruleSubjectType !== null && $ruleSubjectId !== null) {
            $scopeNode = $this->nodes->find($scopeNodeId);
            if ($scopeNode === null || $scopeNode->type() !== ForumNodeType::Forum) {
                throw new InvalidArgumentException('Permission scope forum was not found.');
            }
            foreach ($this->database->fetchAll(new CompiledQuery(
                'SELECT permission_key,effect,numeric_limit FROM forwext_permission_node_rules '
                . 'WHERE node_id=:node_id AND subject_type=:subject_type AND subject_id=:subject_id',
                ['node_id'=>$scopeNodeId->value(),'subject_type'=>$ruleSubjectType,'subject_id'=>$ruleSubjectId],
            )) as $rule) {
                $selectedNodeRules[(string) $rule['permission_key']] = [
                    'effect'=>(string) $rule['effect'],
                    'numeric_limit'=>$rule['numeric_limit'] === null ? null : (int) $rule['numeric_limit'],
                ];
            }
        }
        $users = $this->database->fetchAll(new CompiledQuery(
            'SELECT user_id,username,status FROM forwext_users ORDER BY updated_at_utc DESC,user_id DESC LIMIT 200',
        ));

        $selectedGroup = null;
        if ($selectedGroupId !== null && $selectedGroupId !== '') {
            self::assertStoredIdentifier($selectedGroupId);
            foreach ($groups as $group) {
                if ((string) $group['group_id'] === $selectedGroupId) {
                    $selectedGroup = $group;
                    break;
                }
            }
            if ($selectedGroup === null) {
                throw new InvalidArgumentException('ACP group was not found.');
            }
        }

        $selectedRole = null;
        $selectedAppearance = null;
        if ($selectedRoleId !== null && $selectedRoleId !== '') {
            self::assertStoredIdentifier($selectedRoleId);
            foreach ($roles as $role) {
                if ((string) $role['role_id'] === $selectedRoleId) {
                    $selectedRole = $role;
                    $selectedAppearance = $this->roleAppearances->find(EntityId::fromString($selectedRoleId));
                    break;
                }
            }
            if ($selectedRole === null) {
                throw new InvalidArgumentException('ACP role was not found.');
            }
        }

        $analysis = null;
        $permissionKey = trim($permissionKey);
        if ($permissionKey !== '') {
            if ($analyzeUserId === null) {
                throw new InvalidArgumentException('Permission analysis requires a user.');
            }
            if ($this->users->find($analyzeUserId) === null) {
                throw new InvalidArgumentException('Permission analysis user was not found.');
            }
            if ($nodeId !== null && $this->nodes->find($nodeId) === null) {
                throw new InvalidArgumentException('Permission analysis node was not found.');
            }
            $assignment = $this->assignments->find($analyzeUserId);
            if ($assignment === null) {
                throw new InvalidArgumentException('Permission analysis assignment was not found.');
            }
            $analysis = $this->permissionAnalyzer->analyze(
                PermissionKey::fromString($permissionKey),
                $assignment,
                $nodeId,
            );
        }

        return [
            'groups'=>$groups,
            'roles'=>$roles,
            'permissions'=>$permissions,
            'nodes'=>$nodes,
            'users'=>$users,
            'selected_group'=>$selectedGroup,
            'selected_role'=>$selectedRole,
            'selected_appearance'=>$selectedAppearance,
            'selected_rule_subject_type'=>$ruleSubjectType,
            'selected_rule_subject_id'=>$ruleSubjectId,
            'selected_rules'=>$selectedRules,
            'scope_node_id'=>$scopeNodeId?->value(),
            'selected_node_rules'=>$selectedNodeRules,
            'can_manage_permission_rules'=>$this->allows($actor, self::MANAGE_PERMISSION_RULES),
            'can_manage_users'=>$this->allows($actor, self::MANAGE_USERS),
            'analysis'=>$analysis,
            'analyze_user_id'=>$analyzeUserId?->value(),
            'permission_key'=>$permissionKey,
            'node_id'=>$nodeId?->value(),
        ];
    }

    /** @return array{groups:list<array<string,mixed>>,roles:list<array<string,mixed>>} */
    public function userAssignmentOptions(EntityId $actor): array
    {
        $this->requirePermission($actor, self::MANAGE_USERS);
        return [
            'can_manage_access'=>$this->allows($actor, self::MANAGE_PERMISSION_RULES),
            'groups'=>$this->database->fetchAll(new CompiledQuery(
                'SELECT group_id,group_key,name,is_system,sort_order FROM forwext_user_groups ORDER BY sort_order,name,group_id',
            )),
            'roles'=>$this->database->fetchAll(new CompiledQuery(
                'SELECT role_id,role_key,name,kind,is_protected,priority FROM forwext_roles ORDER BY priority DESC,name,role_id',
            )),
        ];
    }

    /**
     * @return array{
     *   nodes:list<ForumNode>,
     *   selected:?ForumNode,
     *   stats:array<string,array{threads:int,posts:int}>,
     *   totals:array{threads:int,posts:int,thread_pending:int,post_pending:int,deleted_threads:int,deleted_posts:int}
     * }
     */
    public function forumsSnapshot(EntityId $actor, ?EntityId $selectedNodeId): array
    {
        $this->requirePermission($actor, self::MANAGE_FORUMS);
        $nodes = $this->nodes->all();
        $selected = $selectedNodeId === null ? null : $this->nodes->find($selectedNodeId);
        if ($selectedNodeId !== null && $selected === null) {
            throw new InvalidArgumentException('ACP forum node was not found.');
        }

        $stats = [];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT t.forum_node_id,COUNT(DISTINCT t.thread_id) AS threads,COUNT(p.post_id) AS posts '
            . 'FROM forwext_threads t LEFT JOIN forwext_posts p ON p.thread_id=t.thread_id '
            . 'GROUP BY t.forum_node_id',
        )) as $row) {
            $stats[(string) $row['forum_node_id']] = [
                'threads'=>(int) $row['threads'],
                'posts'=>(int) $row['posts'],
            ];
        }

        return [
            'nodes'=>$nodes,
            'selected'=>$selected,
            'stats'=>$stats,
            'totals'=>$this->contentTotals(),
            'can_view_content'=>$this->allows($actor, self::VIEW_CONTENT),
        ];
    }

    /**
     * @return array{
     *   totals:array{threads:int,posts:int,thread_pending:int,post_pending:int,deleted_threads:int,deleted_posts:int},
     *   capabilities:array<string,bool>,
     *   moderation:array<string,int>,
     *   audit:list<AuditEvent>,
     *   audit_actor_names:array<string,string>
     * }
     */
    public function contentSnapshot(EntityId $actor): array
    {
        $this->requirePermission($actor, self::VIEW_CONTENT);
        return $this->operationsSnapshotData($actor);
    }

    /** @return array<string,mixed> */
    public function moderationSnapshot(EntityId $actor): array
    {
        $this->requirePermission($actor, self::VIEW_MODERATION);
        return $this->operationsSnapshotData($actor);
    }

    /** @return array<string,mixed> */
    private function operationsSnapshotData(EntityId $actor): array
    {
        $capabilities = [
            'moderation'=>$this->allows($actor, 'moderation.access'),
            'reports'=>$this->allows($actor, 'moderation.access'),
            'discipline'=>$this->allows($actor, 'moderation.discipline.view'),
            'ban'=>$this->allows($actor, 'moderation.ban.manage'),
            'audit'=>$this->allows($actor, 'audit.view'),
            'content_manager'=>$this->allows($actor, 'content_manager.access'),
        ];

        $moderation = [
            'reports'=>0,
            'tasks'=>0,
            'active_bans'=>0,
            'active_warnings'=>0,
        ];
        if ($capabilities['moderation']) {
            $moderation['reports'] = $this->count(
                "SELECT COUNT(*) FROM forwext_report_groups WHERE status IN ('open','in_review')",
            );
            $moderation['tasks'] = $this->count(
                "SELECT COUNT(*) FROM forwext_moderation_tasks WHERE status IN ('open','in_progress')",
            );
        }
        if ($capabilities['discipline']) {
            $moderation['active_bans'] = $this->count(
                "SELECT COUNT(*) FROM forwext_discipline_actions WHERE action_type IN ('ban','suspension') "
                . "AND revoked_at_utc IS NULL AND starts_at_utc<=UTC_TIMESTAMP(6) "
                . "AND (expires_at_utc IS NULL OR expires_at_utc>UTC_TIMESTAMP(6))",
            );
            $moderation['active_warnings'] = $this->count(
                "SELECT COUNT(*) FROM forwext_discipline_actions WHERE action_type='warning' "
                . "AND revoked_at_utc IS NULL AND starts_at_utc<=UTC_TIMESTAMP(6) "
                . "AND (expires_at_utc IS NULL OR expires_at_utc>UTC_TIMESTAMP(6))",
            );
        }

        $audit = [];
        if ($capabilities['audit']) {
            $audit = (new CoreAuditService(
                new DatabaseAuditEventStore($this->database),
                new PermissionGate($this->authorizer, $actor),
            ))->recent(50);
        }

        $auditActorNames = [];
        foreach ($audit as $event) {
            $actorId = $event->actorUserId->value();
            if (array_key_exists($actorId, $auditActorNames)) {
                continue;
            }
            $auditActor = $this->users->find($event->actorUserId);
            $auditActorNames[$actorId] = $auditActor?->username()->display() ?? 'Hesabı kaldırılmış';
        }

        return [
            'totals'=>$this->contentTotals(),
            'can_manage_forums'=>$this->allows($actor, self::MANAGE_FORUMS),
            'capabilities'=>$capabilities,
            'moderation'=>$moderation,
            'audit'=>$audit,
            'audit_actor_names'=>$auditActorNames,
        ];
    }

    /**
     * @param list<string> $secondaryGroupIds
     * @param list<string> $roleIds
     */
    public function replaceUserAccess(
        EntityId $actor,
        EntityId $userId,
        ?string $primaryGroupId,
        array $secondaryGroupIds,
        array $roleIds,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $this->requirePermission($actor, self::MANAGE_USERS);
        if ($actor->equals($userId)) {
            throw new InvalidArgumentException('Administrators cannot rewrite their own access assignment from this surface.');
        }
        if ($this->users->find($userId) === null) {
            throw new InvalidArgumentException('ACP access target user was not found.');
        }

        $primaryGroupId = $primaryGroupId === null || $primaryGroupId === '' ? null : $primaryGroupId;
        if ($primaryGroupId !== null) {
            $this->requireExisting('forwext_user_groups', 'group_id', $primaryGroupId);
            $this->ensureDelegatedAssignmentDoesNotEscalate($actor, 'group', $primaryGroupId);
        }
        $secondaryGroupIds = self::storedIdentifiers($secondaryGroupIds, 100);
        $roleIds = self::storedIdentifiers($roleIds, 100);
        foreach ($secondaryGroupIds as $groupId) {
            $this->requireExisting('forwext_user_groups', 'group_id', $groupId);
            $this->ensureDelegatedAssignmentDoesNotEscalate($actor, 'group', $groupId);
            if ($primaryGroupId !== null && hash_equals($primaryGroupId, $groupId)) {
                throw new InvalidArgumentException('Primary group cannot also be secondary.');
            }
        }
        foreach ($roleIds as $roleId) {
            $this->requireExisting('forwext_roles', 'role_id', $roleId);
            $role = $this->database->fetchOne(new CompiledQuery(
                'SELECT role_key,is_protected FROM forwext_roles WHERE role_id=:role_id',
                ['role_id'=>$roleId],
            ));
            if ($role === null) {
                throw new InvalidArgumentException('ACP access role was not found.');
            }
            if ((bool) $role['is_protected']) {
                throw new PermissionDeniedException(\Forwext\Core\Domain\Access\Permission\PermissionDecision::deny(
                    'protected_role_assignment_forbidden',
                ));
            }
            $this->ensureDelegatedAssignmentDoesNotEscalate($actor, 'role', $roleId);
        }
        if ($primaryGroupId === null && $secondaryGroupIds !== []) {
            throw new InvalidArgumentException('Secondary groups require a primary group.');
        }

        $before = $this->directAccess($userId);
        $after = ['primary'=>$primaryGroupId,'secondary'=>$secondaryGroupIds,'roles'=>$roleIds];
        $event = $this->event(
            $actor,
            'acp.user_access.replace',
            'user.access',
            $userId->value(),
            $before,
            $after,
            $requestId,
            $at,
        );

        $this->audit->mutate($event, function () use ($actor, $userId, $primaryGroupId, $secondaryGroupIds, $roleIds): void {
            $oldStaffRoles = $this->database->fetchAll(new CompiledQuery(
                "SELECT r.role_id,r.role_key FROM forwext_user_role_assignments a "
                . "INNER JOIN forwext_roles r ON r.role_id=a.role_id WHERE a.user_id=:user_id AND r.kind='staff'",
                ['user_id'=>$userId->value()],
            ));
            $oldRoleIds = array_fill_keys(array_map(static fn(array $row): string => (string)$row['role_id'], $oldStaffRoles), true);
            $newRoleIds = array_fill_keys($roleIds, true);
            foreach ($oldStaffRoles as $oldRole) {
                $oldId = (string)$oldRole['role_id'];
                if (isset($newRoleIds[$oldId])) { continue; }
                $this->database->execute(new CompiledQuery(
                    'UPDATE forwext_staff_role_history SET ended_at_utc=UTC_TIMESTAMP(6) '
                    . 'WHERE user_id=:user_id AND role_key=:role_key AND ended_at_utc IS NULL',
                    ['user_id'=>$userId->value(),'role_key'=>(string)$oldRole['role_key']],
                ));
            }
            $this->database->execute(new CompiledQuery(
                'DELETE FROM forwext_user_secondary_groups WHERE user_id=:user_id',
                ['user_id'=>$userId->value()],
            ));
            $this->database->execute(new CompiledQuery(
                'DELETE FROM forwext_user_role_assignments WHERE user_id=:user_id',
                ['user_id'=>$userId->value()],
            ));

            if ($primaryGroupId === null) {
                $this->database->execute(new CompiledQuery(
                    'DELETE FROM forwext_user_primary_groups WHERE user_id=:user_id',
                    ['user_id'=>$userId->value()],
                ));
            } else {
                $this->database->execute(new CompiledQuery(
                    'INSERT INTO forwext_user_primary_groups (user_id,group_id,assigned_at_utc) '
                    . 'VALUES (:user_id,:group_id,UTC_TIMESTAMP(6)) '
                    . 'ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),assigned_at_utc=VALUES(assigned_at_utc)',
                    ['user_id'=>$userId->value(),'group_id'=>$primaryGroupId],
                ));
            }

            foreach ($secondaryGroupIds as $groupId) {
                $this->database->execute(new CompiledQuery(
                    'INSERT INTO forwext_user_secondary_groups (user_id,group_id,assigned_at_utc) '
                    . 'VALUES (:user_id,:group_id,UTC_TIMESTAMP(6))',
                    ['user_id'=>$userId->value(),'group_id'=>$groupId],
                ));
            }
            foreach ($roleIds as $roleId) {
                $this->database->execute(new CompiledQuery(
                    'INSERT INTO forwext_user_role_assignments (user_id,role_id,assigned_at_utc) '
                    . 'VALUES (:user_id,:role_id,UTC_TIMESTAMP(6))',
                    ['user_id'=>$userId->value(),'role_id'=>$roleId],
                ));
                if (isset($oldRoleIds[$roleId])) { continue; }
                $this->database->execute(new CompiledQuery(
                    "INSERT INTO forwext_staff_role_history(history_id,user_id,team_key,role_key,started_at_utc,ended_at_utc,assigned_by_user_id,created_at_utc) "
                    . "SELECT :history_id,a.user_id,CASE "
                    . "WHEN r.role_key LIKE 'moderator%' OR r.role_key IN ('mod_intern','section_moderator') THEN 'moderation' "
                    . "WHEN r.role_key LIKE 'support_%' OR r.role_key='support_officer' THEN 'support' "
                    . "WHEN r.role_key LIKE 'writer%' OR r.role_key='writer' THEN 'writing' "
                    . "WHEN r.role_key IN ('developer','lead_developer') THEN 'development' "
                    . "WHEN r.role_key='auditor' THEN 'oversight' ELSE 'management' END,r.role_key,a.assigned_at_utc,NULL,:actor,UTC_TIMESTAMP(6) "
                    . "FROM forwext_user_role_assignments a INNER JOIN forwext_roles r ON r.role_id=a.role_id "
                    . "WHERE a.user_id=:user_id AND a.role_id=:role_id AND r.kind='staff'",
                    ['history_id'=>bin2hex(random_bytes(16)),'actor'=>$actor->value(),'user_id'=>$userId->value(),'role_id'=>$roleId],
                ));
            }
        });
        try {
            $this->discordRoleSync?->synchronize($userId);
        } catch (\Throwable $failure) {
            error_log('Forwext Discord role synchronization after access update failed (' . $failure::class . ').');
        }
    }

    public function changeUserStatus(
        EntityId $actor,
        EntityId $userId,
        UserStatus $status,
        string $reason,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $this->requirePermission($actor, self::MANAGE_USERS);
        if ($actor->equals($userId)) {
            throw new InvalidArgumentException('Administrators cannot change their own account state from this surface.');
        }
        if (in_array($status, [UserStatus::Suspended, UserStatus::Banned], true)) {
            throw new InvalidArgumentException('Suspensions and bans must use the moderation discipline workflow.');
        }

        $user = $this->users->find($userId)
            ?? throw new InvalidArgumentException('ACP user was not found.');
        if ($user->status()->isModerationRestricted()) {
            throw new InvalidArgumentException('Moderation-restricted account state must be changed through Discipline revoke/ban workflow.');
        }
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 120) {
            throw new InvalidArgumentException('ACP account-state reason must contain 1-120 bytes.');
        }

        $before = ['status'=>$user->status()->value];
        if (!$user->changeStatus($status, $at, actorId:$actor, reasonCode:'acp.' . self::reasonKey($reason))) {
            return;
        }
        $after = ['status'=>$user->status()->value];

        $this->audit->mutate(
            $this->event(
                $actor,
                'acp.user_status.change',
                'user.account',
                $userId->value(),
                $before,
                $after,
                $requestId,
                $at,
            ),
            function () use ($user, $status, $userId, $at): mixed {
                $this->users->save($user);
                if ($status === UserStatus::Active) {
                    $this->registrationAccess->transitionTemplate($userId, 'new_user', 'verified', $at);
                }
                return null;
            },
        );
    }

    public function saveGroup(
        EntityId $actor,
        ?string $groupId,
        string $key,
        string $name,
        int $sortOrder,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): string {
        $this->requirePermissionRuleManagement($actor);
        $identifier = AccessIdentifier::fromString($key);
        $groupId = $groupId === null || $groupId === ''
            ? bin2hex(random_bytes(16))
            : self::storedIdentifier($groupId);
        $existing = $this->database->fetchOne(new CompiledQuery(
            'SELECT group_id,group_key,name,is_system,sort_order FROM forwext_user_groups WHERE group_id=:id',
            ['id'=>$groupId],
        ));
        $group = new UserGroup(
            EntityId::fromString($groupId),
            $existing !== null && (bool) $existing['is_system']
                ? AccessIdentifier::fromString((string) $existing['group_key'])
                : $identifier,
            $name,
            $existing !== null && (bool) $existing['is_system'],
            $sortOrder,
        );

        $after = self::groupSnapshot($group);
        $event = $this->event(
            $actor,
            $existing === null ? 'acp.group.create' : 'acp.group.update',
            'access.group',
            $groupId,
            $existing ?? [],
            $after,
            $requestId,
            $at,
        );
        $this->audit->mutate($event, function () use ($group): void {
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_user_groups '
                . '(group_id,group_key,name,is_system,sort_order,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:key,:name,:system,:sort_order,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
                . 'ON DUPLICATE KEY UPDATE group_key=VALUES(group_key),name=VALUES(name),'
                . 'sort_order=VALUES(sort_order),updated_at_utc=VALUES(updated_at_utc)',
                [
                    'id'=>$group->id()->value(),
                    'key'=>$group->key()->value(),
                    'name'=>$group->name(),
                    'system'=>$group->isSystem(),
                    'sort_order'=>$group->sortOrder(),
                ],
            ));
        });

        return $groupId;
    }

    public function saveRole(
        EntityId $actor,
        ?string $roleId,
        string $key,
        string $name,
        RoleKind $kind,
        int $priority,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): string {
        $this->requirePermissionRuleManagement($actor);
        $identifier = AccessIdentifier::fromString($key);
        $roleId = $roleId === null || $roleId === ''
            ? bin2hex(random_bytes(16))
            : self::storedIdentifier($roleId);
        $existing = $this->database->fetchOne(new CompiledQuery(
            'SELECT role_id,role_key,name,kind,is_protected,priority FROM forwext_roles WHERE role_id=:id',
            ['id'=>$roleId],
        ));

        $protected = $existing !== null && (bool) $existing['is_protected'];
        $effectiveKind = $protected ? RoleKind::from((string) $existing['kind']) : $kind;
        $effectiveKey = $protected
            ? AccessIdentifier::fromString((string) $existing['role_key'])
            : $identifier;
        if ($existing === null && $kind === RoleKind::System) {
            throw new InvalidArgumentException('System roles cannot be created from ACP.');
        }

        $role = new Role(
            EntityId::fromString($roleId),
            $effectiveKey,
            $name,
            $effectiveKind,
            $protected,
            $priority,
        );

        $event = $this->event(
            $actor,
            $existing === null ? 'acp.role.create' : 'acp.role.update',
            'access.role',
            $roleId,
            $existing ?? [],
            self::roleSnapshot($role),
            $requestId,
            $at,
        );
        $this->audit->mutate($event, function () use ($role): void {
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_roles '
                . '(role_id,role_key,name,kind,is_protected,priority,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:key,:name,:kind,:protected,:priority,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
                . 'ON DUPLICATE KEY UPDATE role_key=VALUES(role_key),name=VALUES(name),'
                . 'kind=VALUES(kind),priority=VALUES(priority),updated_at_utc=VALUES(updated_at_utc)',
                [
                    'id'=>$role->id()->value(),
                    'key'=>$role->key()->value(),
                    'name'=>$role->name(),
                    'kind'=>$role->kind()->value,
                    'protected'=>$role->isProtected(),
                    'priority'=>$role->priority(),
                ],
            ));
        });

        return $roleId;
    }

    /** @param array<string,array{effect:string,numeric_limit:?int}> $rules */
    public function saveRoleWithAccessRules(
        EntityId $actor,
        ?string $roleId,
        string $key,
        string $name,
        RoleKind $kind,
        int $priority,
        array $rules,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
        ?EntityId $nodeId = null,
        array $nodeRules = [],
    ): string {
        return $this->database->transaction(function () use (
            $actor, $roleId, $key, $name, $kind, $priority, $rules, $requestId, $at, $nodeId, $nodeRules,
        ): string {
            if ($nodeRules !== [] && $nodeId === null) {
                throw new InvalidArgumentException('Forum başlangıç izinleri için bir forum seçilmelidir.');
            }
            $savedRoleId = $this->saveRole($actor, $roleId, $key, $name, $kind, $priority, $requestId, $at);
            if ($rules !== []) {
                $this->saveAccessRules($actor, 'role', $savedRoleId, $rules, $requestId, $at);
            }
            if ($nodeRules !== [] && $nodeId !== null) {
                $this->saveAccessRules($actor, 'role', $savedRoleId, $nodeRules, $requestId, $at, $nodeId);
            }
            return $savedRoleId;
        });
    }

    public function saveRoleAppearance(
        EntityId $actor,
        RoleAppearance $appearance,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $this->requirePermissionRuleManagement($actor);
        $this->requireExisting('forwext_roles', 'role_id', $appearance->roleId()->value());
        $before = $this->roleAppearances->find($appearance->roleId());
        $this->audit->mutate(
            $this->event(
                $actor,
                'acp.role_appearance.save',
                'access.role_appearance',
                $appearance->roleId()->value(),
                $before === null ? [] : self::appearanceSnapshot($before),
                self::appearanceSnapshot($appearance),
                $requestId,
                $at,
            ),
            fn (): mixed => $this->roleAppearances->save($appearance),
        );
    }

    /** @param array<string,array{effect:string,numeric_limit:?int}> $rules */
    public function saveAccessRules(
        EntityId $actor,
        string $subjectType,
        string $subjectId,
        array $rules,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
        ?EntityId $nodeId = null,
    ): void {
        $this->requirePermissionRuleManagement($actor);
        if (!in_array($subjectType, ['group', 'role'], true)) {
            throw new InvalidArgumentException('Permission rules can only target a group or role.');
        }
        $subjectId = self::storedIdentifier($subjectId);
        $scopeNode = $nodeId === null ? null : $this->nodes->find($nodeId);
        if ($nodeId !== null && ($scopeNode === null || $scopeNode->type() !== ForumNodeType::Forum)) {
            throw new InvalidArgumentException('Permission scope forum was not found.');
        }
        $table = $subjectType === 'group' ? 'forwext_user_groups' : 'forwext_roles';
        $column = $subjectType === 'group' ? 'group_id' : 'role_id';
        $this->requireExisting($table, $column, $subjectId);
        $protectedAdministratorRole = false;
        if ($subjectType === 'role') {
            $role = $this->database->fetchOne(new CompiledQuery(
                'SELECT role_key,is_protected FROM forwext_roles WHERE role_id=:role_id',
                ['role_id'=>$subjectId],
            ));
            $protectedAdministratorRole = $role !== null
                && (bool) $role['is_protected']
                && (string) $role['role_key'] === 'administrator';
        }
        if (count($rules) > 1000) {
            throw new InvalidArgumentException('Permission rule batch is too large.');
        }

        $catalog = [];
        foreach (\Forwext\Core\Domain\Access\Permission\FirstPartyPermissionCatalog::entries() as $entry) {
            $catalog[$entry->key()->value()] = $entry->valueType();
        }
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT permission_key,value_type FROM forwext_permissions',
        )) as $entry) {
            $key = (string) $entry['permission_key'];
            if (!array_key_exists($key, $catalog)) {
                $catalog[$key] = PermissionValueType::tryFrom((string) $entry['value_type'])
                    ?? throw new InvalidArgumentException('Unknown permission value type.');
            }
        }

        $normalized = [];
        foreach ($rules as $key => $rule) {
            if (!is_string($key) || !isset($catalog[$key]) || !is_array($rule)
                || !is_string($rule['effect'] ?? null)
            ) {
                throw new InvalidArgumentException('Permission rule payload is invalid.');
            }
            $effect = PermissionEffect::from($rule['effect']);
            if ($nodeId !== null && !str_starts_with($key, 'forum.')) {
                throw new InvalidArgumentException('Forum-scoped rules can only target forum permissions.');
            }
            $limit = $rule['numeric_limit'] ?? null;
            $protectedAcpPermissions = [
                'acp.access', 'acp.manage', self::MANAGE_PERMISSION_RULES,
                self::MANAGE_USERS, self::MANAGE_FORUMS, self::VIEW_CONTENT,
                self::VIEW_MODERATION, 'acp.navigation.manage', 'appearance.theme.manage',
            ];
            if ($protectedAdministratorRole
                && in_array($key, $protectedAcpPermissions, true)
                && $effect !== PermissionEffect::Allow
            ) {
                throw new InvalidArgumentException('The protected administrator role must retain its core ACP permissions.');
            }
            if ($subjectType === 'group'
                && $effect === PermissionEffect::Deny
                && $this->groupContainsProtectedAdministrator($subjectId)
                && in_array($key, $protectedAcpPermissions, true)
            ) {
                throw new InvalidArgumentException('This group contains a protected administrator; its core ACP permissions cannot be denied.');
            }
            if ($effect === PermissionEffect::Allow && !$this->allows($actor, $key, $nodeId)) {
                throw new PermissionDeniedException(\Forwext\Core\Domain\Access\Permission\PermissionDecision::deny(
                    'cannot_grant_permission_not_held',
                ));
            }
            if ($catalog[$key] === PermissionValueType::Flag && $limit !== null) {
                throw new InvalidArgumentException('Flag permissions cannot have a numeric limit.');
            }
            if ($catalog[$key] === PermissionValueType::Numeric && $effect !== PermissionEffect::Inherit
                && (!is_int($limit) || $limit < 0 || $limit > 2147483647)
            ) {
                throw new InvalidArgumentException('Numeric permission limit is invalid.');
            }
            if ($catalog[$key] === PermissionValueType::Numeric && $effect === PermissionEffect::Inherit) {
                $limit = null;
            }
            $normalized[$key] = ['effect'=>$effect, 'numeric_limit'=>$limit];
        }

        $ruleTable = $nodeId === null ? 'forwext_permission_global_rules' : 'forwext_permission_node_rules';
        $scopeWhere = $nodeId === null ? '' : ' AND node_id=:node_id';
        $scopeParameters = ['subject_type'=>$subjectType,'subject_id'=>$subjectId];
        if ($nodeId !== null) {
            $scopeParameters['node_id'] = $nodeId->value();
        }
        $before = [];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT permission_key,effect,numeric_limit FROM ' . $ruleTable . ' '
            . 'WHERE subject_type=:subject_type AND subject_id=:subject_id' . $scopeWhere,
            $scopeParameters,
        )) as $row) {
            $before[(string) $row['permission_key']] = [
                'effect'=>(string) $row['effect'],
                'numeric_limit'=>$row['numeric_limit'] === null ? null : (int) $row['numeric_limit'],
            ];
        }
        $after = [];
        foreach ($normalized as $key => $rule) {
            if ($rule['effect'] !== PermissionEffect::Inherit) {
                $after[$key] = ['effect'=>$rule['effect']->value, 'numeric_limit'=>$rule['numeric_limit']];
            }
        }

        $this->audit->mutate(
            $this->event(
                $actor,
                $nodeId === null ? 'acp.permission_rules.save' : 'acp.permission_node_rules.save',
                $nodeId === null ? 'access.' . $subjectType : 'access.' . $subjectType . '.forum',
                $subjectId,
                $before, $after, $requestId, $at, $nodeId),
            function () use ($subjectType, $subjectId, $normalized, $nodeId, $ruleTable, $scopeWhere, $scopeParameters): void {
                foreach ($normalized as $key => $rule) {
                    if ($rule['effect'] === PermissionEffect::Inherit) {
                        $this->database->execute(new CompiledQuery(
                            'DELETE FROM ' . $ruleTable . ' '
                            . 'WHERE subject_type=:subject_type AND subject_id=:subject_id AND permission_key=:permission_key' . $scopeWhere,
                            $scopeParameters + ['permission_key'=>$key],
                        ));
                        continue;
                    }
                    $columns = 'subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc';
                    $values = ':subject_type,:subject_id,:permission_key,:effect,:numeric_limit,UTC_TIMESTAMP(6)';
                    if ($nodeId !== null) {
                        $columns = 'node_id,' . $columns;
                        $values = ':node_id,' . $values;
                    }
                    $this->database->execute(new CompiledQuery(
                        'INSERT INTO ' . $ruleTable . ' (' . $columns . ') '
                        . 'VALUES (' . $values . ') '
                        . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),'
                        . 'updated_at_utc=VALUES(updated_at_utc)',
                        $scopeParameters + ['permission_key'=>$key,
                            'effect'=>$rule['effect']->value,'numeric_limit'=>$rule['numeric_limit']],
                    ));
                }
            },
        );
    }

    public function saveForumNode(
        EntityId $actor,
        ForumNode $node,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
    ): void {
        $this->requirePermission($actor, self::MANAGE_FORUMS);
        $before = $this->nodes->find($node->id());
        if ($before !== null && $before->type() !== $node->type()) {
            throw new InvalidArgumentException('Existing forum node type cannot be changed from ACP.');
        }

        $this->audit->mutate(
            $this->event(
                $actor,
                $before === null ? 'acp.forum_node.create' : 'acp.forum_node.update',
                'forum.node',
                $node->id()->value(),
                $before === null ? [] : self::nodeSnapshot($before),
                self::nodeSnapshot($node),
                $requestId,
                $at,
            ),
            fn (): mixed => $this->nodes->save($node),
        );
    }

    /** @return array{primary:?string,secondary:list<string>,roles:list<string>} */
    /** @param list<array<string,mixed>> $rows */
    private static function selectedUserId(?EntityId $requested, array $rows): ?EntityId
    {
        if ($requested !== null) {
            return $requested;
        }

        $firstId = $rows[0]['user_id'] ?? null;
        if (!is_string($firstId) && !is_int($firstId)) {
            return null;
        }

        $firstId = trim((string) $firstId);
        return $firstId === '' ? null : EntityId::fromString($firstId);
    }

    private function directAccess(EntityId $userId): array
    {
        $primary = $this->database->fetchOne(new CompiledQuery(
            'SELECT group_id FROM forwext_user_primary_groups WHERE user_id=:user_id LIMIT 1',
            ['user_id'=>$userId->value()],
        ));
        $secondary = $this->database->fetchAll(new CompiledQuery(
            'SELECT group_id FROM forwext_user_secondary_groups WHERE user_id=:user_id ORDER BY group_id',
            ['user_id'=>$userId->value()],
        ));
        $roles = $this->database->fetchAll(new CompiledQuery(
            'SELECT role_id FROM forwext_user_role_assignments WHERE user_id=:user_id ORDER BY role_id',
            ['user_id'=>$userId->value()],
        ));

        return [
            'primary'=>$primary === null ? null : (string) $primary['group_id'],
            'secondary'=>array_map(static fn (array $row): string => (string) $row['group_id'], $secondary),
            'roles'=>array_map(static fn (array $row): string => (string) $row['role_id'], $roles),
        ];
    }

    /** @return array{threads:int,posts:int,thread_pending:int,post_pending:int,deleted_threads:int,deleted_posts:int} */
    private function contentTotals(): array
    {
        return [
            'threads'=>$this->count('SELECT COUNT(*) FROM forwext_threads'),
            'posts'=>$this->count('SELECT COUNT(*) FROM forwext_posts'),
            'thread_pending'=>$this->count("SELECT COUNT(*) FROM forwext_threads WHERE moderation_state='pending'"),
            'post_pending'=>$this->count("SELECT COUNT(*) FROM forwext_posts WHERE moderation_state='pending'"),
            'deleted_threads'=>$this->count('SELECT COUNT(*) FROM forwext_threads WHERE deleted=1'),
            'deleted_posts'=>$this->count('SELECT COUNT(*) FROM forwext_posts WHERE deleted=1'),
        ];
    }

    private function count(string $sql): int
    {
        return max(0, (int) $this->database->fetchValue(new CompiledQuery($sql)));
    }

    private function requirePermission(EntityId $actor, string $permission): void
    {
        $decision = $this->authorizer->resolve($actor, PermissionKey::fromString($permission));
        if (!$decision->isAllowed()) {
            throw new PermissionDeniedException($decision);
        }
    }

    private function requirePermissionRuleManagement(EntityId $actor): void
    {
        $decision = $this->authorizer->resolve($actor, PermissionKey::fromString(self::MANAGE_PERMISSION_RULES));
        if (!$decision->isAllowed()) {
            throw new PermissionDeniedException($decision);
        }
    }

    private function groupContainsProtectedAdministrator(string $groupId): bool
    {
        $result = $this->database->fetchOne(new CompiledQuery(
            'SELECT g.group_id FROM forwext_user_groups g '
            . 'WHERE g.group_id=:group_id AND ('
            . 'EXISTS (SELECT 1 FROM forwext_user_primary_groups pg '
            . 'INNER JOIN forwext_user_role_assignments ura ON ura.user_id=pg.user_id '
            . 'WHERE pg.group_id=g.group_id AND ura.role_id IN '
            . '(SELECT r.role_id FROM forwext_roles r WHERE r.is_protected=1 AND r.role_key=\'administrator\')) '
            . 'OR EXISTS (SELECT 1 FROM forwext_user_secondary_groups sg '
            . 'INNER JOIN forwext_user_role_assignments ura2 ON ura2.user_id=sg.user_id '
            . 'WHERE sg.group_id=g.group_id AND ura2.role_id IN '
            . '(SELECT r2.role_id FROM forwext_roles r2 WHERE r2.is_protected=1 AND r2.role_key=\'administrator\'))'
            . ') LIMIT 1',
            ['group_id'=>$groupId],
        ));

        return $result !== null;
    }

    private function ensureDelegatedAssignmentDoesNotEscalate(EntityId $actor, string $subjectType, string $subjectId): void
    {
        if ($this->allows($actor, self::MANAGE_PERMISSION_RULES)) {
            return;
        }
        $grants = $this->database->fetchAll(new CompiledQuery(
            'SELECT p.permission_key,p.value_type,r.numeric_limit FROM forwext_permission_global_rules r '
            . 'INNER JOIN forwext_permissions p ON p.permission_key=r.permission_key '
            . 'WHERE r.subject_type=:subject_type AND r.subject_id=:subject_id AND r.effect=\'allow\'',
            ['subject_type'=>$subjectType,'subject_id'=>$subjectId],
        ));
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT p.permission_key,p.value_type,r.numeric_limit,r.node_id FROM forwext_permission_node_rules r '
            . 'INNER JOIN forwext_permissions p ON p.permission_key=r.permission_key '
            . 'WHERE r.subject_type=:subject_type AND r.subject_id=:subject_id AND r.effect=\'allow\'',
            ['subject_type'=>$subjectType,'subject_id'=>$subjectId],
        )) as $rule) {
            $grants[] = $rule;
        }

        foreach ($grants as $rule) {
            $key = (string) $rule['permission_key'];
            $nodeId = isset($rule['node_id']) && $rule['node_id'] !== null
                ? EntityId::fromString((string) $rule['node_id'])
                : null;
            $decision = $this->authorizer->resolve($actor, PermissionKey::fromString($key), $nodeId);
            if (!$decision->isAllowed()) {
                throw new PermissionDeniedException(\Forwext\Core\Domain\Access\Permission\PermissionDecision::deny(
                    'cannot_assign_access_beyond_own_permissions',
                ));
            }
            if ((string) $rule['value_type'] === PermissionValueType::Numeric->value) {
                $grantedLimit = $rule['numeric_limit'] === null ? null : (int) $rule['numeric_limit'];
                if ($grantedLimit === null || $decision->numericLimit() === null || $grantedLimit > $decision->numericLimit()) {
                    throw new PermissionDeniedException(\Forwext\Core\Domain\Access\Permission\PermissionDecision::deny(
                        'cannot_assign_numeric_access_beyond_own_permissions',
                    ));
                }
            }
        }
    }

    private function allows(EntityId $actor, string $permission, ?EntityId $nodeId = null): bool
    {
        return $this->authorizer->allows($actor, PermissionKey::fromString($permission), $nodeId);
    }

    private function requireExisting(string $table, string $column, string $id): void
    {
        if (!in_array($table, ['forwext_user_groups','forwext_roles'], true)
            || !in_array($column, ['group_id','role_id'], true)
        ) {
            throw new InvalidArgumentException('ACP internal lookup is invalid.');
        }
        self::assertStoredIdentifier($id);
        $exists = $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . '=:id',
            ['id'=>$id],
        ));
        if ((int) $exists !== 1) {
            throw new InvalidArgumentException('ACP referenced access object was not found.');
        }
    }

    private function event(
        EntityId $actor,
        string $action,
        string $targetType,
        string $targetId,
        array $before,
        array $after,
        AuditRequestId $requestId,
        DateTimeImmutable $at,
        ?EntityId $forumNodeId = null,
    ): AuditEvent {
        return new AuditEvent(
            AuditEvent::generateId(),
            AuditScope::Administration,
            $actor,
            AuditAction::fromString($action),
            $targetType,
            $targetId,
            $forumNodeId,
            $action,
            $requestId,
            $before,
            $after,
            $at->setTimezone(new DateTimeZone('UTC')),
        );
    }

    /** @return array<string,mixed> */
    private static function groupSnapshot(UserGroup $group): array
    {
        return [
            'key'=>$group->key()->value(),
            'name'=>$group->name(),
            'system'=>$group->isSystem(),
            'sort_order'=>$group->sortOrder(),
        ];
    }

    /** @return array<string,mixed> */
    private static function roleSnapshot(Role $role): array
    {
        return [
            'key'=>$role->key()->value(),
            'name'=>$role->name(),
            'kind'=>$role->kind()->value,
            'protected'=>$role->isProtected(),
            'priority'=>$role->priority(),
        ];
    }

    /** @return array<string,mixed> */
    private static function appearanceSnapshot(RoleAppearance $appearance): array
    {
        return [
            'text_color'=>$appearance->textColor()?->value(),
            'gradient_from'=>$appearance->gradientFrom()?->value(),
            'gradient_to'=>$appearance->gradientTo()?->value(),
            'gradient_angle'=>$appearance->gradientAngle(),
            'icon'=>$appearance->icon()?->value,
            'custom_icon'=>$appearance->customIcon(),
            'banner_text'=>$appearance->bannerText(),
            'banner_color'=>$appearance->bannerColor()?->value(),
            'pattern'=>$appearance->pattern()->value,
            'animation'=>$appearance->animation()->value,
            'show_mobile'=>$appearance->showMobile(),
            'show_profile'=>$appearance->showProfile(),
            'show_posts'=>$appearance->showPosts(),
        ];
    }

    /** @return array<string,mixed> */
    private static function nodeSnapshot(ForumNode $node): array
    {
        $settings = $node->forumSettings();
        return [
            'parent_id'=>$node->parentId()?->value(),
            'type'=>$node->type()->value,
            'title'=>$node->title(),
            'slug'=>$node->slug()->value(),
            'description'=>$node->description(),
            'sort_order'=>$node->sortOrder(),
            'visibility'=>$node->visibility()->value,
            'allow_new_threads'=>$settings?->allowNewThreads(),
            'allow_replies'=>$settings?->allowReplies(),
            'require_thread_approval'=>$settings?->requireThreadApproval(),
            'require_post_approval'=>$settings?->requirePostApproval(),
            'default_thread_sort'=>$settings?->defaultThreadSort()->value,
            'threads_per_page'=>$settings?->threadsPerPage(),
            'page_content'=>$node->pageContent(),
            'link_target'=>$node->linkTarget()?->value(),
            'link_new_window'=>$node->linkNewWindow(),
        ];
    }

    /** @param list<string> $values @return list<string> */
    private static function storedIdentifiers(array $values, int $limit): array
    {
        if (count($values) > $limit) {
            throw new InvalidArgumentException('ACP access assignment contains too many values.');
        }
        $result = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('ACP access assignment value is invalid.');
            }
            $value = self::storedIdentifier($value);
            $result[$value] = $value;
        }

        return array_values($result);
    }

    private static function storedIdentifier(string $value): string
    {
        self::assertStoredIdentifier($value);
        return $value;
    }

    private static function assertStoredIdentifier(string $value): void
    {
        if ($value === '' || strlen($value) > 191
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $value) !== 1
        ) {
            throw new InvalidArgumentException('ACP stored identifier is invalid.');
        }
    }

    private static function reasonKey(string $reason): string
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $reason) ?? '');
        $normalized = trim($normalized, '.');

        return $normalized === '' ? 'account.state' : substr($normalized, 0, 48);
    }
}
