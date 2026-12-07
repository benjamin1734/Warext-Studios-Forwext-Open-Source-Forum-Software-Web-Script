<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;

/** Read-only checks that compare provider attempts, Marketplace orders and seller-ledger entries. */
final readonly class PaymentReconciliationReportService
{
    public function __construct(private QueryExecutor $database)
    {
    }

    /**
     * @return array{issues:list<array{kind:string,order_number:string,order_id:string,attempt_id:?string,detail:string}>,issue_count:int,limited:bool}
     */
    public function snapshot(int $limit = 100): array
    {
        if ($limit < 1 || $limit > 250) {
            throw new \InvalidArgumentException('Payment reconciliation report limit is invalid.');
        }

        $rows = $this->database->fetchAll(new CompiledQuery(
            "SELECT issue_kind,order_number,order_id,attempt_id,detail FROM ("
            . "SELECT 'attempt_order_state' AS issue_kind,o.order_number,o.order_id,a.attempt_id,"
            . "CONCAT('provider=',a.state,', order=',o.payment_state) AS detail,o.updated_at_utc AS sort_at "
            . 'FROM forwext_payment_attempts a INNER JOIN forwext_marketplace_orders o ON o.order_id=a.order_id '
            . "WHERE a.attempt_id=(SELECT latest.attempt_id FROM forwext_payment_attempts latest "
            . 'WHERE latest.order_id=o.order_id ORDER BY latest.created_at_utc DESC,latest.attempt_id DESC LIMIT 1) '
            . "AND o.payment_state IN ('paid','refunded') AND a.state<>o.payment_state "
            . "UNION ALL "
            . "SELECT 'missing_paid_attempt',o.order_number,o.order_id,NULL,'order is paid without a paid provider attempt',o.updated_at_utc "
            . "FROM forwext_marketplace_orders o WHERE o.payment_state='paid' AND NOT EXISTS "
            . "(SELECT 1 FROM forwext_payment_attempts a WHERE a.order_id=o.order_id AND a.state='paid') "
            . "UNION ALL "
            . "SELECT 'missing_refunded_attempt',o.order_number,o.order_id,NULL,'order is refunded without a refunded provider attempt',o.updated_at_utc "
            . "FROM forwext_marketplace_orders o WHERE o.payment_state='refunded' AND NOT EXISTS "
            . "(SELECT 1 FROM forwext_payment_attempts a WHERE a.order_id=o.order_id AND a.state='refunded') "
            . "UNION ALL "
            . "SELECT 'refund_pending',o.order_number,o.order_id,a.attempt_id,"
            . "CONCAT('provider refund=',r.state,', amount_minor=',r.amount_minor),r.updated_at_utc "
            . 'FROM forwext_payment_refunds r INNER JOIN forwext_payment_attempts a ON a.attempt_id=r.attempt_id '
            . 'INNER JOIN forwext_marketplace_orders o ON o.order_id=a.order_id '
            . "WHERE r.state='pending' "
            . "UNION ALL "
            . "SELECT 'refund_amount_mismatch',o.order_number,o.order_id,a.attempt_id,"
            . "CONCAT('successful refund total=',COALESCE(SUM(r.amount_minor),0),', order total=',o.total_minor),o.updated_at_utc "
            . 'FROM forwext_marketplace_orders o INNER JOIN forwext_payment_attempts a ON a.order_id=o.order_id '
            . "LEFT JOIN forwext_payment_refunds r ON r.attempt_id=a.attempt_id AND r.state='succeeded' "
            . "WHERE o.payment_state='refunded' AND a.attempt_id=(SELECT latest.attempt_id FROM forwext_payment_attempts latest "
            . 'WHERE latest.order_id=o.order_id ORDER BY latest.created_at_utc DESC,latest.attempt_id DESC LIMIT 1) '
            . "GROUP BY o.order_number,o.order_id,a.attempt_id,o.total_minor,o.updated_at_utc "
            . "HAVING COALESCE(SUM(r.amount_minor),0)<>o.total_minor "
            . "UNION ALL "
            . "SELECT 'seller_ledger_mismatch',o.order_number,o.order_id,NULL,'sale ledger entry is missing or differs from the order total/currency/seller',o.updated_at_utc "
            . 'FROM forwext_marketplace_orders o LEFT JOIN forwext_marketplace_seller_ledger l '
            . "ON l.order_id=o.order_id AND l.entry_type='sale' "
            . "WHERE o.payment_state IN ('paid','refunded') AND (l.entry_id IS NULL OR l.amount_minor<>o.total_minor "
            . 'OR l.currency<>o.currency OR l.seller_user_id<>o.seller_user_id) '
            . "UNION ALL "
            . "SELECT 'seller_refund_mismatch',o.order_number,o.order_id,NULL,'refund ledger entry is missing or differs from the order total/currency/seller',o.updated_at_utc "
            . 'FROM forwext_marketplace_orders o LEFT JOIN forwext_marketplace_seller_ledger l '
            . "ON l.order_id=o.order_id AND l.entry_type='refund' "
            . "WHERE o.payment_state='refunded' AND (l.entry_id IS NULL OR l.amount_minor<>-CAST(o.total_minor AS SIGNED) "
            . 'OR l.currency<>o.currency OR l.seller_user_id<>o.seller_user_id) '
            . ') reconciliation_issues ORDER BY sort_at DESC,order_id DESC LIMIT ' . ($limit + 1)
        ));

        $limited = count($rows) > $limit;
        if ($limited) {
            $rows = array_slice($rows, 0, $limit);
        }
        $issues = array_map(static fn (array $row): array => [
            'kind' => (string) $row['issue_kind'],
            'order_number' => (string) $row['order_number'],
            'order_id' => (string) $row['order_id'],
            'attempt_id' => is_string($row['attempt_id'] ?? null) ? $row['attempt_id'] : null,
            'detail' => (string) $row['detail'],
        ], $rows);

        return ['issues' => $issues, 'issue_count' => count($issues), 'limited' => $limited];
    }
}
