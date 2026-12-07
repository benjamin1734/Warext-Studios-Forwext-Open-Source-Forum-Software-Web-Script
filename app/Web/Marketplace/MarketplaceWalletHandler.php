<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Payment\WalletLedgerService;
use Forwext\Core\Payment\WalletTopUpService;
use Forwext\Core\Payment\PaymentProviderException;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Forwext\Core\Routing\BasePath;

final readonly class MarketplaceWalletHandler implements RequestHandlerInterface
{
    public function __construct(
        private WalletLedgerService $wallet,
        private WalletTopUpService $topUps,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ){}

    public function handle(Request $request):Response
    {
        $actor=$this->viewers->resolve($request);
        if($actor===null)return Response::text('Authentication required.',401)->withHeader('Cache-Control','no-store');
        if($request->method()===HttpMethod::Post){
            $body=$request->parsedBody();
            $amount=$body['amount']??null;$currency=$body['currency']??null;$provider=$body['provider']??null;$key=$body['idempotency_key']??null;
            if(!is_string($amount)||preg_match('/^(?:[5-9]|[1-9][0-9]{1,5})(?:\.[0-9]{1,2})?$/D',$amount)!==1
                ||!is_string($currency)||!is_string($provider)||!is_string($key)){
                return Response::text('Invalid top-up details.',400)->withHeader('Cache-Control','no-store');
            }
            [$whole,$fraction]=array_pad(explode('.',$amount,2),2,'');
            $minor=((int)$whole*100)+(int)str_pad($fraction,2,'0');
            try{
                $attempt=$this->topUps->start($actor,$minor,$currency,$provider,$key,
                    '/marketplace/wallet','/marketplace/wallet',
                    new DateTimeImmutable('now',new DateTimeZone('UTC')));
                if($attempt->checkoutUrl===null)return Response::text('Payment checkout is unavailable.',503)->withHeader('Cache-Control','no-store');
                return Response::redirect($attempt->checkoutUrl,303)->withHeader('Cache-Control','no-store');
            }catch(InvalidArgumentException){
                return Response::text('Invalid top-up request.',400)->withHeader('Cache-Control','no-store');
            }catch(PermissionDeniedException){
                return Response::text('Forbidden',403)->withHeader('Cache-Control','no-store');
            }catch(PaymentProviderException){
                return Response::text('Payment provider is temporarily unavailable.',502)->withHeader('Cache-Control','no-store');
            }
        }
        $csrf=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        if(!is_string($csrf)||$csrf==='')return Response::text('Internal Server Error',500)->withHeader('Cache-Control','no-store');
        return Response::html(MarketplaceWalletHtml::page(
            $this->wallet->balances($actor),$this->wallet->entries($actor,null,100),$this->topUps->availableProviders(),
            $csrf,bin2hex(random_bytes(16)),$this->basePath
        ))->withHeader('Cache-Control','private, no-store')->withHeader('X-Robots-Tag','noindex,nofollow');
    }
}
