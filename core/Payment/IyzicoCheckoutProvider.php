<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Marketplace\MarketplaceOrderItem;
use JsonException;
use RuntimeException;
use SensitiveParameter;

/** Hosted iyzico Checkout Form (CF) flow. The callback token is always retrieved server-side. */
final readonly class IyzicoCheckoutProvider implements PaymentProvider
{
    private string $apiBase;

    public function __construct(
        #[SensitiveParameter] private string $apiKey,
        #[SensitiveParameter] private string $secretKey,
        private string $canonicalUrl,
        private bool $testMode,
        private NativePaymentHttpClient $http=new NativePaymentHttpClient(),
    ){
        if($apiKey===''||$secretKey===''||preg_match('~^https://[^\s]+$~D',$canonicalUrl)!==1){
            throw new RuntimeException('iyzico credentials or canonical HTTPS URL are missing.');
        }
        $this->apiBase=$testMode?'https://sandbox-api.iyzipay.com':'https://api.iyzipay.com';
    }

    public function key():string{return 'iyzico';}
    public function capabilities():PaymentProviderCapabilities{return new PaymentProviderCapabilities(false,false,false);}

    public function create(PaymentCreateRequest $request):PaymentProviderResult
    {
        $billing=$request->billing??throw new RuntimeException('iyzico requires marketplace billing details.');
        if($request->items===[]||$billing->phone===null||$billing->city===null||$billing->addressLine===null
            ||$request->identityNumber===null||$request->clientIp===null){
            throw new RuntimeException('iyzico requires phone, city, address, identity number and client IP.');
        }
        if(!in_array($request->currency,['TRY','USD','EUR','GBP','NOK','CHF'],true)){
            throw new RuntimeException('iyzico does not support this order currency.');
        }
        $parts=preg_split('/\s+/u',trim($billing->name),-1,PREG_SPLIT_NO_EMPTY)?:[];
        $surname=count($parts)>1?(string)array_pop($parts):'User';
        $name=$parts===[]?$billing->name:implode(' ',$parts);
        $address=[
            'address'=>$billing->addressLine,'contactName'=>$billing->name,
            'city'=>$billing->city,'country'=>$billing->countryCode,
        ];
        if($billing->zipCode!==null)$address['zipCode']=$billing->zipCode;
        $basket=[];
        foreach($request->items as $item){
            $basket[]=[
                'id'=>$item->listingId->value(),'price'=>self::decimal($item->lineTotalMinor(),$item->currency),
                'name'=>substr($item->title,0,180),'category1'=>'Marketplace','itemType'=>'VIRTUAL',
            ];
        }
        $payload=[
            'locale'=>'tr','conversationId'=>$request->attemptId->value(),
            'price'=>self::decimal($request->amountMinor,$request->currency),
            'paidPrice'=>self::decimal($request->amountMinor,$request->currency),
            'currency'=>$request->currency,'basketId'=>$request->orderId->value(),
            'paymentGroup'=>'PRODUCT','callbackUrl'=>$this->absolute('/payments/webhooks/iyzico'),
            'buyer'=>[
                'id'=>$request->buyerUserId->value(),'name'=>$name,'surname'=>$surname,
                'identityNumber'=>$request->identityNumber,'email'=>$billing->email,
                'gsmNumber'=>$billing->phone,'registrationAddress'=>$billing->addressLine,
                'city'=>$billing->city,'country'=>$billing->countryCode,'ip'=>$request->clientIp,
            ],
            'billingAddress'=>$address,'shippingAddress'=>$address,'basketItems'=>$basket,
        ];
        $response=$this->call('/payment/iyzipos/checkoutform/initialize/auth/ecom',$payload);
        $token=$response['token']??null;$url=$response['paymentPageUrl']??null;
        if(($response['status']??null)!=='success'||!is_string($token)||$token===''||!is_string($url)){
            throw new RuntimeException('iyzico Checkout Form initialization failed.');
        }
        self::assertIyzicoUrl($url);
        return new PaymentProviderResult(PaymentAttemptState::RequiresAction,$token,$url);
    }

    public function verifyWebhook(PaymentWebhookRequest $request):PaymentWebhookEvent
    {
        $fields=[];
        if(str_starts_with(ltrim($request->rawBody),'{')){
            try{$decoded=json_decode($request->rawBody,true,32,JSON_THROW_ON_ERROR);}
            catch(JsonException $exception){throw new PaymentWebhookVerificationException('iyzico webhook body is invalid.',previous:$exception);}
            if(!is_array($decoded))throw new PaymentWebhookVerificationException('iyzico webhook body is invalid.');
            $eventType=$decoded['iyziEventType']??null;$paymentId=$decoded['iyziPaymentId']??null;
            $conversation=$decoded['paymentConversationId']??null;$status=$decoded['status']??null;
            $tokenFromEvent=$decoded['token']??null;$signature=$request->firstHeader('X-IYZ-SIGNATURE-V3')??'';
            if(!is_string($eventType)||!is_string($paymentId)||!is_string($conversation)||!is_string($status)
                ||!is_string($tokenFromEvent)||$signature===''||preg_match('/^[a-f0-9]{64}$/Di',$signature)!==1){
                throw new PaymentWebhookVerificationException('iyzico signed webhook fields are incomplete.');
            }
            $message=$this->secretKey.$eventType.$paymentId.$tokenFromEvent.$conversation.$status;
            $expected=hash_hmac('sha256',$message,$this->secretKey);
            if(!hash_equals($expected,strtolower($signature))){
                throw new PaymentWebhookVerificationException('iyzico webhook signature is invalid.');
            }
            $fields['token']=$tokenFromEvent;
        }else{
            parse_str($request->rawBody,$fields);
        }
        $token=$fields['token']??null;
        if(!is_string($token)||$token===''||strlen($token)>512){
            throw new PaymentWebhookVerificationException('iyzico return token is missing.');
        }
        try{$result=$this->call('/payment/iyzipos/checkoutform/auth/ecom/detail',['locale'=>'tr','token'=>$token]);}
        catch(\Throwable $exception){
            throw new PaymentWebhookVerificationException('iyzico result retrieval failed.',previous:$exception);
        }
        $conversation=$result['conversationId']??null;
        if(!is_string($conversation)||preg_match('/^[a-f0-9]{32}$/D',$conversation)!==1){
            throw new PaymentWebhookVerificationException('iyzico result does not identify the payment attempt.');
        }
        $status=$result['status']??null;$paymentStatus=$result['paymentStatus']??null;
        $fraud=$result['fraudStatus']??null;
        $state=$status!=='success'||$paymentStatus==='FAILURE'||$fraud===-1
            ?PaymentAttemptState::Failed
            :(($paymentStatus==='SUCCESS'||$fraud===1)?PaymentAttemptState::Paid:PaymentAttemptState::Pending);
        $amount=self::minor($result['paidPrice']??$result['price']??null,(string)($result['currency']??''));
        $currency=is_string($result['currency']??null)?strtoupper($result['currency']):null;
        $occurred=isset($result['systemTime'])&&is_numeric($result['systemTime'])
            ?(new DateTimeImmutable('@'.(string)intdiv((int)$result['systemTime'],1000)))->setTimezone(new DateTimeZone('UTC'))
            :$request->receivedAt;
        return new PaymentWebhookEvent(
            'iyzico.'.substr(hash('sha256',$token),0,48),$state,EntityId::fromString($conversation),
            $token,null,$amount,$currency,$occurred
        );
    }

    public function cancel(PaymentCancelRequest $request):PaymentProviderResult
    {throw new RuntimeException('iyzico hosted Checkout Form cancellation is not supported by this adapter.');}

    public function refund(PaymentRefundRequest $request):PaymentRefundResult
    {throw new RuntimeException('iyzico Checkout Form refunds remain disabled until item-level refund reconciliation is available.');}

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    private function call(string $path,array $payload):array
    {
        try{$body=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
        catch(JsonException $exception){throw new RuntimeException('iyzico request could not be encoded.',previous:$exception);}
        $random=(string)time().bin2hex(random_bytes(8));
        $signature=hash_hmac('sha256',$random.$path.$body,$this->secretKey);
        $authorization='IYZWSv2 '.base64_encode('apiKey:'.$this->apiKey.'&randomKey:'.$random.'&signature:'.$signature);
        $response=$this->http->request($this->apiBase.$path,'POST',[
            'Authorization: '.$authorization,'x-iyzi-rnd: '.$random,
            'Content-Type: application/json','Accept: application/json',
        ],$body);
        try{$data=json_decode($response['body'],true,64,JSON_THROW_ON_ERROR);}
        catch(JsonException $exception){throw new RuntimeException('iyzico returned invalid JSON.',previous:$exception);}
        if($response['status']<200||$response['status']>=300||!is_array($data)){
            throw new RuntimeException('iyzico request failed (HTTP '.$response['status'].').');
        }
        return $data;
    }

    private function absolute(string $path):string
    {
        $parts=parse_url($this->canonicalUrl);
        if(!is_array($parts)||!isset($parts['scheme'],$parts['host']))throw new RuntimeException('Canonical payment URL is invalid.');
        return strtolower((string)$parts['scheme']).'://'.$parts['host']
            .(isset($parts['port'])?':'.$parts['port']:'').'/'.ltrim($path,'/');
    }

    private static function assertIyzicoUrl(string $url):void
    {
        $parts=parse_url($url);$host=is_array($parts)?strtolower((string)($parts['host']??'')):'';
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'
            ||!(str_ends_with($host,'.iyzipay.com')||str_ends_with($host,'.iyzico.com'))
            ||isset($parts['user'])||isset($parts['pass']))throw new RuntimeException('iyzico returned an invalid checkout URL.');
    }

    private static function decimal(int $minor,string $currency):string
    {return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);}

    private static function minor(mixed $value,string $currency):?int
    {
        if(!is_string($value)&&!is_int($value)&&!is_float($value))return null;
        $decimal=(string)$value;if(preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D',$decimal,$m)!==1)return null;
        $fraction=str_pad($m[2]??'',2,'0');$whole=(int)$m[1];
        if($whole>intdiv(PHP_INT_MAX-100,100))return null;
        return $whole*100+(int)$fraction;
    }
}
