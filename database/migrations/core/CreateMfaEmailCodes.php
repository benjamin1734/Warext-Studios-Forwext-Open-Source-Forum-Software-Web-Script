<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Stores only keyed hashes for short-lived, single-use email login codes. */
final readonly class CreateMfaEmailCodes implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261203150000_mfa_email_codes'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS `forwext_mfa_email_codes` ('
            . '`challenge_hash` CHAR(64) NOT NULL,'
            . '`user_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`code_hmac` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . '`attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,'
            . '`expires_at_utc` DATETIME(6) NOT NULL,`consumed_at_utc` DATETIME(6) NULL,`created_at_utc` DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY (`challenge_hash`),KEY `idx_forwext_mfa_email_user_created` (`user_id`,`created_at_utc`),'
            . 'CONSTRAINT `fk_forwext_mfa_email_challenge` FOREIGN KEY (`challenge_hash`) '
            . 'REFERENCES `forwext_mfa_challenges` (`challenge_hash`) ON DELETE CASCADE,'
            . 'CONSTRAINT `fk_forwext_mfa_email_user` FOREIGN KEY (`user_id`) '
            . 'REFERENCES `forwext_users` (`user_id`) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $columns = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_mfa_email_codes' AND COLUMN_NAME IN "
            . "('challenge_hash','user_id','code_hmac','attempt_count','expires_at_utc','consumed_at_utc','created_at_utc')",
        ));
        $foreignKeys = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() "
            . "AND CONSTRAINT_NAME IN ('fk_forwext_mfa_email_challenge','fk_forwext_mfa_email_user')",
        ));
        return $columns === 7 && $foreignKeys === 2
            ? MigrationVerification::passed()
            : MigrationVerification::failed('MFA email-code schema is incomplete.');
    }
}
