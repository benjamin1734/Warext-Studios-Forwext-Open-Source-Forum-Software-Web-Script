<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Repairs and verifies the actual account created by the installer. */
final readonly class VerifyInstallerOwnerAccount implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261205100000_verify_installer_owner_account');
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
            'INSERT IGNORE INTO forwext_user_primary_groups (user_id,group_id,assigned_at_utc) '
            . 'SELECT bootstrap.user_id,g.group_id,UTC_TIMESTAMP(6) FROM (' . self::bootstrapUsersSql() . ') bootstrap '
            . "INNER JOIN forwext_user_groups g ON g.group_key='registered' "
            . 'WHERE NOT EXISTS (SELECT 1 FROM forwext_user_primary_groups pg WHERE pg.user_id=bootstrap.user_id)',
        ));
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_user_role_assignments (user_id,role_id,assigned_at_utc) '
            . 'SELECT bootstrap.user_id,r.role_id,UTC_TIMESTAMP(6) FROM (' . self::bootstrapUsersSql() . ') bootstrap '
            . "INNER JOIN forwext_roles r ON r.role_key='administrator' AND r.is_protected=1",
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'user',bootstrap.user_id,p.permission_key,'allow',CASE WHEN p.value_type='numeric' THEN 2147483647 ELSE NULL END,UTC_TIMESTAMP(6) "
            . 'FROM (' . self::bootstrapUsersSql() . ') bootstrap CROSS JOIN forwext_permissions p '
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $ownerRoleErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permissions p '
            . "LEFT JOIN forwext_roles r ON r.role_key='administrator' AND r.is_protected=1 "
            . 'LEFT JOIN forwext_permission_global_rules g ON g.subject_type=\'role\' AND g.subject_id=r.role_id AND g.permission_key=p.permission_key '
            . "WHERE r.role_id IS NULL OR g.permission_key IS NULL OR g.effect<>'allow' "
            . "OR (p.value_type='numeric' AND g.numeric_limit<>2147483647) "
            . "OR (p.value_type='flag' AND g.numeric_limit IS NOT NULL)",
        ));
        $installerAssignmentErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM (' . self::bootstrapUsersSql() . ') bootstrap '
            . 'INNER JOIN forwext_roles r ON r.role_key=\'administrator\' AND r.is_protected=1 '
            . 'LEFT JOIN forwext_user_role_assignments a ON a.user_id=bootstrap.user_id AND a.role_id=r.role_id '
            . 'WHERE a.user_id IS NULL',
        ));
        $installerDirectAccessErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM (' . self::bootstrapUsersSql() . ') bootstrap '
            . "WHERE NOT EXISTS (SELECT 1 FROM forwext_permission_global_rules p WHERE p.subject_type='user' "
            . "AND p.subject_id=bootstrap.user_id AND p.permission_key='acp.access' AND p.effect='allow')",
        ));
        $managerNumericErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permissions p '
            . "INNER JOIN forwext_roles r ON r.role_key='site_manager' "
            . 'LEFT JOIN forwext_permission_global_rules g ON g.subject_type=\'role\' AND g.subject_id=r.role_id AND g.permission_key=p.permission_key '
            . "WHERE p.value_type='numeric' AND (g.permission_key IS NULL OR g.effect<>'allow' OR g.numeric_limit<>2147483647)",
        ));

        return $ownerRoleErrors===0 && $installerAssignmentErrors===0
            && $installerDirectAccessErrors===0 && $managerNumericErrors===0
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Installer owner verification failed (owner role permissions %d/0, installer role assignments %d/0, direct ACP access %d/0, manager numeric permissions %d/0).',
                $ownerRoleErrors,$installerAssignmentErrors,$installerDirectAccessErrors,$managerNumericErrors,
            ));
    }

    private static function bootstrapUsersSql(): string
    {
        return "SELECT DISTINCT h.user_id FROM forwext_user_history h "
            . "WHERE h.event_type='user.created' AND h.reason_code='install.bootstrap' "
            . 'UNION SELECT DISTINCT a.target_id AS user_id FROM forwext_core_audit_events a '
            . "WHERE a.scope='administration' AND a.action='install.administrator.bootstrap' "
            . "AND a.target_type='user.account' AND a.target_id=a.actor_user_id AND a.reason_code='install.bootstrap'";
    }
}
