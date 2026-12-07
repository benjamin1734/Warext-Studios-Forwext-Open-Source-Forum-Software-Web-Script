<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Restricts the support team's additional forum access to the help forum node. */
final readonly class ScopeSupportTeamForumPermissions implements Migration
{
    private const SUPPORT_ROLES = [
        'support_intern','support_officer','support_experienced','support_superior',
        'support_super','support_senior','support_inspector','support_chief',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261203103000_scope_support_team_forum_permissions');
    }

    public function owner(): MigrationOwner
    {
        return MigrationOwner::core();
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function isTransactional(): bool
    {
        return true;
    }

    public function up(MigrationContext $context): void
    {
        $roleParameters = [];
        $rolePlaceholders = [];
        foreach (self::SUPPORT_ROLES as $index => $roleKey) {
            $parameter = 'support_role_' . $index;
            $roleParameters[$parameter] = $roleKey;
            $rolePlaceholders[] = ':' . $parameter;
        }

        $context->execute(new CompiledQuery(
            'DELETE p FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN (" . implode(',', $rolePlaceholders) . ') '
            . "AND p.permission_key IN ('forum.view','forum.post.create')",
            $roleParameters,
        ));

        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'group',g.group_id,'support.forum.access','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_user_groups g WHERE g.group_key='staff_support' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=UTC_TIMESTAMP(6)',
        ));

        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_node_rules '
            . '(node_id,subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT n.node_id,'group',g.group_id,p.permission_key,'allow',NULL,UTC_TIMESTAMP(6) "
            . 'FROM forwext_nodes n '
            . "INNER JOIN forwext_user_groups g ON g.group_key='staff_support' "
            . "CROSS JOIN (SELECT 'forum.view' AS permission_key UNION ALL SELECT 'forum.post.create') p "
            . "WHERE n.node_type='forum' AND n.slug='yardim-destek' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=UTC_TIMESTAMP(6)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $roleParameters = [];
        $rolePlaceholders = [];
        foreach (self::SUPPORT_ROLES as $index => $roleKey) {
            $parameter = 'support_role_' . $index;
            $roleParameters[$parameter] = $roleKey;
            $rolePlaceholders[] = ':' . $parameter;
        }
        $globalGrants = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN (" . implode(',', $rolePlaceholders) . ') '
            . "AND p.permission_key IN ('forum.view','forum.post.create') AND p.effect='allow'",
            $roleParameters,
        ));
        $expectedScopedGrants = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*)*2 FROM forwext_nodes n '
            . "INNER JOIN forwext_user_groups g ON g.group_key='staff_support' "
            . "WHERE n.node_type='forum' AND n.slug='yardim-destek'",
        ));
        $actualScopedGrants = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_node_rules r '
            . "INNER JOIN forwext_user_groups g ON g.group_id=r.subject_id AND g.group_key='staff_support' "
            . "INNER JOIN forwext_nodes n ON n.node_id=r.node_id AND n.node_type='forum' AND n.slug='yardim-destek' "
            . "WHERE r.subject_type='group' AND r.permission_key IN ('forum.view','forum.post.create') AND r.effect='allow'",
        ));
        $supportShortcut = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules r '
            . "INNER JOIN forwext_user_groups g ON g.group_id=r.subject_id AND g.group_key='staff_support' "
            . "WHERE r.subject_type='group' AND r.permission_key='support.forum.access' AND r.effect='allow'",
        ));

        return $globalGrants===0 && $actualScopedGrants===$expectedScopedGrants && $supportShortcut===1
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Support forum permission verification failed (global grants %d/0, scoped grants %d/%d, shortcut %d/1).',
                $globalGrants,$actualScopedGrants,$expectedScopedGrants,$supportShortcut,
            ));
    }
}
