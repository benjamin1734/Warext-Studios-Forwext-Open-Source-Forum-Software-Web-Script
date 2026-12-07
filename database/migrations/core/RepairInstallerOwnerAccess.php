<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Repairs the protected owner grants and accounts created by the installer. */
final readonly class RepairInstallerOwnerAccess implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261204153000_repair_installer_owner_access');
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
            "UPDATE forwext_roles SET name='Site Sahibi',kind='staff',is_protected=1,priority=1000,updated_at_utc=UTC_TIMESTAMP(6) "
            . "WHERE role_key='administrator'",
        ));

        foreach (['administrator','site_manager'] as $roleKey) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permission_global_rules '
                . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
                . "SELECT 'role',r.role_id,p.permission_key,'allow',CASE WHEN p.value_type='numeric' THEN 2147483647 ELSE NULL END,UTC_TIMESTAMP(6) "
                . 'FROM forwext_roles r CROSS JOIN forwext_permissions p WHERE r.role_key=:role_key '
                . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
                ['role_key'=>$roleKey],
            ));
        }

        // Only elevate the identity explicitly recorded by the installer; do
        // not infer ownership from usernames, account age or current admins.
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_user_primary_groups (user_id,group_id,assigned_at_utc) '
            . 'SELECT h.user_id,g.group_id,UTC_TIMESTAMP(6) FROM forwext_user_history h '
            . "INNER JOIN forwext_user_groups g ON g.group_key='registered' "
            . "WHERE h.event_type='user.created' AND h.reason_code='install.bootstrap' "
            . 'AND NOT EXISTS (SELECT 1 FROM forwext_user_primary_groups pg WHERE pg.user_id=h.user_id)',
        ));
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_user_role_assignments (user_id,role_id,assigned_at_utc) '
            . 'SELECT DISTINCT h.user_id,r.role_id,UTC_TIMESTAMP(6) FROM forwext_user_history h '
            . "INNER JOIN forwext_roles r ON r.role_key='administrator' AND r.is_protected=1 "
            . "WHERE h.event_type='user.created' AND h.reason_code='install.bootstrap'",
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'user',h.user_id,p.permission_key,'allow',CASE WHEN p.value_type='numeric' THEN 2147483647 ELSE NULL END,UTC_TIMESTAMP(6) "
            . 'FROM forwext_user_history h CROSS JOIN forwext_permissions p '
            . "WHERE h.event_type='user.created' AND h.reason_code='install.bootstrap' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=VALUES(numeric_limit),updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $ownerErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permissions p '
            . "LEFT JOIN forwext_roles r ON r.role_key='administrator' AND r.is_protected=1 "
            . "LEFT JOIN forwext_permission_global_rules g ON g.subject_type='role' AND g.subject_id=r.role_id AND g.permission_key=p.permission_key "
            . "WHERE g.permission_key IS NULL OR g.effect<>'allow' "
            . "OR (p.value_type='numeric' AND g.numeric_limit<>2147483647) "
            . "OR (p.value_type='flag' AND g.numeric_limit IS NOT NULL)",
        ));
        $managerNumericErrors = (int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permissions p '
            . "INNER JOIN forwext_roles r ON r.role_key='site_manager' "
            . "LEFT JOIN forwext_permission_global_rules g ON g.subject_type='role' AND g.subject_id=r.role_id AND g.permission_key=p.permission_key "
            . "WHERE p.value_type='numeric' AND (g.permission_key IS NULL OR g.effect<>'allow' OR g.numeric_limit<>2147483647)",
        ));

        return $ownerErrors===0 && $managerNumericErrors===0
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Installer owner access verification failed (owner permission errors %d/0, site manager numeric permission errors %d/0).',
                $ownerErrors,$managerNumericErrors,
            ));
    }
}
