<?php

declare(strict_types=1);

namespace Forwext\Core\Marketplace;

use DateTimeImmutable;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Payment\PaymentOrderRefundedListener;
use InvalidArgumentException;

/** Records gross seller proceeds and full-refund reversals in minor currency units. */
final readonly class MarketplaceSellerLedgerService implements PaymentOrderRefundedListener
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private MarketplacePurchaseRepository $orders,
    ){}

    public function recordSale(MarketplaceOrder $order,DateTimeImmutable $at):void
    {
        if($order->paymentState!==MarketplacePaymentState::Paid||$order->state===MarketplaceOrderState::Cancelled){
            throw new InvalidArgumentException('Only paid, non-cancelled orders can be posted to the seller ledger.');
        }
        $this->insertEntry($order,'sale',$order->totalMinor,$at);
    }

    public function grossBalance(EntityId $seller,string $currency):int
    {
        if(preg_match('/^[A-Z]{3}$/D',$currency)!==1){
            throw new InvalidArgumentException('Seller ledger currency is invalid.');
        }
        return (int)$this->database->fetchValue(new CompiledQuery(
            'SELECT COALESCE(SUM(amount_minor),0) FROM forwext_marketplace_seller_ledger '
            . 'WHERE seller_user_id=:seller AND currency=:currency',
            ['seller'=>$seller->value(),'currency'=>$currency]
        ));
    }

    /** @return list<array{currency:string,amount_minor:int}> */
    public function grossBalancesForSeller(EntityId $seller):array
    {
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT currency,SUM(amount_minor) AS amount_minor FROM forwext_marketplace_seller_ledger '
            . 'WHERE seller_user_id=:seller GROUP BY currency ORDER BY currency',
            ['seller'=>$seller->value()]
        ));
        return array_map(static fn(array $row):array=>[
            'currency'=>(string)$row['currency'],'amount_minor'=>(int)$row['amount_minor'],
        ],$rows);
    }

    /** @return list<array{entry_id:string,order_id:string,entry_type:string,amount_minor:int,currency:string,created_at_utc:string}> */
    public function entriesForSeller(EntityId $seller,int $limit=50):array
    {
        if($limit<1||$limit>100)throw new InvalidArgumentException('Seller ledger page size is invalid.');
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT entry_id,order_id,entry_type,amount_minor,currency,created_at_utc '
            . 'FROM forwext_marketplace_seller_ledger WHERE seller_user_id=:seller '
            . 'ORDER BY created_at_utc DESC,entry_id DESC LIMIT '.$limit,
            ['seller'=>$seller->value()]
        ));
        return array_map(static fn(array $row):array=>[
            'entry_id'=>(string)$row['entry_id'],'order_id'=>(string)$row['order_id'],
            'entry_type'=>(string)$row['entry_type'],'amount_minor'=>(int)$row['amount_minor'],
            'currency'=>(string)$row['currency'],'created_at_utc'=>(string)$row['created_at_utc'],
        ],$rows);
    }

    public function onOrderRefunded(EntityId $orderId,DateTimeImmutable $at):void
    {
        $this->database->transaction(function()use($orderId,$at):void{
            $order=$this->orders->order($orderId,true)
                ??throw new InvalidArgumentException('Marketplace order was not found for seller ledger refund.');
            if($order->paymentState!==MarketplacePaymentState::Refunded){
                throw new InvalidArgumentException('Seller ledger refund requires a fully refunded order.');
            }
            $this->insertEntry($order,'refund',-$order->totalMinor,$at);
        });
    }

    private function insertEntry(MarketplaceOrder $order,string $type,int $amount,DateTimeImmutable $at):void
    {
        // Serialize sale/refund postings with seller payout reservations. The payout
        // workflow locks this same account row before reading proceeds.
        $seller=$this->database->fetchOne(new CompiledQuery(
            'SELECT user_id FROM forwext_users WHERE user_id=:seller FOR UPDATE',
            ['seller'=>$order->sellerUserId->value()]
        ));
        if($seller===null)throw new InvalidArgumentException('Seller account is unavailable for ledger posting.');
        $existing=$this->database->fetchValue(new CompiledQuery(
            'SELECT amount_minor FROM forwext_marketplace_seller_ledger '
            . 'WHERE order_id=:order_id AND entry_type=:entry_type',
            ['order_id'=>$order->orderId->value(),'entry_type'=>$type]
        ));
        if($existing!==null){
            if((int)$existing!==$amount){
                throw new InvalidArgumentException('Seller ledger entry conflicts with the order snapshot.');
            }
            return;
        }
        $this->database->execute(new CompiledQuery(
            'INSERT INTO forwext_marketplace_seller_ledger '
            . '(entry_id,order_id,seller_user_id,buyer_user_id,entry_type,amount_minor,currency,created_at_utc) '
            . 'VALUES (:entry_id,:order_id,:seller,:buyer,:entry_type,:amount,:currency,:created_at)',
            [
                'entry_id'=>bin2hex(random_bytes(16)),'order_id'=>$order->orderId->value(),
                'seller'=>$order->sellerUserId->value(),'buyer'=>$order->buyerUserId->value(),
                'entry_type'=>$type,'amount'=>$amount,'currency'=>$order->currency,
                'created_at'=>$at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
            ]
        ));
    }
}
