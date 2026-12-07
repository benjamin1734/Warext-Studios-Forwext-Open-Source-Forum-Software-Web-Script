<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use JsonException;
use RuntimeException;
use SensitiveParameter;

final readonly class StripeCheckoutProvider implements PaymentProvider
{
    private const API='https://api.stripe.com/v1';

    public function __construct(
        #[SensitiveParameter] private string $secretKey,
        #[SensitiveParameter] private string $webhookSecret,
        private string $canonicalUrl,
        private NativePaymentHttpClient $http=new NativePaymentHttpClient(),
    ){
        if($secretKey===''||$webhookSecret===''||preg_match('~^https://[^\s]+$~D',$canonicalUrl)!==1){
            throw new RuntimeException('Stripe credentials or canonical HTTPS URL are missing.');
        }
    }

    public function key():string{return 'stripe';}
    public function capabilities():PaymentProviderCapabilities{return new PaymentProviderCapabilities(true,true);}

    public function create(PaymentCreateRequest $request):PaymentProviderResult
    {
        $form=[
            'mode'=>'payment','success_url'=>$this->absolute($request->returnPath).'?payment=paid&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'=>$this->absolute($request->cancelPath).'?payment=cancelled',
            'client_reference_id'=>$request->attemptId->value(),
            'metadata[attempt_id]'=>$request->attemptId->value(),
            'payment_intent_data[metadata][attempt_id]'=>$request->attemptId->value(),
            'line_items[0][quantity]'=>'1','line_items[0][price_data][currency]'=>strtolower($request->currency),
            'line_items[0][price_data][unit_amount]'=>(string)$request->amountMinor,
            'line_items[0][price_data][product_data][name]'=>'Forwext Marketplace order '.$request->orderId->value(),
        ];
        $response=$this->call('POST','/checkout/sessions',$form,$request->idempotencyKey);
        $id=$response['id']??null;$url=$response['url']??null;
        if(!is_string($id)||!is_string($url))throw new RuntimeException('Stripe Checkout response is incomplete.');
        return new PaymentProviderResult(PaymentAttemptState::RequiresAction,$id,$url);
    }

    public function verifyWebhook(PaymentWebhookRequest $request):PaymentWebhookEvent
    {
        $signature=$request->firstHeader('Stripe-Signature')??'';
        $timestamp=null;$signatures=[];
        foreach(explode(',',$signature) as $part){$pair=explode('=',$part,2);if(count($pair)!==2)continue;
            if($pair[0]==='t'&&ctype_digit($pair[1]))$timestamp=(int)$pair[1];
            if($pair[0]==='v1'&&preg_match('/^[a-f0-9]{64}$/D',$pair[1])===1)$signatures[]=$pair[1];
        }
        if($timestamp===null||abs(time()-$timestamp)>300||$signatures===[]){
            throw new PaymentWebhookVerificationException('Stripe webhook signature is missing or expired.');
        }
        $expected=hash_hmac('sha256',$timestamp.'.'.$request->rawBody,$this->webhookSecret);
        $valid=false;foreach($signatures as $candidate)$valid=$valid||hash_equals($expected,$candidate);
        if(!$valid)throw new PaymentWebhookVerificationException('Stripe webhook signature is invalid.');
        try{$data=json_decode($request->rawBody,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){
            throw new PaymentWebhookVerificationException('Stripe webhook body is invalid.',previous:$e);
        }
        $eventType=$data['type']??null;$object=$data['data']['object']??null;
        if(!is_string($eventType)||!is_array($object))throw new PaymentWebhookVerificationException('Stripe webhook payload is incomplete.');
        $state=match($eventType){
            'checkout.session.completed','checkout.session.async_payment_succeeded'=>($object['payment_status']??null)==='paid'?PaymentAttemptState::Paid:PaymentAttemptState::Pending,
            'checkout.session.async_payment_failed'=>PaymentAttemptState::Failed,
            'checkout.session.expired'=>PaymentAttemptState::Cancelled,
            default=>PaymentAttemptState::Pending,
        };
        $metadata=$object['metadata']??[];$attemptRaw=$metadata['attempt_id']??$object['client_reference_id']??null;
        $reference=$object['id']??null;
        $minor=$object['amount_total']??$object['amount']??null;$currency=$object['currency']??null;
        if(!is_string($eventId=$data['id']??null)||!is_string($reference)||!is_int($minor)||!is_string($currency)){
            throw new PaymentWebhookVerificationException('Stripe webhook fields are invalid.');
        }
        $attempt=is_string($attemptRaw)&&preg_match('/^[a-f0-9]{32}$/D',$attemptRaw)===1?EntityId::fromString($attemptRaw):null;
        $at=DateTimeImmutable::createFromFormat('U',(string)($data['created']??time()),new DateTimeZone('UTC'))?:$request->receivedAt;
        return new PaymentWebhookEvent($eventId,$state,$attempt,$reference,null,$minor,strtoupper($currency),$at);
    }

    public function cancel(PaymentCancelRequest $request):PaymentProviderResult
    {
        $result=$this->call('POST','/checkout/sessions/'.rawurlencode($request->providerReference).'/expire',[],$request->idempotencyKey);
        return new PaymentProviderResult(PaymentAttemptState::Cancelled,is_string($result['id']??null)?$result['id']:$request->providerReference);
    }

    public function refund(PaymentRefundRequest $request):PaymentRefundResult
    {
        $session=$this->call('GET','/checkout/sessions/'.rawurlencode($request->providerReference),[]);
        $intent=$session['payment_intent']??null;
        if(!is_string($intent)||$intent==='')throw new RuntimeException('Stripe session has no payment intent to refund.');
        $refund=$this->call('POST','/refunds',['payment_intent'=>$intent,'amount'=>(string)$request->amountMinor],$request->idempotencyKey);
        $id=$refund['id']??null;$status=$refund['status']??null;
        if(!is_string($id))throw new RuntimeException('Stripe refund response is incomplete.');
        return new PaymentRefundResult($status==='succeeded'?PaymentRefundState::Succeeded:PaymentRefundState::Pending,$id);
    }

    /** @param array<string,string> $form @return array<string,mixed> */
    private function call(string $method,string $path,array $form,?string $idempotency=null):array
    {
        $headers=['Authorization: Bearer '.$this->secretKey,'Accept: application/json'];
        if($method==='POST')$headers[]='Content-Type: application/x-www-form-urlencoded';
        if($idempotency!==null)$headers[]='Idempotency-Key: '.$idempotency;
        $response=$this->http->request(self::API.$path,$method,$headers,$method==='POST'?http_build_query($form,'','&',PHP_QUERY_RFC3986):null);
        try{$decoded=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new RuntimeException('Stripe returned invalid JSON.',previous:$e);}
        if($response['status']<200||$response['status']>=300||!is_array($decoded))throw new RuntimeException('Stripe request failed (HTTP '.$response['status'].').');
        return $decoded;
    }

    private function absolute(string $path):string
    {
        $parts=parse_url($this->canonicalUrl);
        if(!is_array($parts)||!isset($parts['scheme'],$parts['host']))throw new RuntimeException('Canonical payment URL is invalid.');
        $origin=strtolower((string)$parts['scheme']).'://'.$parts['host'].
            (isset($parts['port'])?':'.$parts['port']:'');
        return $origin.'/'.ltrim($path,'/');
    }
}
