<?php

declare(strict_types=1);

namespace Forwext\Core\Payment;

use RuntimeException;

final readonly class NativePaymentHttpClient
{
    public function __construct(private int $timeoutSeconds=12,private int $maximumResponseBytes=1048576)
    {
        if($timeoutSeconds<1||$timeoutSeconds>30||$maximumResponseBytes<1024||$maximumResponseBytes>4194304){
            throw new RuntimeException('Payment HTTP client limits are invalid.');
        }
    }

    /** @param list<string> $headers @return array{status:int,body:string} */
    public function request(string $url,string $method,array $headers,?string $body=null):array
    {
        $parts=parse_url($url);
        if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||!isset($parts['host'])
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])){
            throw new RuntimeException('Payment API endpoint must use HTTPS.');
        }
        if(function_exists('curl_init'))return $this->curl($url,$method,$headers,$body);
        if(!filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOL)){
            throw new RuntimeException('Payment API calls require cURL or allow_url_fopen.');
        }
        $context=stream_context_create(['http'=>[
            'method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body??'',
            'timeout'=>$this->timeoutSeconds,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0,
        ]]);
        $payload=@file_get_contents($url,false,$context,0,$this->maximumResponseBytes+1);
        $responseHeaders=function_exists('http_get_last_response_headers')?http_get_last_response_headers():($http_response_header??[]);
        $status=0;
        if(isset($responseHeaders[0])&&preg_match('/\s(\d{3})\s/',$responseHeaders[0],$m)===1)$status=(int)$m[1];
        if(!is_string($payload)||strlen($payload)>$this->maximumResponseBytes)throw new RuntimeException('Payment API returned an invalid response.');
        return ['status'=>$status,'body'=>$payload];
    }

    /** @param list<string> $headers @return array{status:int,body:string} */
    private function curl(string $url,string $method,array $headers,?string $body):array
    {
        $handle=curl_init($url);
        if($handle===false)throw new RuntimeException('Unable to initialize payment API request.');
        try{
            curl_setopt_array($handle,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>$this->timeoutSeconds,CURLOPT_TIMEOUT=>$this->timeoutSeconds,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CUSTOMREQUEST=>$method,
                CURLOPT_POSTFIELDS=>$body]);
            $payload=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
            if(!is_string($payload)||strlen($payload)>$this->maximumResponseBytes)throw new RuntimeException('Payment API returned an invalid response.');
            return ['status'=>$status,'body'=>$payload];
        }finally{unset($handle);}
    }
}
