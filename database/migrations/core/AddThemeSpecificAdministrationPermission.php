<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Adds an independent permission for the theme editor without broadening other staff roles. */
final readonly class AddThemeSpecificAdministrationPermission implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261118120000_theme_specific_administration_permission');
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
            . 'VALUES (\'appearance.theme.manage\',\'flag\',\'Manage theme, template and language configuration.\',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
            . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
        ));

        foreach (['new_user','member','verified','moderator','administrator'] as $templateKey) {
            $effect = $templateKey === 'administrator' ? 'allow' : 'deny';
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permission_template_rules '
                . '(template_key,permission_key,effect,numeric_limit) '
                . 'VALUES (:template_key,\'appearance.theme.manage\',:effect,NULL) '
                . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL',
                ['template_key'=>$templateKey,'effect'=>$effect],
            ));
        }

        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,'appearance.theme.manage','allow',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key='administrator' AND is_protected=1 "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $definition = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key='appearance.theme.manage' AND value_type='flag'",
        ));
        $templates = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE permission_key='appearance.theme.manage' "
            . "AND template_key IN ('new_user','member','verified','moderator','administrator')",
        ));
        $administratorAllows = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE permission_key='appearance.theme.manage' "
            . "AND template_key='administrator' AND effect='allow'",
        ));

        return $definition === 1 && $templates === 5 && $administratorAllows === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Theme administration permission policy is incomplete.');
    }
}
