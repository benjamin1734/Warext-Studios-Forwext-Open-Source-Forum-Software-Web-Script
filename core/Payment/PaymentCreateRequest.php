<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserId;
use Forwext\Core\Marketplace\MarketplaceBillingSnapshot;
use Forwext\Core\Marketplace\MarketplaceOrderItem;
use InvalidArgumentException;

final readonly class PaymentCreateRequest
{
    public function __construct(
        public EntityId $attemptId,
        public EntityId $orderId,
        public EntityId $buyerUserId,
        public int $amountMinor,
        public string $currency,
        public string $idempotencyKey,
        public string $returnPath,
        public string $cancelPath,
        public ?MarketplaceBillingSnapshot $billing=null,
        /** @var list<MarketplaceOrderItem> */
        public array $items=[],
        public ?string $clientIp=null,
        public ?string $identityNumber=null,
    ){
        foreach([$this->attemptId,$this->orderId] as $id){
            if(preg_match('/^[a-f0-9]{32}$/D',$id->value())!==1){
                throw new InvalidArgumentException('Payment identifier is invalid.');
            }
        }
        UserId::assert($this->buyerUserId);
        if($this->amountMinor<1)throw new InvalidArgumentException('Payment amount must be positive.');
        if(preg_match('/^[A-Z]{3}$/D',$this->currency)!==1)throw new InvalidArgumentException('Payment currency is invalid.');
        if(preg_match('/^[a-f0-9]{32}$/D',$this->idempotencyKey)!==1){
            throw new InvalidArgumentException('Payment idempotency key is invalid.');
        }
        self::assertPath($this->returnPath);
        self::assertPath($this->cancelPath);
        if(count($this->items)>50)throw new InvalidArgumentException('Payment item list is too large.');
        foreach($this->items as $item)if(!$item instanceof MarketplaceOrderItem){
            throw new InvalidArgumentException('Payment item snapshot is invalid.');
        }
        if($this->clientIp!==null&&filter_var($this->clientIp,FILTER_VALIDATE_IP)===false){
            throw new InvalidArgumentException('Payment client IP is invalid.');
        }
        if($this->identityNumber!==null&&(strlen($this->identityNumber)>32||preg_match('/^[A-Za-z0-9-]+$/D',$this->identityNumber)!==1)){
            throw new InvalidArgumentException('Payment identity value is invalid.');
        }
    }

    private static function assertPath(string $path):void
    {
        if($path===''||strlen($path)>1000||!str_starts_with($path,'/')||str_starts_with($path,'//')
            ||str_contains($path,'\\')||preg_match('/[\x00-\x1F\x7F]/',$path)===1
        ){
            throw new InvalidArgumentException('Payment return path must be a safe same-origin path.');
        }
    }
}
