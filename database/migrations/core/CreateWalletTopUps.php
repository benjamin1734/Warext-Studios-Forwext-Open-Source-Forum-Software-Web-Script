<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateWalletTopUps implements Migration
{
    public function id():MigrationId{return MigrationId::fromString('20261203170000_wallet_topups');}
    public function owner():MigrationOwner{return MigrationOwner::core();}
    public function isIdempotent():bool{return true;}
    public function isTransactional():bool{return false;}

    public function up(MigrationContext $context):void
    {
        $constraint=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_payment_attempts' AND CONSTRAINT_NAME='fk_forwext_payment_attempt_order'"
        ));
        if($constraint>0)$context->execute(new CompiledQuery(
            'ALTER TABLE forwext_payment_attempts DROP FOREIGN KEY fk_forwext_payment_attempt_order'
        ));

        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_wallet_topups ('
            . 'topup_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'provider_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'amount_minor BIGINT UNSIGNED NOT NULL,'
            . "state VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',"
            . 'idempotency_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(topup_id),UNIQUE KEY uq_forwext_wallet_topup_idempotency(user_id,idempotency_key),'
            . 'KEY idx_forwext_wallet_topup_state(state,updated_at_utc),'
            . 'CONSTRAINT fk_forwext_wallet_topup_user FOREIGN KEY(user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
    }

    public function verify(MigrationContext $context):MigrationVerification
    {
        $table=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='forwext_wallet_topups'"
        ));
        $constraint=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_payment_attempts' AND CONSTRAINT_NAME='fk_forwext_payment_attempt_order'"
        ));
        return $table===1&&$constraint===0?MigrationVerification::passed():MigrationVerification::failed(
            'Wallet top-up schema is incomplete or payment attempts still require marketplace orders.'
        );
    }
}
