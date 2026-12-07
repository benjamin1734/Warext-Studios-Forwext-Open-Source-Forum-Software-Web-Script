<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateTagSeoContent implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261121120000_tag_seo_content'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS `forwext_tag_seo_content` ('
            . '`tag_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
            . '`seo_title` VARCHAR(200) NOT NULL DEFAULT \'\', '
            . '`seo_description` VARCHAR(320) NOT NULL DEFAULT \'\', '
            . '`intro_text` MEDIUMTEXT NOT NULL, '
            . '`indexable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0, '
            . '`updated_by_user_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL, '
            . '`updated_at_utc` DATETIME(6) NOT NULL, '
            . 'PRIMARY KEY (`tag_id`), '
            . 'KEY `idx_forwext_tag_seo_indexable_updated` (`indexable`, `updated_at_utc`), '
            . 'CONSTRAINT `fk_forwext_tag_seo_tag` FOREIGN KEY (`tag_id`) '
            . 'REFERENCES `forwext_tags` (`tag_id`) ON DELETE CASCADE, '
            . 'CONSTRAINT `fk_forwext_tag_seo_editor` FOREIGN KEY (`updated_by_user_id`) '
            . 'REFERENCES `forwext_users` (`user_id`) ON DELETE SET NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $exists = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='forwext_tag_seo_content'",
        )) === 1;

        return $exists
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Tag SEO content table is missing.');
    }
}
