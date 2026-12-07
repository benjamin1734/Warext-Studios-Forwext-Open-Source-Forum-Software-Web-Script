<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateSiteBrandSettings implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261110130000_site_brand_settings'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_site_brand ('
            . 'setting_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,'
            . "mark_type VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'image',"
            . 'mark_value VARCHAR(2048) NULL,'
            . 'updated_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        $context->execute(new CompiledQuery(
            "INSERT IGNORE INTO forwext_site_brand (setting_id,mark_type,mark_value) VALUES (1,'image',NULL)",
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $exists = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='forwext_site_brand'",
        )) === 1;
        return $exists ? MigrationVerification::passed() : MigrationVerification::failed('Site brand settings table is missing.');
    }
}
