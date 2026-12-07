<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use JsonException;
use RuntimeException;
use SensitiveParameter;

/** PayTR iFrame checkout with server-side token creation and signed callbacks. */
final readonly class PayTrCheckoutProvider implements PaymentProvider
{
    private const API='https://www.paytr.com/odeme/api/get-token';

    public function __construct(
        private string $merchantId,
        #[SensitiveParameter] private string $merchantKey,
        #[SensitiveParameter] private string $merchantSalt,
        private string $canonicalUrl,
        private bool $testMode,
        private NativePaymentHttpClient $http=new NativePaymentHttpClient(),
    ){
        if($merchantId===''||$merchantKey===''||$merchantSalt===''||preg_match('~^https://[^\s]+$~D',$canonicalUrl)!==1){
            throw new RuntimeException('PayTR credentials or canonical HTTPS URL are missing.');
        }
    }

    public function key():string{return 'paytr';}
    public function capabilities():PaymentProviderCapabilities{return new PaymentProviderCapabilities(true,false,false);}

    public function create(PaymentCreateRequest $request):PaymentProviderResult
    {
        $billing=$request->billing??throw new RuntimeException('PayTR requires marketplace billing details.');
        if($request->clientIp===null||$billing->phone===null||$billing->addressLine===null||$request->items===[]){
            throw new RuntimeException('PayTR requires client IP, phone, address and order items.');
        }
        if(!in_array($request->currency,['TRY','USD','EUR','GBP','RUB'],true)){
            throw new RuntimeException('PayTR does not support this order currency.');
        }
        if(preg_match('/^[\x20-\x7E]+$/D',$billing->email)!==1){
            throw new RuntimeException('PayTR requires an ASCII billing email address.');
        }
        $merchantOrder='FWX'.$request->attemptId->value();
        $basket=[];
        foreach($request->items as $item){
            if($item->currency!==$request->currency)throw new RuntimeException('PayTR order items use mixed currencies.');
            $basket[]=[$item->title,self::decimal($item->lineTotalMinor()),1];
        }
        try{$basketEncoded=base64_encode(json_encode($basket,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
        catch(JsonException $exception){throw new RuntimeException('PayTR basket could not be encoded.',previous:$exception);}
        $amount=(string)$request->amountMinor;
        $currency=$request->currency==='TRY'?'TL':$request->currency;
        $noInstallment='0';$maxInstallment='0';$testMode=$this->testMode?'1':'0';
        $hashData=$this->merchantId.$request->clientIp.$merchantOrder.$billing->email.$amount
            .$basketEncoded.$noInstallment.$maxInstallment.$currency.$testMode.$this->merchantSalt;
        $token=base64_encode(hash_hmac('sha256',$hashData,$this->merchantKey,true));
        $form=[
            'merchant_id'=>$this->merchantId,'user_ip'=>$request->clientIp,'merchant_oid'=>$merchantOrder,
            'email'=>$billing->email,'payment_amount'=>$amount,'paytr_token'=>$token,'user_basket'=>$basketEncoded,
            'debug_on'=>$this->testMode?'1':'0','no_installment'=>$noInstallment,'max_installment'=>$maxInstallment,
            'user_name'=>$billing->name,'user_address'=>$billing->addressLine,'user_phone'=>$billing->phone,
            'merchant_ok_url'=>$this->absolute($request->returnPath),'merchant_fail_url'=>$this->absolute($request->cancelPath),
            'timeout_limit'=>'30','currency'=>$currency,'test_mode'=>$testMode,'lang'=>'tr',
        ];
        $response=$this->http->request(self::API,'POST',[
            'Content-Type: application/x-www-form-urlencoded','Accept: application/json',
        ],http_build_query($form,'','&',PHP_QUERY_RFC3986));
        try{$data=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);}
        catch(JsonException $exception){throw new RuntimeException('PayTR returned invalid JSON.',previous:$exception);}
        if($response['status']<200||$response['status']>=300||!is_array($data)
            ||($data['status']??null)!=='success'||!is_string($data['token']??null)||$data['token']===''){
            throw new RuntimeException('PayTR iFrame token could not be created.');
        }
        return new PaymentProviderResult(
            PaymentAttemptState::RequiresAction,$merchantOrder,
            'https://www.paytr.com/odeme/guvenli/'.rawurlencode($data['token'])
        );
    }

    public function verifyWebhook(PaymentWebhookRequest $request):PaymentWebhookEvent
    {
        $fields=[];parse_str($request->rawBody,$fields);
        $order=$fields['merchant_oid']??null;$status=$fields['status']??null;
        $total=$fields['total_amount']??null;$signature=$fields['hash']??null;
        if(!is_string($order)||preg_match('/^FWX[a-f0-9]{32}$/D',$order)!==1
            ||!is_string($status)||!in_array($status,['success','failed'],true)
            ||!is_string($total)||preg_match('/^[0-9]{1,12}$/D',$total)!==1
            ||!is_string($signature)||strlen($signature)>256){
            throw new PaymentWebhookVerificationException('PayTR callback fields are invalid.');
        }
        $expected=base64_encode(hash_hmac('sha256',$order.$this->merchantSalt.$status.$total,$this->merchantKey,true));
        if(!hash_equals($expected,$signature))throw new PaymentWebhookVerificationException('PayTR callback signature is invalid.');
        $amount=(int)$total;
        if((string)$amount!==$total)throw new PaymentWebhookVerificationException('PayTR callback amount is invalid.');
        $attempt=EntityId::fromString(substr($order,3));
        return new PaymentWebhookEvent(
            'paytr.'.substr(hash('sha256',$order.'|'.$status.'|'.$total.'|'.$signature),0,48),
            $status==='success'?PaymentAttemptState::Paid:PaymentAttemptState::Failed,
            $attempt,$order,null,$amount,null,$request->receivedAt->setTimezone(new DateTimeZone('UTC'))
        );
    }

    public function cancel(PaymentCancelRequest $request):PaymentProviderResult
    {throw new RuntimeException('PayTR cancellation is not supported by the iFrame API adapter.');}

    public function refund(PaymentRefundRequest $request):PaymentRefundResult
    {
        $amount=self::decimal($request->amountMinor);
        $reference=$request->refundId->value();
        $token=base64_encode(hash_hmac(
            'sha256',$this->merchantId.$request->providerReference.$amount.$this->merchantSalt,
            $this->merchantKey,true
        ));
        $form=[
            'merchant_id'=>$this->merchantId,'merchant_oid'=>$request->providerReference,
            'return_amount'=>$amount,'paytr_token'=>$token,'reference_no'=>$reference,
        ];
        $response=$this->http->request('https://www.paytr.com/odeme/iade','POST',[
            'Content-Type: application/x-www-form-urlencoded','Accept: application/json',
        ],http_build_query($form,'','&',PHP_QUERY_RFC3986));
        try{$data=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);}
        catch(JsonException $exception){throw new RuntimeException('PayTR returned invalid refund JSON.',previous:$exception);}
        if($response['status']<200||$response['status']>=300||!is_array($data)
            ||($data['status']??null)!=='success'||($data['merchant_oid']??null)!==$request->providerReference
            ||!is_string($data['return_amount']??null)||self::minor($data['return_amount'])!==$request->amountMinor){
            throw new RuntimeException('PayTR refund was not confirmed.');
        }
        return new PaymentRefundResult(PaymentRefundState::Succeeded,$reference);
    }

    private function absolute(string $path):string
    {
        $parts=parse_url($this->canonicalUrl);
        if(!is_array($parts)||!isset($parts['scheme'],$parts['host']))throw new RuntimeException('Canonical payment URL is invalid.');
        return strtolower((string)$parts['scheme']).'://'.$parts['host']
            .(isset($parts['port'])?':'.$parts['port']:'').'/'.ltrim($path,'/');
    }

    private static function decimal(int $minor):string
    {return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);}

    private static function minor(string $decimal):?int
    {
        if(preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D',$decimal,$m)!==1)return null;
        $whole=(int)$m[1];if($whole>intdiv(PHP_INT_MAX-100,100))return null;
        return $whole*100+(int)str_pad($m[2]??'',2,'0');
    }
}
