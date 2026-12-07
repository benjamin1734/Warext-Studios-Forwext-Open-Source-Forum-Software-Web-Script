<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddProfileDirectoryFields implements Migration
{
    private const COLUMNS = ['location', 'interests', 'location_visibility', 'interests_visibility'];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261102090000_profile_directory_fields');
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
        $definitions = [
            'location' => "VARCHAR(120) NOT NULL DEFAULT '' AFTER `signature`",
            'interests' => "VARCHAR(240) NOT NULL DEFAULT '' AFTER `location`",
            'location_visibility' => "VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'private' AFTER `interests`",
            'interests_visibility' => "VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'private' AFTER `location_visibility`",
        ];

        foreach ($definitions as $column => $definition) {
            $exists = $context->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` '
                . 'WHERE `TABLE_SCHEMA`=DATABASE() AND `TABLE_NAME`=\'forwext_user_profiles\' AND `COLUMN_NAME`=:column',
                ['column' => $column],
            ));
            if ((int) $exists === 0) {
                $context->execute(new CompiledQuery(
                    'ALTER TABLE `forwext_user_profiles` ADD COLUMN `' . $column . '` ' . $definition,
                ));
            }
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $count = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` '
            . 'WHERE `TABLE_SCHEMA`=DATABASE() AND `TABLE_NAME`=\'forwext_user_profiles\' '
            . 'AND `COLUMN_NAME` IN (\'location\',\'interests\',\'location_visibility\',\'interests_visibility\')',
        ));

        return (int) $count === count(self::COLUMNS)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Profile directory fields are missing.');
    }
}
