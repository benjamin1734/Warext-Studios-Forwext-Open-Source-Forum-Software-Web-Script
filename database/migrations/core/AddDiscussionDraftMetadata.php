<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class AddDiscussionDraftMetadata implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261104190000_discussion_draft_metadata');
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
        if (!self::columnExists($context)) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `forwext_content_drafts` ADD COLUMN `metadata_json` LONGTEXT NULL AFTER `body_source`',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return self::columnExists($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Discussion draft metadata column is missing.');
    }

    private static function columnExists(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_content_drafts' AND `COLUMN_NAME` = 'metadata_json'",
        )) === 1;
    }
}
