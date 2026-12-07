<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class UpgradeRoleAppearanceIconLength implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261114143000_role_appearance_icon_length');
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
        $context->execute(new CompiledQuery(
            'ALTER TABLE `forwext_role_appearances` MODIFY COLUMN `icon` '
            . 'VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $column = $context->fetchOne(new CompiledQuery(
            'SELECT `CHARACTER_MAXIMUM_LENGTH` AS `max_length`, `CHARACTER_SET_NAME` AS `charset_name` '
            . 'FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_role_appearances' AND `COLUMN_NAME` = 'icon' LIMIT 1",
        ));

        return $column !== null
            && (int) ($column['max_length'] ?? 0) >= 255
            && strtolower((string) ($column['charset_name'] ?? '')) === 'utf8mb4'
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Role appearance icon column does not support uploaded image paths.');
    }
}
