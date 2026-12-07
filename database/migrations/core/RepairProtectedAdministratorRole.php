<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Ensures the installer owner role is protected before the staff matrix verifies it. */
final readonly class RepairProtectedAdministratorRole implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261202102000_repair_protected_administrator_role');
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
        $role = $context->fetchOne(new CompiledQuery(
            "SELECT role_id FROM forwext_roles WHERE role_key='administrator' LIMIT 1",
        ));

        if ($role !== null) {
            $context->execute(new CompiledQuery(
                "UPDATE forwext_roles SET name='Site Sahibi',kind='staff',is_protected=1,priority=1000,updated_at_utc=UTC_TIMESTAMP(6) "
                . "WHERE role_key='administrator'",
            ));
            return;
        }

        $id = null;
        for ($attempt = 0; $attempt < 16; $attempt++) {
            $candidate = substr(hash('sha256', 'community-role:administrator:' . $attempt), 0, 32);
            if ($context->fetchOne(new CompiledQuery(
                'SELECT role_id FROM forwext_roles WHERE role_id=:id', ['id'=>$candidate],
            )) === null) {
                $id = $candidate;
                break;
            }
        }
        if ($id === null) {
            throw new \RuntimeException('Could not allocate an identifier for the protected administrator role.');
        }
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_roles '
            . '(role_id,role_key,name,kind,is_protected,priority,created_at_utc,updated_at_utc) '
            . "VALUES (:id,'administrator','Site Sahibi','staff',1,1000,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))",
            ['id'=>$id],
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $count = (int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_roles WHERE role_key='administrator' AND name='Site Sahibi' "
            . "AND kind='staff' AND is_protected=1 AND priority=1000",
        ));

        return $count === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Protected installer administrator role is missing or inconsistent.');
    }
}
