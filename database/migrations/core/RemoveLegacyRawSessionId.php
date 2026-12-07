<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Remove the deprecated raw session identifier without discarding live session data. */
final readonly class RemoveLegacyRawSessionId implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261120120000_remove_legacy_raw_session_id');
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
        if (!$this->hasColumn($context)) {
            return;
        }

        // The session payload/hash rows remain intact; only the unused raw ID
        // column is removed to avoid retaining session credentials in plaintext.
        $context->execute(new CompiledQuery('ALTER TABLE `forwext_sessions` DROP COLUMN `session_id`'));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return !$this->hasColumn($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Legacy raw session id column is still present.');
    }

    private function hasColumn(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_sessions' AND `COLUMN_NAME` = 'session_id'",
        )) > 0;
    }
}
