<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddScopedAdministrationPermissions implements Migration
{
    /** @var array<string,string> */
    private const PERMISSIONS = [
        'registration.policy.manage' => 'Manage public registration mode, verification policy and registration rate limits.',
        'integration.mail.manage' => 'Manage outgoing mail integration settings.',
        'integration.identity.manage' => 'Manage OAuth and Discord identity integration settings.',
        'integration.security.manage' => 'Manage MFA and CAPTCHA integration settings.',
        'integration.payments.manage' => 'Manage payment provider settings; payment operations remain separately authorized.',
        'integration.ai.manage' => 'Manage AI provider integration settings.',
        'integration.storage.manage' => 'Manage storage integration settings.',
        'integration.platform.manage' => 'Manage site metadata and platform service integration settings.',
        'integration.secrets.manage' => 'Rotate or remove encrypted integration credentials.',
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261212090000_scoped_administration_permissions');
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
        foreach (self::PERMISSIONS as $key => $description) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permissions '
                . '(permission_key,value_type,description,created_at_utc,updated_at_utc) '
                . 'VALUES (:permission_key,\'flag\',:description,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
                . 'ON DUPLICATE KEY UPDATE value_type=\'flag\',description=:updated_description,updated_at_utc=UTC_TIMESTAMP(6)',
                ['permission_key' => $key, 'description' => $description, 'updated_description' => $description],
            ));
        }

        foreach (array_keys(self::PERMISSIONS) as $key) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permission_template_rules '
                . '(template_key,permission_key,effect,numeric_limit) '
                . 'VALUES (\'administrator\',:permission_key,\'allow\',NULL) '
                . 'ON DUPLICATE KEY UPDATE effect=\'allow\',numeric_limit=NULL',
                ['permission_key' => $key],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $permissionCount = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permissions WHERE permission_key IN ('
            . implode(',', array_map(static fn (string $key): string => "'" . $key . "'", array_keys(self::PERMISSIONS)))
            . ')',
        ));
        $administratorCount = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_permission_template_rules '
            . 'WHERE template_key=\'administrator\' AND effect=\'allow\' AND permission_key IN ('
            . implode(',', array_map(static fn (string $key): string => "'" . $key . "'", array_keys(self::PERMISSIONS)))
            . ')',
        ));

        return (int) $permissionCount === count(self::PERMISSIONS)
            && (int) $administratorCount === count(self::PERMISSIONS)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Scoped administration permissions are incomplete.');
    }
}
