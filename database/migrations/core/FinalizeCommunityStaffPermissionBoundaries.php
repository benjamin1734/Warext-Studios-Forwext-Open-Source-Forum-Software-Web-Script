<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Reasserts staff least-privilege boundaries after all broad owner grants. */
final readonly class FinalizeCommunityStaffPermissionBoundaries implements Migration
{
    private const SUPPORT_PERMISSIONS = [
        'support.ticket.view_all',
        'support.ticket.manage',
        'support.ticket.management_team',
        'support.report.view',
        'support.audit.view',
    ];

    private const APPEAL_REVIEWER_ROLES = [
        'community_manager',
        'moderator_chief',
        'support_chief',
        'writer_chief',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261207120000_finalize_staff_permission_boundaries');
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
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,'minecraft_server.manage_any','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key IN ('moderator','administrator') "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'group',group_id,'group.view','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_user_groups WHERE group_key='registered' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));

        $context->execute(new CompiledQuery(
            "UPDATE forwext_permission_template_rules SET effect='deny',numeric_limit=NULL "
            . "WHERE template_key='moderator' AND permission_key='moderation.manage'",
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,'moderation.manage','deny',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key='moderator' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));

        $parameters = [];
        $placeholders = [];
        foreach (self::SUPPORT_PERMISSIONS as $index => $permission) {
            $parameter = 'support_permission_' . $index;
            $parameters[$parameter] = $permission;
            $placeholders[] = ':' . $parameter;
            $context->execute(new CompiledQuery(
                "UPDATE forwext_permission_template_rules SET effect='deny',numeric_limit=NULL "
                . "WHERE template_key='moderator' AND permission_key=:permission",
                ['permission' => $permission],
            ));
        }
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,p.permission_key,'deny',NULL,UTC_TIMESTAMP(6) "
            . 'FROM forwext_roles CROSS JOIN (SELECT permission_key FROM forwext_permissions '
            . 'WHERE permission_key IN (' . implode(',', $placeholders) . ')) p '
            . "WHERE role_key='moderator' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
            $parameters,
        ));

        $appealParameters = [];
        $appealPlaceholders = [];
        foreach (['team_manager', 'site_manager'] as $index => $role) {
            $parameter = 'restricted_appeal_role_' . $index;
            $appealParameters[$parameter] = $role;
            $appealPlaceholders[] = ':' . $parameter;
        }
        $context->execute(new CompiledQuery(
            'DELETE p FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN (" . implode(',', $appealPlaceholders) . ') '
            . "AND p.permission_key='moderation.appeal.review'",
            $appealParameters,
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $serverDefaults = (int) $context->fetchValue(new CompiledQuery(
            'SELECT '
            . '(SELECT COUNT(*) FROM forwext_roles WHERE role_key IN (\'moderator\',\'administrator\')) '
            . '= (SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('moderator','administrator') "
            . "AND p.permission_key='minecraft_server.manage_any' AND p.effect='allow') "
            . 'AND (SELECT COUNT(*) FROM forwext_user_groups WHERE group_key=\'registered\') '
            . '= (SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_user_groups g ON g.group_id=p.subject_id '
            . "WHERE p.subject_type='group' AND g.group_key='registered' "
            . "AND p.permission_key='group.view' AND p.effect='allow')",
        ));
        $moderatorManagement = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules "
            . "WHERE template_key='moderator' AND permission_key='moderation.manage' AND effect='deny'",
        ));
        $moderatorManagementRole = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_global_rules p "
            . "INNER JOIN forwext_roles r ON r.role_id=p.subject_id "
            . "WHERE p.subject_type='role' AND r.role_key='moderator' "
            . "AND p.permission_key='moderation.manage' AND p.effect='deny'",
        ));

        $supportParameters = [];
        $supportPlaceholders = [];
        foreach (self::SUPPORT_PERMISSIONS as $index => $permission) {
            $parameter = 'support_permission_' . $index;
            $supportParameters[$parameter] = $permission;
            $supportPlaceholders[] = ':' . $parameter;
        }
        $moderatorSupportTemplate = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_template_rules '
            . "WHERE template_key='moderator' AND permission_key IN (" . implode(',', $supportPlaceholders) . ") AND effect='deny'",
            $supportParameters,
        ));
        $moderatorSupportRole = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key='moderator' "
            . 'AND p.permission_key IN (' . implode(',', $supportPlaceholders) . ") AND p.effect='deny'",
            $supportParameters,
        ));

        $appealParameters = [];
        $appealRolePlaceholders = [];
        foreach (['team_manager', 'site_manager'] as $index => $role) {
            $parameter = 'restricted_appeal_role_' . $index;
            $appealParameters[$parameter] = $role;
            $appealRolePlaceholders[] = ':' . $parameter;
        }
        $outsideAppealGrants = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN (" . implode(',', $appealRolePlaceholders) . ') '
            . "AND p.permission_key='moderation.appeal.review'",
            $appealParameters,
        ));
        $approvedAppealGrants = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('community_manager','moderator_chief','support_chief','writer_chief') "
            . "AND p.permission_key='moderation.appeal.review' AND p.effect='allow'",
        ));

        return $serverDefaults === 1 && $moderatorManagement === 1 && $moderatorManagementRole === 1
            && $moderatorSupportTemplate === count(self::SUPPORT_PERMISSIONS)
            && $moderatorSupportRole === count(self::SUPPORT_PERMISSIONS)
            && $outsideAppealGrants === 0 && $approvedAppealGrants === count(self::APPEAL_REVIEWER_ROLES)
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Final staff permission boundaries failed (server defaults %d/1, moderator management %d/1+%d/1, moderator support %d/%d+%d/%d, out-of-scope appeals %d/0, approved appeal reviewers %d/%d).',
                $serverDefaults,
                $moderatorManagement,
                $moderatorManagementRole,
                $moderatorSupportTemplate,
                count(self::SUPPORT_PERMISSIONS),
                $moderatorSupportRole,
                count(self::SUPPORT_PERMISSIONS),
                $outsideAppealGrants,
                $approvedAppealGrants,
                count(self::APPEAL_REVIEWER_ROLES),
            ));
    }
}
