<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddMarketplaceCategoryIcon implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261110090000_marketplace_category_icon');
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
        if (!self::exists($context)) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `forwext_marketplace_categories` ADD COLUMN `icon` VARCHAR(2048) NULL AFTER `description`',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return self::exists($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Marketplace category icon column is missing.');
    }

    private static function exists(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_marketplace_categories' AND `COLUMN_NAME` = 'icon'",
        )) === 1;
    }
}
