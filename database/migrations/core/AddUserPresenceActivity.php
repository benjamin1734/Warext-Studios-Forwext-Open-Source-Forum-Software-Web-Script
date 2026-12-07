<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddUserPresenceActivity implements Migration
{
    private const TABLE = 'forwext_user_presence';
    private const INDEX = 'idx_forwext_presence_activity';

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261120110000_user_presence_activity');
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
        if (!$this->hasColumn($context, 'activity_type')) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `activity_type` VARCHAR(24) '
                . 'CHARACTER SET ascii COLLATE ascii_bin NULL AFTER `updated_at_utc`',
            ));
        }
        if (!$this->hasColumn($context, 'activity_id')) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `activity_id` CHAR(32) '
                . 'CHARACTER SET ascii COLLATE ascii_bin NULL AFTER `activity_type`',
            ));
        }
        if (!$this->hasIndex($context)) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `' . self::TABLE . '` ADD INDEX `' . self::INDEX
                . '` (`activity_type`,`activity_id`,`last_seen_at_utc`)',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return $this->hasColumn($context, 'activity_type')
            && $this->hasColumn($context, 'activity_id')
            && $this->hasIndex($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('User presence activity columns or index are missing.');
    }

    private function hasColumn(MigrationContext $context, string $column): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            . 'AND TABLE_NAME=:table_name AND COLUMN_NAME=:column_name',
            ['table_name'=>self::TABLE,'column_name'=>$column],
        )) > 0;
    }

    private function hasIndex(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() '
            . 'AND TABLE_NAME=:table_name AND INDEX_NAME=:index_name',
            ['table_name'=>self::TABLE,'index_name'=>self::INDEX],
        )) > 0;
    }
}
