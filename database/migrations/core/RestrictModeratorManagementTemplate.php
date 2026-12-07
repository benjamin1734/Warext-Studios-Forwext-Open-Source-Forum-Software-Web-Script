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

final readonly class RestrictModeratorManagementTemplate implements Migration, CompatibleMigrationFingerprint
{
    private const COMPATIBLE_V1541_FINGERPRINTS = [
        'afc67cdff85bfb076ebe65cccd64bb6aa9dadc65930f738064bfa9c7d6526e8c',
        'fd531f10df03b7918913f36dbdd3de5ccba6b13fab7b0c6c39540319b078cbe3',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261119120000_restrict_moderator_management_template');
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
        $context->execute(new CompiledQuery(
            "UPDATE forwext_permission_template_rules SET effect='deny',numeric_limit=NULL "
            . "WHERE template_key='moderator' AND permission_key='moderation.manage'",
        ));
        $context->execute(new CompiledQuery(
            "UPDATE forwext_permission_templates SET description='Forum içi moderasyon profili. Ortak moderasyon paneli ve görev yönetimi için ayrıca moderation.manage izni gerekir.' "
            . "WHERE template_key='moderator' AND is_system=1",
        ));
        $context->execute(new CompiledQuery(
            "INSERT INTO forwext_permission_global_rules "
            . "(subject_type,subject_id,permission_key,effect,numeric_limit,updated_at_utc) "
            . "SELECT 'role',role_id,'moderation.manage','deny',NULL,UTC_TIMESTAMP(6) "
            . "FROM forwext_roles WHERE role_key='moderator' "
            . "ON DUPLICATE KEY UPDATE effect=VALUES(effect),numeric_limit=NULL,updated_at_utc=VALUES(updated_at_utc)",
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $templateRule = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules "
            . "WHERE template_key='moderator' AND permission_key='moderation.manage' AND effect='deny'",
        ));
        $roleRule = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_global_rules p "
            . "INNER JOIN forwext_roles r ON r.role_id=p.subject_id "
            . "WHERE p.subject_type='role' AND r.role_key='moderator' "
            . "AND p.permission_key='moderation.manage' AND p.effect='deny'",
        ));
        $moderatorRole = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_roles WHERE role_key='moderator'",
        ));
        return $templateRule === 1 && ($moderatorRole === 0 || $roleRule === 1)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Moderator management permission is still enabled.');
    }
}
