<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateSiteBackgroundSettings implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261110120000_site_background_settings'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_site_background ('
            . 'setting_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,'
            . 'image_url VARCHAR(2048) NULL,'
            . 'visibility TINYINT UNSIGNED NOT NULL DEFAULT 14,'
            . 'animate TINYINT(1) NOT NULL DEFAULT 1,'
            . 'updated_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_site_background (setting_id,image_url,visibility,animate) VALUES (1,NULL,14,1)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $exists=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='forwext_site_background'",
        )) === 1;
        return $exists ? MigrationVerification::passed() : MigrationVerification::failed('Site background settings table is missing.');
    }
}
