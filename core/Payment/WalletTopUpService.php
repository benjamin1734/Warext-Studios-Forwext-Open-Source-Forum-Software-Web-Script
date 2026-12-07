<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;
use Throwable;

/** Provider-backed wallet credits. Only signed provider events may settle a top-up. */
final readonly class WalletTopUpService
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private PaymentRepository $payments,
        private PaymentProviderRegistry $providers,
        private WalletLedgerService $wallet,
        private PermissionAuthorizer $authorizer,
    ){}

    public function start(
        EntityId $user,int $amountMinor,string $currency,string $providerKey,string $idempotencyKey,
        string $returnPath,string $cancelPath,DateTimeImmutable $now,
    ):PaymentAttempt{
        $decision=$this->authorizer->resolve($user,PermissionKey::fromString('marketplace.purchase'));
        if(!$decision->isAllowed())throw new PermissionDeniedException($decision);
        self::assertTopUp($amountMinor,$currency,$providerKey,$idempotencyKey);
        $provider=$this->providers->require($providerKey);
        $at=self::utc($now);
        $attempt=$this->database->transaction(function()use($user,$amountMinor,$currency,$providerKey,$idempotencyKey,$at):PaymentAttempt{
            $existingTopUp=$this->database->fetchOne(new CompiledQuery(
                'SELECT topup_id,provider_key,currency,amount_minor FROM forwext_wallet_topups WHERE user_id=:user AND idempotency_key=:key LIMIT 1',
                ['user'=>$user->value(),'key'=>$idempotencyKey]
            ));
            $topUpId=$existingTopUp===null?EntityId::fromString(bin2hex(random_bytes(16))):EntityId::fromString((string)$existingTopUp['topup_id']);
            if($existingTopUp!==null&&((string)$existingTopUp['provider_key']!==$providerKey
                ||(string)$existingTopUp['currency']!==$currency||(int)$existingTopUp['amount_minor']!==$amountMinor)){
                throw new InvalidArgumentException('Wallet top-up idempotency key was reused for different details.');
            }
            if($existingTopUp===null){
                $this->database->execute(new CompiledQuery(
                    'INSERT INTO forwext_wallet_topups(topup_id,user_id,currency,amount_minor,state,idempotency_key,created_at_utc,updated_at_utc) '
                    . "VALUES(:id,:user,:currency,:amount,'pending',:key,:created,:updated)",
                    ['id'=>$topUpId->value(),'user'=>$user->value(),'currency'=>$currency,'amount'=>$amountMinor,
                        'key'=>$idempotencyKey,'created'=>self::format($at),'updated'=>self::format($at)]
                ));
            }
            $existing=$this->payments->attemptByIdempotency($topUpId,$providerKey,$idempotencyKey);
            if($existing!==null)return $existing;
            $attempt=new PaymentAttempt(
                PaymentAttempt::generateId(),$topUpId,$user,$providerKey,$idempotencyKey,$amountMinor,$currency,
                PaymentAttemptState::Pending,null,null,null,$at,$at
            );
            $this->payments->insertAttempt($attempt);
            return $attempt;
        });
        if($attempt->state!==PaymentAttemptState::Pending||$attempt->checkoutUrl!==null)return $attempt;
        try{
            $result=$provider->create(new PaymentCreateRequest(
                $attempt->attemptId,$attempt->orderId,$user,$amountMinor,$currency,$idempotencyKey,
                $returnPath,$cancelPath
            ));
        }catch(Throwable $exception){
            $this->markState($attempt->orderId,'failed',$at);
            throw new PaymentProviderException('Wallet top-up checkout could not be started.',previous:$exception);
        }
        if(!in_array($result->state,[PaymentAttemptState::Pending,PaymentAttemptState::RequiresAction],true)){
            throw new PaymentProviderException('Payment provider returned an invalid wallet top-up state.');
        }
        $updated=new PaymentAttempt(
            $attempt->attemptId,$attempt->orderId,$attempt->buyerUserId,$attempt->providerKey,$attempt->idempotencyKey,
            $attempt->amountMinor,$attempt->currency,$result->state,$result->providerReference,$result->checkoutUrl,
            $result->errorCode,$attempt->createdAt,$at
        );
        $this->payments->saveAttempt($updated);
        $this->markState($attempt->orderId,$result->state->value,$at);
        return $updated;
    }

    public function contains(EntityId $topUpId):bool
    {
        return (int)$this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_wallet_topups WHERE topup_id=:id',['id'=>$topUpId->value()]
        ))>0;
    }

    /** @return list<string> */
    public function availableProviders():array
    {
        return array_values(array_filter($this->providers->keys(),static fn(string $key):bool=>in_array($key,['stripe','paypal'],true)));
    }

    public function syncAttempt(PaymentAttempt $attempt,DateTimeImmutable $at):void
    {
        if(!$this->contains($attempt->orderId))return;
        $this->database->transaction(function()use($attempt,$at):void{
            $row=$this->database->fetchOne(new CompiledQuery(
                'SELECT user_id,currency,amount_minor,state FROM forwext_wallet_topups WHERE topup_id=:id FOR UPDATE',
                ['id'=>$attempt->orderId->value()]
            ));
            if($row===null)return;
            if(!hash_equals((string)$row['user_id'],$attempt->buyerUserId->value())
                ||!hash_equals((string)$row['currency'],$attempt->currency)||(int)$row['amount_minor']!==$attempt->amountMinor){
                throw new InvalidArgumentException('Wallet top-up does not match its provider attempt.');
            }
            $this->database->execute(new CompiledQuery(
                'UPDATE forwext_wallet_topups SET state=:state,updated_at_utc=:updated WHERE topup_id=:id',
                ['state'=>$attempt->state->value,'updated'=>self::format($at),'id'=>$attempt->orderId->value()]
            ));
            if($attempt->state===PaymentAttemptState::Paid){
                $this->wallet->post(
                    $attempt->buyerUserId,null,$attempt->currency,$attempt->amountMinor,'credit','wallet.topup',
                    $attempt->orderId->value(),substr(hash('sha256','wallet-topup:'.$attempt->orderId->value()),0,32),
                    'Wallet top-up',$at
                );
            }elseif($attempt->state===PaymentAttemptState::Refunded){
                if($this->wallet->balance($attempt->buyerUserId,$attempt->currency)<$attempt->amountMinor){
                    $this->database->execute(new CompiledQuery(
                        "UPDATE forwext_wallet_topups SET state='reconciliation_required',updated_at_utc=:updated WHERE topup_id=:id",
                        ['updated'=>self::format($at),'id'=>$attempt->orderId->value()]
                    ));
                    return;
                }
                $this->wallet->post(
                    $attempt->buyerUserId,null,$attempt->currency,-$attempt->amountMinor,'reversal','wallet.refund',
                    $attempt->orderId->value(),substr(hash('sha256','wallet-topup-refund:'.$attempt->orderId->value()),0,32),
                    'Wallet top-up refund',$at
                );
            }
        });
    }

    public function status(EntityId $user,EntityId $topUpId):?string
    {
        $row=$this->database->fetchOne(new CompiledQuery(
            'SELECT state FROM forwext_wallet_topups WHERE topup_id=:id AND user_id=:user LIMIT 1',
            ['id'=>$topUpId->value(),'user'=>$user->value()]
        ));
        return $row===null?null:(string)$row['state'];
    }

    private function markState(EntityId $id,string $state,DateTimeImmutable $at):void
    {
        $this->database->execute(new CompiledQuery(
            'UPDATE forwext_wallet_topups SET state=:state,updated_at_utc=:updated WHERE topup_id=:id',
            ['state'=>$state,'updated'=>self::format($at),'id'=>$id->value()]
        ));
    }

    private static function assertTopUp(int $amount,string $currency,string $provider,string $key):void
    {
        if($amount<500||$amount>50000000)throw new InvalidArgumentException('Top-up must be between 5.00 and 500,000.00.');
        if(!in_array($currency,['TRY','EUR','USD'],true))throw new InvalidArgumentException('Wallet top-up currency is not supported.');
        if(!in_array($provider,['stripe','paypal'],true))throw new InvalidArgumentException('Wallet top-ups currently support Stripe and PayPal.');
        if(preg_match('/^[a-f0-9]{32}$/D',$key)!==1)throw new InvalidArgumentException('Wallet top-up idempotency key is invalid.');
    }

    private static function utc(DateTimeImmutable $at):DateTimeImmutable{return $at->setTimezone(new DateTimeZone('UTC'));}
    private static function format(DateTimeImmutable $at):string{return self::utc($at)->format('Y-m-d H:i:s.u');}
}
