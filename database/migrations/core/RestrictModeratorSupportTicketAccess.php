<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\CompatibleMigrationFingerprint;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class RestrictModeratorSupportTicketAccess implements Migration, CompatibleMigrationFingerprint
{
    private const COMPATIBLE_V1541_FINGERPRINTS = [
        '47d37f974ebe057be93b6ccd40ae21e92dfbe4a072441dc828de8771142150a4',
        'a6fe5d53bd068f141e73ffae4787859da05762775fa4a9dee5d0436b00f4cdb9',
    ];

    private const PERMISSIONS = [
        'support.ticket.view_all',
        'support.ticket.manage',
        'support.ticket.management_team',
        'support.report.view',
        'support.audit.view',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261119150000_restrict_moderator_support_access');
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

    public function compatibleFingerprints(): array
    {
        return self::COMPATIBLE_V1541_FINGERPRINTS;
    }

    public function up(MigrationContext $context): void
    {
        foreach (self::PERMISSIONS as $permission) {
            $context->execute(new CompiledQuery(
                "UPDATE forwext_permission_template_rules SET effect='deny',numeric_limit=NULL "
                . "WHERE template_key='moderator' AND permission_key=:permission",
                ['permission'=>$permission],
            ));
        }

        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permission_global_rules '
            . '(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) '
            . "SELECT 'role',role_id,permission_key,'deny',NULL,UTC_TIMESTAMP(6) "
            . 'FROM forwext_roles '
            . 'CROSS JOIN (SELECT permission_key FROM forwext_permissions WHERE permission_key IN '
            . "('support.ticket.view_all','support.ticket.manage','support.ticket.management_team',"
            . "'support.report.view','support.audit.view')) scoped_permissions "
            . "WHERE role_key='moderator' "
            . 'ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $templateRules = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_template_rules '
            . "WHERE template_key='moderator' AND permission_key IN "
            . "('support.ticket.view_all','support.ticket.manage','support.ticket.management_team',"
            . "'support.report.view','support.audit.view') AND effect='deny'",
        ));
        $roleRules = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_global_rules p '
            . 'INNER JOIN forwext_roles r ON r.role_id=p.subject_id '
            . "WHERE p.subject_type='role' AND r.role_key='moderator' AND p.permission_key IN "
            . "('support.ticket.view_all','support.ticket.manage','support.ticket.management_team',"
            . "'support.report.view','support.audit.view') AND p.effect='deny'",
        ));
        $moderatorRole = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_roles WHERE role_key='moderator'",
        ));

        return $templateRules === count(self::PERMISSIONS)
            && ($moderatorRole === 0 || $roleRules === count(self::PERMISSIONS))
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Moderator support-ticket permissions are still enabled.');
    }
}
