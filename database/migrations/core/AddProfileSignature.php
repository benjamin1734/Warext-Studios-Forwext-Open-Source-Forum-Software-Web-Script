<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddProfileSignature implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261021090000_profile_signature');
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
        $columnCount = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` '
            . 'WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_user_profiles' AND `COLUMN_NAME` = 'signature'",
        ));

        if ((int) $columnCount === 0) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `forwext_user_profiles` '
                . 'ADD COLUMN `signature` VARCHAR(1000) NOT NULL DEFAULT \'\' AFTER `about`',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $columnCount = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` '
            . 'WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_user_profiles' AND `COLUMN_NAME` = 'signature'",
        ));

        return (int) $columnCount === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Profile signature column is missing.');
    }
}
