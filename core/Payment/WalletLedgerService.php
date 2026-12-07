<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

/** Immutable, idempotent balance ledger. Provider callbacks must be verified before crediting. */
final readonly class WalletLedgerService
{
    public function __construct(private TransactionalQueryExecutor $database){}

    /**
     * @return array{entry_id:string,balance_minor:int,amount_minor:int,currency:string,entry_type:string}
     */
    public function post(
        EntityId $user,
        ?EntityId $actor,
        string $currency,
        int $amountMinor,
        string $entryType,
        string $sourceType,
        ?string $sourceReference,
        string $idempotencyKey,
        string $description,
        DateTimeImmutable $at,
    ):array{
        self::assertInput($currency,$amountMinor,$entryType,$sourceType,$sourceReference,$idempotencyKey,$description);
        $at=$at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        return $this->database->transaction(function()use(
            $user,$actor,$currency,$amountMinor,$entryType,$sourceType,$sourceReference,$idempotencyKey,$description,$at
        ):array{
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_wallet_accounts(user_id,currency,balance_minor,created_at_utc,updated_at_utc) '
                . 'VALUES(:user,:currency,0,:created,:updated) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)',
                ['user'=>$user->value(),'currency'=>$currency,'created'=>$at,'updated'=>$at]
            ));
            $account=$this->database->fetchOne(new CompiledQuery(
                'SELECT balance_minor FROM forwext_wallet_accounts WHERE user_id=:user AND currency=:currency FOR UPDATE',
                ['user'=>$user->value(),'currency'=>$currency]
            ));
            if($account===null)throw new InvalidArgumentException('Wallet account could not be locked.');

            $existing=$this->database->fetchOne(new CompiledQuery(
                'SELECT entry_id,amount_minor,balance_after_minor,entry_type,source_type,source_reference '
                . 'FROM forwext_wallet_entries WHERE user_id=:user AND currency=:currency AND idempotency_key=:key LIMIT 1',
                ['user'=>$user->value(),'currency'=>$currency,'key'=>$idempotencyKey]
            ));
            if($existing!==null){
                if((int)$existing['amount_minor']!==$amountMinor||(string)$existing['entry_type']!==$entryType
                    ||(string)$existing['source_type']!==$sourceType
                    ||($existing['source_reference']===null?null:(string)$existing['source_reference'])!==$sourceReference){
                    throw new InvalidArgumentException('Wallet idempotency key was reused for a different operation.');
                }
                return [
                    'entry_id'=>(string)$existing['entry_id'],'balance_minor'=>(int)$existing['balance_after_minor'],
                    'amount_minor'=>(int)$existing['amount_minor'],'currency'=>$currency,'entry_type'=>$entryType,
                ];
            }

            if($sourceReference!==null){
                $bySource=$this->database->fetchOne(new CompiledQuery(
                    'SELECT entry_id,amount_minor,balance_after_minor,entry_type,idempotency_key FROM forwext_wallet_entries '
                    . 'WHERE user_id=:user AND currency=:currency AND source_type=:source AND source_reference=:reference LIMIT 1',
                    ['user'=>$user->value(),'currency'=>$currency,'source'=>$sourceType,'reference'=>$sourceReference]
                ));
                if($bySource!==null){
                    if((int)$bySource['amount_minor']!==$amountMinor||(string)$bySource['entry_type']!==$entryType){
                        throw new InvalidArgumentException('Wallet source reference conflicts with an existing operation.');
                    }
                    return [
                        'entry_id'=>(string)$bySource['entry_id'],'balance_minor'=>(int)$bySource['balance_after_minor'],
                        'amount_minor'=>(int)$bySource['amount_minor'],'currency'=>$currency,'entry_type'=>$entryType,
                    ];
                }
            }

            $balance=(int)$account['balance_minor'];
            if($amountMinor<0&&$balance<-$amountMinor)throw new InvalidArgumentException('Wallet balance is insufficient.');
            if($amountMinor>0&&$balance>PHP_INT_MAX-$amountMinor)throw new InvalidArgumentException('Wallet balance limit exceeded.');
            $next=$balance+$amountMinor;
            if($next<0)throw new InvalidArgumentException('Wallet balance cannot become negative.');
            $entryId=bin2hex(random_bytes(16));
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_wallet_entries '
                . '(entry_id,user_id,actor_user_id,currency,amount_minor,balance_after_minor,entry_type,source_type,source_reference,idempotency_key,description,created_at_utc) '
                . 'VALUES(:entry,:user,:actor,:currency,:amount,:balance,:type,:source,:reference,:key,:description,:created)',
                [
                    'entry'=>$entryId,'user'=>$user->value(),'actor'=>$actor?->value(),'currency'=>$currency,
                    'amount'=>$amountMinor,'balance'=>$next,'type'=>$entryType,'source'=>$sourceType,
                    'reference'=>$sourceReference,'key'=>$idempotencyKey,'description'=>$description,'created'=>$at,
                ]
            ));
            $this->database->execute(new CompiledQuery(
                'UPDATE forwext_wallet_accounts SET balance_minor=:balance,updated_at_utc=:updated '
                . 'WHERE user_id=:user AND currency=:currency',
                ['balance'=>$next,'updated'=>$at,'user'=>$user->value(),'currency'=>$currency]
            ));
            return ['entry_id'=>$entryId,'balance_minor'=>$next,'amount_minor'=>$amountMinor,'currency'=>$currency,'entry_type'=>$entryType];
        });
    }

    public function balance(EntityId $user,string $currency):int
    {
        self::assertCurrency($currency);
        return (int)$this->database->fetchValue(new CompiledQuery(
            'SELECT balance_minor FROM forwext_wallet_accounts WHERE user_id=:user AND currency=:currency',
            ['user'=>$user->value(),'currency'=>$currency]
        ));
    }

    /** @return list<array{currency:string,balance_minor:int,updated_at_utc:string}> */
    public function balances(EntityId $user):array
    {
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT currency,balance_minor,updated_at_utc FROM forwext_wallet_accounts WHERE user_id=:user ORDER BY currency',
            ['user'=>$user->value()]
        ));
        return array_map(static fn(array $row):array=>[
            'currency'=>(string)$row['currency'],'balance_minor'=>(int)$row['balance_minor'],
            'updated_at_utc'=>(string)$row['updated_at_utc'],
        ],$rows);
    }

    /** @return list<array{entry_id:string,currency:string,amount_minor:int,balance_after_minor:int,entry_type:string,source_type:string,source_reference:?string,description:string,created_at_utc:string}> */
    public function entries(EntityId $user,?string $currency=null,int $limit=50):array
    {
        if($limit<1||$limit>100)throw new InvalidArgumentException('Wallet history page size is invalid.');
        if($currency!==null)self::assertCurrency($currency);
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT entry_id,currency,amount_minor,balance_after_minor,entry_type,source_type,source_reference,description,created_at_utc '
            . 'FROM forwext_wallet_entries WHERE user_id=:user'.($currency===null?'':' AND currency=:currency')
            . ' ORDER BY created_at_utc DESC,entry_id DESC LIMIT '.$limit,
            $currency===null?['user'=>$user->value()]:['user'=>$user->value(),'currency'=>$currency]
        ));
        return array_map(static fn(array $row):array=>[
            'entry_id'=>(string)$row['entry_id'],'currency'=>(string)$row['currency'],
            'amount_minor'=>(int)$row['amount_minor'],'balance_after_minor'=>(int)$row['balance_after_minor'],
            'entry_type'=>(string)$row['entry_type'],'source_type'=>(string)$row['source_type'],
            'source_reference'=>$row['source_reference']===null?null:(string)$row['source_reference'],
            'description'=>(string)$row['description'],'created_at_utc'=>(string)$row['created_at_utc'],
        ],$rows);
    }

    private static function assertInput(string $currency,int $amount,string $type,string $source,?string $reference,string $key,string $description):void
    {
        self::assertCurrency($currency);
        if($amount===0||$amount===PHP_INT_MIN)throw new InvalidArgumentException('Wallet amount is invalid.');
        if(!in_array($type,['credit','debit','reversal'],true)||($type==='credit'&&$amount<0)||($type==='debit'&&$amount>0)){
            throw new InvalidArgumentException('Wallet entry type does not match the signed amount.');
        }
        if(preg_match('/^[a-z][a-z0-9._-]{1,31}$/D',$source)!==1)throw new InvalidArgumentException('Wallet source type is invalid.');
        if($reference!==null&&(trim($reference)===''||strlen($reference)>190))throw new InvalidArgumentException('Wallet source reference is invalid.');
        if(preg_match('/^[a-f0-9]{32}$/D',$key)!==1)throw new InvalidArgumentException('Wallet idempotency key is invalid.');
        if(trim($description)===''||strlen($description)>500)throw new InvalidArgumentException('Wallet description is invalid.');
    }

    private static function assertCurrency(string $currency):void
    {
        if(preg_match('/^[A-Z]{3}$/D',$currency)!==1)throw new InvalidArgumentException('Wallet currency is invalid.');
    }
}
