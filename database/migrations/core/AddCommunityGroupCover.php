<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddCommunityGroupCover implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261102090000_community_group_cover');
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
        $exists = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            . "AND TABLE_NAME='forwext_groups' AND COLUMN_NAME IN ('cover_path','icon_path')",
        ));
        if ($exists < 2) {
            $coverExists = (int) $context->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
                . "AND TABLE_NAME='forwext_groups' AND COLUMN_NAME='cover_path'",
            ));
            $iconExists = (int) $context->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
                . "AND TABLE_NAME='forwext_groups' AND COLUMN_NAME='icon_path'",
            ));
            if ($coverExists === 0) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE forwext_groups ADD COLUMN cover_path VARCHAR(1024) NULL AFTER description',
            ));
            }
            if ($iconExists === 0) {
                $context->execute(new CompiledQuery(
                    'ALTER TABLE forwext_groups ADD COLUMN icon_path VARCHAR(1024) NULL AFTER cover_path',
                ));
            }
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $exists = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            . "AND TABLE_NAME='forwext_groups' AND COLUMN_NAME IN ('cover_path','icon_path') AND IS_NULLABLE='YES'",
        ));
        return $exists === 2
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Community group cover storage column is missing.');
    }
}
