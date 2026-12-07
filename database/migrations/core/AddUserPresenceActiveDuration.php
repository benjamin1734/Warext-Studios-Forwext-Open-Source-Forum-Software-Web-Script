<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddUserPresenceActiveDuration implements Migration
{
    private const TABLE = 'forwext_user_presence';

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261202120000_user_presence_active_duration');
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
            $context->execute(new CompiledQuery(
                'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `active_seconds` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `updated_at_utc`',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return $this->hasColumn($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('User presence active duration column is missing.');
    }

    private function hasColumn(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            . 'AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name',
            ['table_name' => self::TABLE, 'column_name' => 'active_seconds'],
        )) > 0;
    }
}
