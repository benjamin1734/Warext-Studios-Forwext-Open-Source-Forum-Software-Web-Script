<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\CompatibleMigrationFingerprint;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateWalletLedger implements Migration,CompatibleMigrationFingerprint
{
    private const PREVIOUS_FINGERPRINT='a011f6be6fd466af9123732741e720af2581ea243bcbba8c6cbafbe65101d10f';

    public function id():MigrationId{return MigrationId::fromString('20261203150000_wallet_ledger');}
    public function owner():MigrationOwner{return MigrationOwner::core();}
    public function isIdempotent():bool{return true;}
    public function isTransactional():bool{return false;}
    public function compatibleFingerprints():array{return [self::PREVIOUS_FINGERPRINT];}

    public function up(MigrationContext $context):void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_wallet_accounts ('
            . 'user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'balance_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,'
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(user_id,currency),KEY idx_forwext_wallet_currency_balance(currency,balance_minor),'
            . 'CONSTRAINT fk_forwext_wallet_account_user FOREIGN KEY(user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_wallet_entries ('
            . 'entry_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'actor_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,'
            . 'currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'amount_minor BIGINT NOT NULL,balance_after_minor BIGINT UNSIGNED NOT NULL,'
            . 'entry_type VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'source_type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'source_reference VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL,'
            . 'idempotency_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'description VARCHAR(500) NOT NULL,created_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(entry_id),UNIQUE KEY uq_forwext_wallet_entry_idempotency(user_id,currency,idempotency_key),'
            . 'UNIQUE KEY uq_forwext_wallet_entry_source(user_id,currency,source_type,source_reference),'
            . 'KEY idx_forwext_wallet_entry_history(user_id,currency,created_at_utc,entry_id),'
            . 'CONSTRAINT fk_forwext_wallet_entry_account FOREIGN KEY(user_id,currency) REFERENCES forwext_wallet_accounts(user_id,currency) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_wallet_entry_actor FOREIGN KEY(actor_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT chk_forwext_wallet_entry_amount CHECK(amount_minor<>0),'
            . "CONSTRAINT chk_forwext_wallet_entry_type CHECK(entry_type IN ('credit','debit','reversal'))"
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
    }

    public function verify(MigrationContext $context):MigrationVerification
    {
        $tables=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_wallet_accounts','forwext_wallet_entries')"
        ));
        $keys=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(DISTINCT CONCAT(TABLE_NAME,':',INDEX_NAME)) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND ((TABLE_NAME='forwext_wallet_accounts' AND INDEX_NAME='PRIMARY') "
            . "OR (TABLE_NAME='forwext_wallet_entries' AND INDEX_NAME IN ('PRIMARY','uq_forwext_wallet_entry_idempotency','idx_forwext_wallet_entry_history')))"
        ));
        return $tables===2&&$keys===4
            ?MigrationVerification::passed()
            :MigrationVerification::failed('Wallet ledger schema is incomplete.');
    }
}
