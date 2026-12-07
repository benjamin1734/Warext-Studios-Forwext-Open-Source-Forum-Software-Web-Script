<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Backfills seller accounting entries for orders paid before the ledger shipped. */
final readonly class BackfillMarketplaceSellerLedger implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261203130000_marketplace_seller_ledger_backfill');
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
            'INSERT IGNORE INTO forwext_marketplace_seller_ledger '
            . '(entry_id,order_id,seller_user_id,buyer_user_id,entry_type,amount_minor,currency,created_at_utc) '
            . "SELECT LEFT(SHA2(CONCAT(o.order_id,'|seller-ledger|sale'),256),32),o.order_id,o.seller_user_id,o.buyer_user_id,"
            . "'sale',o.total_minor,o.currency,COALESCE((SELECT h.created_at_utc FROM forwext_marketplace_order_history h "
            . "WHERE h.order_id=o.order_id AND h.to_payment_state='paid' ORDER BY h.created_at_utc,h.history_id LIMIT 1),o.updated_at_utc) "
            . "FROM forwext_marketplace_orders o WHERE o.payment_state IN ('paid','refunded')"
        ));
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_marketplace_seller_ledger '
            . '(entry_id,order_id,seller_user_id,buyer_user_id,entry_type,amount_minor,currency,created_at_utc) '
            . "SELECT LEFT(SHA2(CONCAT(o.order_id,'|seller-ledger|refund'),256),32),o.order_id,o.seller_user_id,o.buyer_user_id,"
            . "'refund',-CAST(o.total_minor AS SIGNED),o.currency,COALESCE((SELECT h.created_at_utc FROM forwext_marketplace_order_history h "
            . "WHERE h.order_id=o.order_id AND h.to_payment_state='refunded' ORDER BY h.created_at_utc,h.history_id LIMIT 1),o.updated_at_utc) "
            . "FROM forwext_marketplace_orders o WHERE o.payment_state='refunded'"
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $unposted = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_marketplace_orders o WHERE "
            . "(o.payment_state IN ('paid','refunded') AND NOT EXISTS "
            . "(SELECT 1 FROM forwext_marketplace_seller_ledger l WHERE l.order_id=o.order_id AND l.entry_type='sale')) "
            . "OR (o.payment_state='refunded' AND NOT EXISTS "
            . "(SELECT 1 FROM forwext_marketplace_seller_ledger l WHERE l.order_id=o.order_id AND l.entry_type='refund'))"
        ));

        return $unposted === 0
            ? MigrationVerification::passed()
            : MigrationVerification::failed(sprintf(
                'Marketplace seller ledger backfill left %d paid/refunded orders unposted.',
                $unposted,
            ));
    }
}
