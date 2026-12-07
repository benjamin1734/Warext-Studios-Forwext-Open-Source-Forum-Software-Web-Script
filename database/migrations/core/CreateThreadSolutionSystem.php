<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateThreadSolutionSystem implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261103190000_thread_solutions');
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
            'CREATE TABLE IF NOT EXISTS `forwext_thread_solutions` ('
            . '`thread_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
            . '`post_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
            . '`marked_by_user_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
            . '`marked_at_utc` DATETIME(6) NOT NULL, '
            . '`updated_at_utc` DATETIME(6) NOT NULL, '
            . 'PRIMARY KEY (`thread_id`), '
            . 'UNIQUE KEY `uq_forwext_thread_solution_post` (`post_id`), '
            . 'KEY `idx_forwext_thread_solutions_marked_by` (`marked_by_user_id`,`marked_at_utc`), '
            . 'CONSTRAINT `fk_forwext_thread_solutions_thread` FOREIGN KEY (`thread_id`) '
            . 'REFERENCES `forwext_threads` (`thread_id`) ON DELETE CASCADE, '
            . 'CONSTRAINT `fk_forwext_thread_solutions_post` FOREIGN KEY (`post_id`) '
            . 'REFERENCES `forwext_posts` (`post_id`) ON DELETE CASCADE, '
            . 'CONSTRAINT `fk_forwext_thread_solutions_user` FOREIGN KEY (`marked_by_user_id`) '
            . 'REFERENCES `forwext_users` (`user_id`) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $table = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'forwext_thread_solutions\'',
        ));
        $constraints = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS '
            . 'WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=\'forwext_thread_solutions\' '
            . 'AND CONSTRAINT_NAME IN (\'fk_forwext_thread_solutions_thread\',\'fk_forwext_thread_solutions_post\',\'fk_forwext_thread_solutions_user\')',
        ));
        return $table === 1 && $constraints === 3
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Thread solution table or foreign keys are missing.');
    }
}
