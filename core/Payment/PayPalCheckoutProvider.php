<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use JsonException;
use RuntimeException;
use SensitiveParameter;

final readonly class PayPalCheckoutProvider implements PaymentProvider
{
    private string $api;

    public function __construct(
        #[SensitiveParameter] private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        #[SensitiveParameter] private string $webhookId,
        private string $canonicalUrl,
        bool $testMode,
        private NativePaymentHttpClient $http=new NativePaymentHttpClient(),
    ){
        if($clientId===''||$clientSecret===''||$webhookId===''||preg_match('~^https://[^\s]+$~D',$canonicalUrl)!==1){
            throw new RuntimeException('PayPal credentials or canonical HTTPS URL are missing.');
        }
        $this->api=$testMode?'https://api-m.sandbox.paypal.com':'https://api-m.paypal.com';
    }

    public function key():string{return 'paypal';}
    public function capabilities():PaymentProviderCapabilities{return new PaymentProviderCapabilities(true,false);}

    public function create(PaymentCreateRequest $request):PaymentProviderResult
    {
        $payload=[
            'intent'=>'CAPTURE',
            'purchase_units'=>[[
                'reference_id'=>$request->orderId->value(),'custom_id'=>$request->attemptId->value(),
                'amount'=>['currency_code'=>$request->currency,'value'=>self::decimal($request->amountMinor,$request->currency)],
                'description'=>'Forwext Marketplace order '.$request->orderId->value(),
            ]],
            'application_context'=>[
                'brand_name'=>'Forwext','user_action'=>'PAY_NOW','shipping_preference'=>'NO_SHIPPING',
                'return_url'=>$this->absolute($request->returnPath),'cancel_url'=>$this->absolute($request->cancelPath),
            ],
        ];
        $created=$this->json('POST','/v2/checkout/orders',$payload,$request->idempotencyKey);
        $id=$created['id']??null;$links=$created['links']??[];$approve=null;
        if(is_array($links))foreach($links as $link){if(is_array($link)&&($link['rel']??null)==='approve'&&is_string($link['href']??null)){$approve=$link['href'];break;}}
        if(!is_string($id)||!is_string($approve))throw new RuntimeException('PayPal checkout response is incomplete.');
        return new PaymentProviderResult(PaymentAttemptState::RequiresAction,$id,$approve);
    }

    public function verifyWebhook(PaymentWebhookRequest $request):PaymentWebhookEvent
    {
        try{$event=json_decode($request->rawBody,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){
            throw new PaymentWebhookVerificationException('PayPal webhook body is invalid.',previous:$e);
        }
        if(!is_array($event)||!is_string($event['id']??null)||!is_string($event['event_type']??null)||!is_array($event['resource']??null)){
            throw new PaymentWebhookVerificationException('PayPal webhook payload is incomplete.');
        }
        $token=$this->accessToken();
        $verification=$this->json('POST','/v1/notifications/verify-webhook-signature',[
            'auth_algo'=>$request->firstHeader('Paypal-Auth-Algo'),
            'cert_url'=>$request->firstHeader('Paypal-Cert-Url'),
            'transmission_id'=>$request->firstHeader('Paypal-Transmission-Id'),
            'transmission_sig'=>$request->firstHeader('Paypal-Transmission-Sig'),
            'transmission_time'=>$request->firstHeader('Paypal-Transmission-Time'),
            'webhook_id'=>$this->webhookId,'webhook_event'=>$event,
        ],null,$token);
        if(($verification['verification_status']??null)!=='SUCCESS')throw new PaymentWebhookVerificationException('PayPal webhook signature is invalid.');

        $type=$event['event_type'];$resource=$event['resource'];
        $orderId=$resource['id']??$resource['supplementary_data']['related_ids']['order_id']??null;
        $purchaseUnits=$resource['purchase_units']??[];
        $unit=is_array($purchaseUnits[0]??null)?$purchaseUnits[0]:[];
        $attemptRaw=$resource['custom_id']??$unit['custom_id']??null;
        $state=match($type){
            'CHECKOUT.ORDER.APPROVED'=>PaymentAttemptState::Paid,
            'PAYMENT.CAPTURE.COMPLETED'=>PaymentAttemptState::Paid,
            'PAYMENT.CAPTURE.DENIED'=>PaymentAttemptState::Failed,
            'PAYMENT.CAPTURE.REFUNDED'=>PaymentAttemptState::Refunded,
            default=>PaymentAttemptState::Pending,
        };
        $amount=$resource['amount']??$resource['purchase_units'][0]['amount']??null;
        if($type==='CHECKOUT.ORDER.APPROVED'&&is_string($orderId)){
            $captured=$this->json('POST','/v2/checkout/orders/'.rawurlencode($orderId).'/capture',[],substr(hash('sha256',$event['id']),0,32),$token);
            if(($captured['status']??null)!=='COMPLETED')throw new RuntimeException('PayPal capture did not complete.');
            $capture=$captured['purchase_units'][0]['payments']['captures'][0]??null;
            if(is_array($capture))$amount=$capture['amount']??$amount;
        }
        $minor=null;$currency=null;
        if(is_array($amount)&&is_string($amount['value']??null)&&is_string($amount['currency_code']??null)){
            $currency=strtoupper($amount['currency_code']);$minor=self::minor($amount['value'],$currency);
        }
        if($state===PaymentAttemptState::Paid&&($minor===null||$currency===null)){
            throw new PaymentWebhookVerificationException('PayPal capture amount is missing or invalid.');
        }
        $attempt=is_string($attemptRaw)&&preg_match('/^[a-f0-9]{32}$/D',$attemptRaw)===1?EntityId::fromString($attemptRaw):null;
        if($attempt===null&&is_string($resource['supplementary_data']['related_ids']['order_id']??null)){
            // Core lookup uses provider order reference if custom_id is absent.
            $orderId=$resource['supplementary_data']['related_ids']['order_id'];
        }
        $reference=is_string($orderId)?$orderId:null;
        if($attempt===null&&$reference===null)throw new PaymentWebhookVerificationException('PayPal event does not identify an order.');
        $at=isset($event['create_time'])&&is_string($event['create_time'])?new DateTimeImmutable($event['create_time']):$request->receivedAt;
        return new PaymentWebhookEvent($event['id'],$state,$attempt,$reference,null,$minor,$currency,$at->setTimezone(new DateTimeZone('UTC')));
    }

    public function cancel(PaymentCancelRequest $request):PaymentProviderResult
    {
        // PayPal order approval is not a captured payment; closing its local attempt is safe.
        return new PaymentProviderResult(PaymentAttemptState::Cancelled,$request->providerReference);
    }

    public function refund(PaymentRefundRequest $request):PaymentRefundResult
    {
        $token=$this->accessToken();$order=$this->json('GET','/v2/checkout/orders/'.rawurlencode($request->providerReference),null,null,$token);
        $capture=$order['purchase_units'][0]['payments']['captures'][0]['id']??null;
        if(!is_string($capture)||$capture==='')throw new RuntimeException('PayPal order has no capture to refund.');
        $result=$this->json('POST','/v2/payments/captures/'.rawurlencode($capture).'/refund',[
            'amount'=>['currency_code'=>$request->currency,'value'=>self::decimal($request->amountMinor,$request->currency)],
        ],$request->idempotencyKey,$token);
        $id=$result['id']??null;$status=$result['status']??null;
        if(!is_string($id))throw new RuntimeException('PayPal refund response is incomplete.');
        return new PaymentRefundResult($status==='COMPLETED'?PaymentRefundState::Succeeded:PaymentRefundState::Pending,$id);
    }

    private function accessToken():string
    {
        $basic=base64_encode($this->clientId.':'.$this->clientSecret);
        $response=$this->http->request($this->api.'/v1/oauth2/token','POST',[
            'Authorization: Basic '.$basic,'Content-Type: application/x-www-form-urlencoded','Accept: application/json',
        ],'grant_type=client_credentials');
        $data=self::decode($response['body']);
        if($response['status']<200||$response['status']>=300||!is_string($data['access_token']??null))throw new RuntimeException('PayPal authentication failed.');
        return $data['access_token'];
    }

    /** @param array<string,mixed>|null $payload @return array<string,mixed> */
    private function json(string $method,string $path,?array $payload,?string $idempotency,?string $bearer=null):array
    {
        $token=$bearer??$this->accessToken();$headers=['Authorization: Bearer '.$token,'Accept: application/json'];
        if($payload!==null)$headers[]='Content-Type: application/json';
        if($idempotency!==null)$headers[]='PayPal-Request-Id: '.$idempotency;
        $body=$payload===null?null:json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $response=$this->http->request($this->api.$path,$method,$headers,$body);$decoded=self::decode($response['body']);
        if($response['status']<200||$response['status']>=300)throw new RuntimeException('PayPal request failed (HTTP '.$response['status'].').');
        return $decoded;
    }

    /** @return array<string,mixed> */
    private static function decode(string $body):array
    {
        try{$data=json_decode($body,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new RuntimeException('PayPal returned invalid JSON.',previous:$e);}
        if(!is_array($data))throw new RuntimeException('PayPal returned an invalid response.');return $data;
    }

    private function absolute(string $path):string
    {
        $parts=parse_url($this->canonicalUrl);
        if(!is_array($parts)||!isset($parts['scheme'],$parts['host']))throw new RuntimeException('Canonical payment URL is invalid.');
        $origin=strtolower((string)$parts['scheme']).'://'.$parts['host'].
            (isset($parts['port'])?':'.$parts['port']:'');
        return $origin.'/'.ltrim($path,'/');
    }

    private static function decimal(int $minor,string $currency):string
    {
        $exponent=self::exponent($currency);$factor=10**$exponent;
        return $exponent===0?(string)$minor:intdiv($minor,$factor).'.'.str_pad((string)($minor%$factor),$exponent,'0',STR_PAD_LEFT);
    }

    private static function minor(string $value,string $currency):?int
    {
        $exponent=self::exponent($currency);
        if(preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,3}))?$/D',$value,$m)!==1)return null;
        $fraction=str_pad($m[2]??'',$exponent,'0');if(strlen($fraction)>$exponent)return null;
        $whole=(int)$m[1];$factor=10**$exponent;
        if($whole>intdiv(PHP_INT_MAX-$factor,$factor))return null;
        return $whole*$factor+($exponent===0?0:(int)$fraction);
    }

    private static function exponent(string $currency):int{return in_array($currency,['JPY','KRW','HUF','TWD'],true)?0:(in_array($currency,['BHD','KWD','OMR','JOD'],true)?3:2);}
}
