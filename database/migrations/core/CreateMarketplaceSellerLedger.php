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

final readonly class CreateMarketplaceSellerLedger implements Migration, CompatibleMigrationFingerprint
{
    private const PREVIOUS_FINGERPRINT = '33056a8860e41720cffdb493da72f7ef7c660f257d32effbfe50631aa3885dc8';

    public function id():MigrationId{return MigrationId::fromString('20261203120000_marketplace_seller_ledger');}
    public function owner():MigrationOwner{return MigrationOwner::core();}
    public function isIdempotent():bool{return true;}
    public function isTransactional():bool{return false;}
    public function compatibleFingerprints():array{return [self::PREVIOUS_FINGERPRINT];}

    public function up(MigrationContext $context):void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_marketplace_seller_ledger ('
            . 'entry_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'order_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'seller_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'buyer_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'entry_type VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'amount_minor BIGINT NOT NULL,currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'created_at_utc DATETIME(6) NOT NULL,PRIMARY KEY(entry_id),'
            . 'UNIQUE KEY uq_forwext_market_seller_ledger_order_type(order_id,entry_type),'
            . 'KEY idx_forwext_market_seller_ledger_balance(seller_user_id,currency,created_at_utc),'
            . 'CONSTRAINT fk_forwext_market_seller_ledger_order FOREIGN KEY(order_id) '
            . 'REFERENCES forwext_marketplace_orders(order_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_market_seller_ledger_seller FOREIGN KEY(seller_user_id) '
            . 'REFERENCES forwext_users(user_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_market_seller_ledger_buyer FOREIGN KEY(buyer_user_id) '
            . 'REFERENCES forwext_users(user_id) ON DELETE RESTRICT,'
            . "CONSTRAINT chk_forwext_market_seller_ledger_type CHECK(entry_type IN ('sale','refund'))"
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));

    }

    public function verify(MigrationContext $context):MigrationVerification
    {
        $columns=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_marketplace_seller_ledger' AND COLUMN_NAME IN "
            . "('entry_id','order_id','seller_user_id','buyer_user_id','entry_type','amount_minor','currency','created_at_utc')"
        ));
        $index=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_NAME='forwext_marketplace_seller_ledger' AND INDEX_NAME='uq_forwext_market_seller_ledger_order_type'"
        ));
        return $columns===8&&$index===1?MigrationVerification::passed():MigrationVerification::failed('Marketplace seller ledger schema is incomplete.');
    }
}
