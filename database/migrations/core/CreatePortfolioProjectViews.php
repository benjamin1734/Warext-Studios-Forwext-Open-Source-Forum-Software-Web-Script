<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreatePortfolioProjectViews implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261117080000_portfolio_project_views');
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
            'CREATE TABLE IF NOT EXISTS forwext_portfolio_project_views ('
            . 'project_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'view_count BIGINT UNSIGNED NOT NULL DEFAULT 0,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(project_id),'
            . 'CONSTRAINT fk_forwext_portfolio_project_views_project FOREIGN KEY(project_id) '
            . 'REFERENCES forwext_portfolio_projects(project_id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $columns = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() '
            . "AND TABLE_NAME='forwext_portfolio_project_views' "
            . "AND COLUMN_NAME IN ('project_id','view_count','updated_at_utc')",
        ));
        return $columns === 3
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Portfolio project view counter schema is incomplete.');
    }
}
