<?php

declare(strict_types=1);

namespace Forwext\Core\Marketplace;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Audit\AuditAction;
use Forwext\Core\Audit\AuditEvent;
use Forwext\Core\Audit\AuditRecorder;
use Forwext\Core\Audit\AuditRequestId;
use Forwext\Core\Audit\AuditScope;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Security\Secret\SecretCipher;
use InvalidArgumentException;

/** Seller requests are reserved against gross proceeds and are settled manually by authorized staff. */
final readonly class MarketplaceSellerPayoutService
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private PermissionAuthorizer $authorizer,
        private SecretCipher $cipher,
        private AuditRecorder $audit,
    ){}

    /** @return array{balances:list<array{currency:string,gross_minor:int,reserved_minor:int,available_minor:int}>,requests:list<array<string,mixed>>} */
    public function sellerSnapshot(EntityId $seller):array
    {
        $this->require($seller,'marketplace.listing.manage_own');
        return ['balances'=>$this->balancesFor($seller),'requests'=>$this->sellerRequests($seller)];
    }

    public function request(
        EntityId $seller,int $amountMinor,string $currency,string $method,string $destination,
        string $idempotencyKey,DateTimeImmutable $now,?AuditRequestId $requestId=null,
    ):string{
        $this->require($seller,'marketplace.listing.manage_own');
        self::assertRequest($amountMinor,$currency,$method,$destination,$idempotencyKey);
        $encrypted=$this->cipher->encrypt($method."\n".$destination);
        $at=self::utc($now)->format('Y-m-d H:i:s.u');
        return $this->database->transaction(function()use($seller,$amountMinor,$currency,$method,$destination,$encrypted,$idempotencyKey,$at,$now,$requestId):string{
            $locked=$this->database->fetchOne(new CompiledQuery(
                'SELECT user_id FROM forwext_users WHERE user_id=:seller FOR UPDATE', ['seller'=>$seller->value()]
            ));
            if($locked===null)throw new InvalidArgumentException('Seller account is unavailable.');
            $existing=$this->database->fetchOne(new CompiledQuery(
                'SELECT request_id,amount_minor,currency,method_key,destination_ciphertext FROM forwext_marketplace_payout_requests '
                . 'WHERE seller_user_id=:seller AND idempotency_key=:key LIMIT 1',
                ['seller'=>$seller->value(),'key'=>$idempotencyKey]
            ));
            if($existing!==null){
                $plain=$this->cipher->decrypt((string)$existing['destination_ciphertext']);
                if((int)$existing['amount_minor']!==$amountMinor||(string)$existing['currency']!==$currency
                    ||(string)$existing['method_key']!==$method||!hash_equals($plain,$method."\n".$destination)){
                    throw new InvalidArgumentException('Payout idempotency key was already used for another request.');
                }
                return (string)$existing['request_id'];
            }
            // Lock each proceeds row while validating/reserving it. Seller sales and
            // refunds create ledger rows, so a seller-row lock alone cannot serialize
            // payout requests against each other or the ledger's append-only writes.
            $this->database->fetchAll(new CompiledQuery(
                'SELECT entry_id FROM forwext_marketplace_seller_ledger WHERE seller_user_id=:seller AND currency=:currency FOR UPDATE',
                ['seller'=>$seller->value(),'currency'=>$currency]
            ));
            $balance=$this->availableMinor($seller,$currency);
            if($amountMinor>$balance)throw new InvalidArgumentException('Requested amount exceeds available seller proceeds.');
            $request=bin2hex(random_bytes(16));
            $event=new AuditEvent(
                AuditEvent::generateId(),AuditScope::Administration,$seller,
                AuditAction::fromString('marketplace.payout.request'),
                'marketplace.payout',$request,null,'marketplace.payout.request',
                $requestId??AuditRequestId::generate(),[],
                ['amount_minor'=>$amountMinor,'currency'=>$currency,'method'=>$method,'state'=>'pending'],self::utc($now)
            );
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_marketplace_payout_requests '
                . '(request_id,seller_user_id,amount_minor,currency,method_key,destination_ciphertext,state,idempotency_key,created_at_utc,updated_at_utc) '
                . "VALUES(:id,:seller,:amount,:currency,:method,:destination,'pending',:key,:created,:updated)",
                ['id'=>$request,'seller'=>$seller->value(),'amount'=>$amountMinor,'currency'=>$currency,'method'=>$method,
                    'destination'=>$encrypted,'key'=>$idempotencyKey,'created'=>$at,'updated'=>$at]
            ));
            $this->audit->append($event);
            return $request;
        });
    }

    /** @return array{requests:list<array<string,mixed>>} */
    public function managementSnapshot(EntityId $actor,int $limit=100):array
    {
        $this->require($actor,'payment.manage');
        if($limit<1||$limit>200)throw new InvalidArgumentException('Payout management page size is invalid.');
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT p.request_id,p.seller_user_id,u.username,p.amount_minor,p.currency,p.method_key,p.destination_ciphertext,'
            . 'p.state,p.external_reference,p.decision_note,p.created_at_utc,p.processed_at_utc '
            . 'FROM forwext_marketplace_payout_requests p INNER JOIN forwext_users u ON u.user_id=p.seller_user_id '
            . 'ORDER BY CASE WHEN p.state=\'pending\' THEN 0 ELSE 1 END,p.created_at_utc DESC LIMIT '.$limit
        ));
        return ['requests'=>array_map(function(array $row):array{
            $secret=$this->cipher->decrypt((string)$row['destination_ciphertext']);
            $parts=explode("\n",$secret,2);
            return [
                'request_id'=>(string)$row['request_id'],'seller_user_id'=>(string)$row['seller_user_id'],
                'username'=>(string)$row['username'],'amount_minor'=>(int)$row['amount_minor'],
                'currency'=>(string)$row['currency'],'method'=>(string)$row['method_key'],
                'destination'=>$parts[1]??'','state'=>(string)$row['state'],
                'external_reference'=>$row['external_reference']===null?null:(string)$row['external_reference'],
                'decision_note'=>$row['decision_note']===null?null:(string)$row['decision_note'],
                'created_at_utc'=>(string)$row['created_at_utc'],
                'processed_at_utc'=>$row['processed_at_utc']===null?null:(string)$row['processed_at_utc'],
            ];
        },$rows)];
    }

    public function markPaid(EntityId $actor,string $requestId,string $externalReference,DateTimeImmutable $now,?AuditRequestId $auditRequestId=null):void
    {
        $this->decide($actor,$requestId,'paid',trim($externalReference),null,$now,$auditRequestId);
    }

    public function reject(EntityId $actor,string $requestId,string $reason,DateTimeImmutable $now,?AuditRequestId $auditRequestId=null):void
    {
        $this->decide($actor,$requestId,'rejected',null,trim($reason),$now,$auditRequestId);
    }

    /** @return list<array{currency:string,gross_minor:int,reserved_minor:int,available_minor:int}> */
    private function balancesFor(EntityId $seller):array
    {
        $rows=$this->database->fetchAll(new CompiledQuery(
            'SELECT currency,SUM(amount_minor) AS gross_minor FROM forwext_marketplace_seller_ledger '
            . 'WHERE seller_user_id=:seller GROUP BY currency ORDER BY currency',['seller'=>$seller->value()]
        ));
        $balances=[];
        foreach($rows as $row){
            $currency=(string)$row['currency'];$gross=(int)$row['gross_minor'];
            $reserved=$this->reservedMinor($seller,$currency);
            $balances[]=['currency'=>$currency,'gross_minor'=>$gross,'reserved_minor'=>$reserved,'available_minor'=>max(0,$gross-$reserved)];
        }
        return $balances;
    }

    private function availableMinor(EntityId $seller,string $currency):int
    {
        $gross=(int)$this->database->fetchValue(new CompiledQuery(
            'SELECT COALESCE(SUM(amount_minor),0) FROM forwext_marketplace_seller_ledger WHERE seller_user_id=:seller AND currency=:currency',
            ['seller'=>$seller->value(),'currency'=>$currency]
        ));
        return max(0,$gross-$this->reservedMinor($seller,$currency));
    }

    private function reservedMinor(EntityId $seller,string $currency):int
    {
        return (int)$this->database->fetchValue(new CompiledQuery(
            "SELECT COALESCE(SUM(amount_minor),0) FROM forwext_marketplace_payout_requests "
            . "WHERE seller_user_id=:seller AND currency=:currency AND state IN ('pending','paid')",
            ['seller'=>$seller->value(),'currency'=>$currency]
        ));
    }

    /** @return list<array<string,mixed>> */
    private function sellerRequests(EntityId $seller):array
    {
        return $this->database->fetchAll(new CompiledQuery(
            'SELECT request_id,amount_minor,currency,method_key,state,external_reference,decision_note,created_at_utc,processed_at_utc '
            . 'FROM forwext_marketplace_payout_requests WHERE seller_user_id=:seller ORDER BY created_at_utc DESC LIMIT 100',
            ['seller'=>$seller->value()]
        ));
    }

    private function decide(EntityId $actor,string $requestId,string $state,?string $reference,?string $note,DateTimeImmutable $now,?AuditRequestId $auditRequestId):void
    {
        $this->require($actor,'payment.manage');
        if(preg_match('/^[a-f0-9]{32}$/D',$requestId)!==1)throw new InvalidArgumentException('Payout request id is invalid.');
        if($state==='paid'&&($reference===null||$reference===''||strlen($reference)>190))throw new InvalidArgumentException('External transfer reference is required.');
        if($state==='rejected'&&($note===null||$note===''||strlen($note)>500))throw new InvalidArgumentException('A rejection reason is required.');
        $at=self::utc($now)->format('Y-m-d H:i:s.u');
        $this->database->transaction(function()use($actor,$requestId,$state,$reference,$note,$at,$now,$auditRequestId):void{
            $row=$this->database->fetchOne(new CompiledQuery(
                'SELECT seller_user_id,amount_minor,currency,state FROM forwext_marketplace_payout_requests WHERE request_id=:id FOR UPDATE',
                ['id'=>$requestId]
            ));
            if($row===null||(string)$row['state']!=='pending')throw new InvalidArgumentException('Pending payout request was not found.');
            $event=new AuditEvent(
                AuditEvent::generateId(),AuditScope::Administration,$actor,
                AuditAction::fromString('marketplace.payout.'.$state),
                'marketplace.payout',$requestId,null,'marketplace.payout.'.$state,
                $auditRequestId??AuditRequestId::generate(),
                ['state'=>'pending'],['state'=>$state,'amount_minor'=>(int)$row['amount_minor'],'currency'=>(string)$row['currency']],self::utc($now)
            );
            $this->database->execute(new CompiledQuery(
                'UPDATE forwext_marketplace_payout_requests SET state=:state,processed_by_user_id=:actor,external_reference=:reference,'
                . 'decision_note=:note,updated_at_utc=:updated,processed_at_utc=:processed WHERE request_id=:id AND state=\'pending\'',
                ['state'=>$state,'actor'=>$actor->value(),'reference'=>$reference,'note'=>$note,'updated'=>$at,'processed'=>$at,'id'=>$requestId]
            ));
            $this->audit->append($event);
        });
    }

    private function require(EntityId $actor,string $permission):void
    {
        $decision=$this->authorizer->resolve($actor,PermissionKey::fromString($permission));
        if(!$decision->isAllowed())throw new PermissionDeniedException($decision);
    }

    private static function assertRequest(int $amount,string $currency,string $method,string $destination,string $key):void
    {
        if($amount<5000||$amount>50000000)throw new InvalidArgumentException('Payout amount is outside the supported limits.');
        if(!in_array($currency,['TRY','EUR','USD'],true))throw new InvalidArgumentException('Payout currency is unsupported.');
        if(!in_array($method,['paypal','bank_transfer'],true))throw new InvalidArgumentException('Payout method is unsupported.');
        $destination=trim($destination);
        if($destination===''||strlen($destination)>190||preg_match('/[\r\n\x00-\x1F\x7F]/',$destination)===1){
            throw new InvalidArgumentException('Payout destination is invalid.');
        }
        if($method==='paypal'&&filter_var($destination,FILTER_VALIDATE_EMAIL)===false){
            throw new InvalidArgumentException('PayPal payout destination must be an email address.');
        }
        if($method==='bank_transfer'&&preg_match('/^[A-Za-z0-9 .-]{8,64}$/D',$destination)!==1){
            throw new InvalidArgumentException('Bank transfer destination format is invalid.');
        }
        if(preg_match('/^[a-f0-9]{32}$/D',$key)!==1)throw new InvalidArgumentException('Payout idempotency key is invalid.');
    }

    private static function utc(DateTimeImmutable $at):DateTimeImmutable{return $at->setTimezone(new DateTimeZone('UTC'));}
}
