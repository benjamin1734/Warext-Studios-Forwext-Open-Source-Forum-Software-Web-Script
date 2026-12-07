<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class UpgradePortfolioTagUnicode implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261102120000_portfolio_tag_unicode');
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
        $charset = $context->fetchValue(new CompiledQuery(
            'SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'forwext_portfolio_project_tags\' '
            . 'AND COLUMN_NAME=\'tag_key\' LIMIT 1',
        ));
        if (!is_string($charset) || $charset === '') {
            throw new \RuntimeException('Portfolio tag column is unavailable.');
        }
        if (strtolower($charset) !== 'utf8mb4') {
            $context->execute(new CompiledQuery(
                'ALTER TABLE forwext_portfolio_project_tags MODIFY tag_key '
                . 'VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $charset = $context->fetchValue(new CompiledQuery(
            'SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'forwext_portfolio_project_tags\' '
            . 'AND COLUMN_NAME=\'tag_key\' LIMIT 1',
        ));

        return is_string($charset) && strtolower($charset) === 'utf8mb4'
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Portfolio tags must support Unicode text.');
    }
}
