<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Records encrypted seller payout requests for manual, audited settlement. */
final readonly class CreateMarketplacePayoutRequests implements Migration
{
    public function id():MigrationId{return MigrationId::fromString('20261204150000_marketplace_payout_requests');}
    public function owner():MigrationOwner{return MigrationOwner::core();}
    public function isIdempotent():bool{return true;}
    public function isTransactional():bool{return false;}

    public function up(MigrationContext $context):void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_marketplace_payout_requests ('
            . 'request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'seller_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'amount_minor BIGINT NOT NULL,currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'method_key VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'destination_ciphertext MEDIUMTEXT NOT NULL,state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'pending\','
            . 'idempotency_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'processed_by_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,'
            . 'external_reference VARCHAR(190) NULL,decision_note VARCHAR(500) NULL,'
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,processed_at_utc DATETIME(6) NULL,'
            . 'PRIMARY KEY(request_id),UNIQUE KEY uq_forwext_market_payout_idempotency(seller_user_id,idempotency_key),'
            . 'KEY idx_forwext_market_payout_seller(seller_user_id,currency,state,created_at_utc),'
            . 'KEY idx_forwext_market_payout_queue(state,created_at_utc),'
            . 'CONSTRAINT fk_forwext_market_payout_seller FOREIGN KEY(seller_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_market_payout_processor FOREIGN KEY(processed_by_user_id) REFERENCES forwext_users(user_id) ON DELETE SET NULL,'
            . "CONSTRAINT chk_forwext_market_payout_amount CHECK(amount_minor>0),"
            . "CONSTRAINT chk_forwext_market_payout_method CHECK(method_key IN ('paypal','bank_transfer')),"
            . "CONSTRAINT chk_forwext_market_payout_state CHECK(state IN ('pending','paid','rejected','cancelled'))"
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
    }

    public function verify(MigrationContext $context):MigrationVerification
    {
        $columns=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_marketplace_payout_requests' AND COLUMN_NAME IN "
            . "('request_id','seller_user_id','amount_minor','currency','method_key','destination_ciphertext','state','idempotency_key','processed_by_user_id','external_reference','decision_note','created_at_utc','updated_at_utc','processed_at_utc')"
        ));
        $indexes=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_marketplace_payout_requests' AND INDEX_NAME IN "
            . "('uq_forwext_market_payout_idempotency','idx_forwext_market_payout_seller','idx_forwext_market_payout_queue')"
        ));
        return $columns===14&&$indexes===3
            ?MigrationVerification::passed()
            :MigrationVerification::failed('Marketplace payout request schema is incomplete.');
    }
}
