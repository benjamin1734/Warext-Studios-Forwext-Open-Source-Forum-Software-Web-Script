<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class ApplyMinecraftServerManagementDefaults implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261028120000_apply_minecraft_server_management_defaults');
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
        return false;
    }

    public function up(MigrationContext $context): void
    {
        // Templates are reusable presets. Apply the intended server-directory
        // management grants to existing staff roles, while INSERT IGNORE
        // leaves any explicit allow/deny rule untouched.
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,'minecraft_server.manage_any','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key IN ('moderator','administrator')",
        ));

        // The community-group migration stores preset rules but does not
        // apply them to real subjects. Make the directory browsable to the
        // built-in registered group without overwriting explicit overrides.
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'group',group_id,'group.view','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_user_groups WHERE group_key='registered'",
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $managedRoles = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_roles WHERE role_key IN ('moderator','administrator')",
        ));
        $roleRules = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key IN ('moderator','administrator') "
            . "AND p.permission_key='minecraft_server.manage_any'",
        ));

        $groups = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_user_groups WHERE group_key='registered'",
        ));
        $groupRules = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_user_groups g ON g.group_id=p.subject_id '
            . "WHERE p.subject_type='group' AND g.group_key='registered' AND p.permission_key='group.view'",
        ));

        return $managedRoles === $roleRules && $groups === $groupRules
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Minecraft server management role defaults are incomplete.');
    }
}
