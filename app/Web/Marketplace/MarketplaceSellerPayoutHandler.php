<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Audit\HttpAuditRequestId;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Marketplace\MarketplaceSellerPayoutService;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final readonly class MarketplaceSellerPayoutHandler implements RequestHandlerInterface
{
    public function __construct(
        private MarketplaceSellerPayoutService $payouts,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ){}

    public function handle(Request $request):Response
    {
        $seller=$this->viewers->resolve($request);
        if($seller===null)return Response::text('Authentication required.',401)->withHeader('Cache-Control','no-store');
        try{
            $csrf=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if(!is_string($csrf)||$csrf==='')return Response::text('Internal Server Error',500)->withHeader('Cache-Control','no-store');
            if($request->method()===HttpMethod::Post){
                $body=$request->parsedBody();
                $amount=$body['amount']??null;$currency=$body['currency']??null;$method=$body['method']??null;
                $destination=$body['destination']??null;$key=$body['idempotency_key']??null;
                if(!is_string($amount)||preg_match('/^(?:[5-9][0-9]|[1-9][0-9]{2,5})(?:\.[0-9]{1,2})?$/D',$amount)!==1
                    ||!is_string($currency)||!is_string($method)||!is_string($destination)||!is_string($key)){
                    throw new InvalidArgumentException('Ödeme talebi bilgilerini kontrol et.');
                }
                [$whole,$fraction]=array_pad(explode('.',$amount,2),2,'');
                $minor=((int)$whole*100)+(int)str_pad($fraction,2,'0');
                $this->payouts->request($seller,$minor,$currency,$method,$destination,$key,
                    new DateTimeImmutable('now',new DateTimeZone('UTC')),HttpAuditRequestId::fromRequest($request));
                return Response::redirect($this->basePath->prepend('/marketplace/payouts?requested=1'),303)
                    ->withHeader('Cache-Control','no-store');
            }
            $snapshot=$this->payouts->sellerSnapshot($seller);
            return Response::html(ProfileHtml::page('Satıcı ödemelerim',MarketplaceSellerPayoutHtml::seller(
                $snapshot,$this->basePath,$csrf,bin2hex(random_bytes(16)),($request->query()['requested']??null)==='1'
            ),$this->basePath,authenticated:true,viewerId:$seller->value()))
                ->withHeader('Cache-Control','private, no-store')->withHeader('X-Robots-Tag','noindex,nofollow');
        }catch(PermissionDeniedException){return Response::text('Forbidden',403)->withHeader('Cache-Control','no-store');}
        catch(InvalidArgumentException $error){return Response::text($error->getMessage(),400)->withHeader('Cache-Control','no-store');}
    }
}
