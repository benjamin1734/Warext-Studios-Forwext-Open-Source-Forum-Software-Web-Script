<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Separates ACP module access while preserving existing users, roles and content. */
final readonly class AddGranularAdministrationModulePermissions implements Migration
{
    /** @var array<string,string> */
    private const PERMISSIONS = [
        'acp.users.manage' => 'Manage user accounts and assign existing groups and roles.',
        'acp.forums.manage' => 'Manage forum structure, forum settings and forum metadata.',
        'acp.content.view' => 'View administration content overview and content health.',
        'acp.moderation.view' => 'View administration moderation overview and queues.',
        'acp.navigation.manage' => 'Manage public site navigation links and ordering.',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261118160000_granular_administration_module_permissions');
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
        foreach (self::PERMISSIONS as $permission => $description) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permissions '
                . '(permission_key,value_type,description,created_at_utc,updated_at_utc) '
                . 'VALUES (:permission,\'flag\',:description,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
                . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
                ['permission'=>$permission,'description'=>$description],
            ));

            foreach (['new_user','member','verified','moderator','administrator'] as $templateKey) {
                $context->execute(new CompiledQuery(
                    'INSERT INTO forwext_permission_template_rules '
                    . '(template_key,permission_key,effect,numeric_limit) '
                    . 'VALUES (:template,:permission,:effect,NULL) '
                    . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL',
                    [
                        'template'=>$templateKey,
                        'permission'=>$permission,
                        'effect'=>$templateKey === 'administrator' ? 'allow' : 'deny',
                    ],
                ));
            }

            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permission_global_rules '
                . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
                . "SELECT 'role',role_id,:permission,'allow',NULL,UTC_TIMESTAMP(6) "
                . "FROM forwext_roles WHERE role_key='administrator' AND is_protected=1 "
                . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
                ['permission'=>$permission],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $permissionCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key IN ('acp.users.manage','acp.forums.manage','acp.content.view','acp.moderation.view','acp.navigation.manage') AND value_type='flag'",
        ));
        $templateCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE permission_key IN ('acp.users.manage','acp.forums.manage','acp.content.view','acp.moderation.view','acp.navigation.manage') AND template_key IN ('new_user','member','verified','moderator','administrator')",
        ));
        $administratorAllowCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE permission_key IN ('acp.users.manage','acp.forums.manage','acp.content.view','acp.moderation.view','acp.navigation.manage') AND template_key='administrator' AND effect='allow'",
        ));
        $moderatorDenyCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE permission_key IN ('acp.users.manage','acp.forums.manage','acp.content.view','acp.moderation.view','acp.navigation.manage') AND template_key='moderator' AND effect='deny'",
        ));

        return $permissionCount === 5 && $templateCount === 25
            && $administratorAllowCount === 5 && $moderatorDenyCount === 5
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Granular ACP module permission defaults are incomplete.');
    }
}
