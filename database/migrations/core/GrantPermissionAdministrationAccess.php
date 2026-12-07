<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class GrantPermissionAdministrationAccess implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261118120000_permission_administration_access');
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
            'INSERT INTO forwext_permissions '
            . '(permission_key,value_type,description,created_at_utc,updated_at_utc) '
            . "VALUES ('acp.permissions.manage','flag','Assign group and role permissions and manage privileged access.',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) "
            . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_template_rules '
            . '(template_key,permission_key,effect,numeric_limit) '
            . "VALUES ('administrator','acp.permissions.manage','allow',NULL) "
            . "ON DUPLICATE KEY UPDATE effect='allow',numeric_limit=NULL",
        ));

        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,'acp.permissions.manage','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key='administrator' AND is_protected=1 "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $template = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules "
            . "WHERE template_key='administrator' AND permission_key='acp.permissions.manage' AND effect='allow'",
        ));
        $definition = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key='acp.permissions.manage' AND value_type='flag'",
        ));
        return $template === 1 && $definition === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Permission administration access is not registered for the protected administrator.');
    }
}
