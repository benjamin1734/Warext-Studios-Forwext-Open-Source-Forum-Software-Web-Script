<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Audit\HttpAuditRequestId;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Marketplace\MarketplaceSellerPayoutService;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use InvalidArgumentException;

final readonly class MarketplaceSellerPayoutManageHandler implements RequestHandlerInterface
{
    public function __construct(
        private MarketplaceSellerPayoutService $payouts,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
    ){}

    public function handle(Request $request):Response
    {
        $actor=$this->viewers->resolve($request);
        if($actor===null)return Response::text('Authentication required.',401)->withHeader('Cache-Control','no-store');
        try{
            $csrf=$request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if(!is_string($csrf)||$csrf==='')return Response::text('Internal Server Error',500)->withHeader('Cache-Control','no-store');
            if($request->method()===HttpMethod::Post){
                $body=$request->parsedBody();$action=$body['action']??null;$id=$body['request_id']??null;
                if(!is_string($action)||!is_string($id))throw new InvalidArgumentException('Ödeme kararı eksik.');
                $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
                if($action==='paid'){
                    $reference=$body['external_reference']??null;
                    if(!is_string($reference))throw new InvalidArgumentException('Harici transfer referansı gerekli.');
                    $this->payouts->markPaid($actor,$id,$reference,$now,HttpAuditRequestId::fromRequest($request));
                }elseif($action==='reject'){
                    $reason=$body['reason']??null;
                    if(!is_string($reason))throw new InvalidArgumentException('Ret nedeni gerekli.');
                    $this->payouts->reject($actor,$id,$reason,$now,HttpAuditRequestId::fromRequest($request));
                }else throw new InvalidArgumentException('Ödeme kararı geçersiz.');
                return Response::redirect($this->basePath->prepend('/admin/marketplace/payouts?updated=1'),303)
                    ->withHeader('Cache-Control','no-store');
            }
            $snapshot=$this->payouts->managementSnapshot($actor,150);
            return Response::html(ProfileHtml::page('Satıcı ödeme talepleri',MarketplaceSellerPayoutHtml::manage(
                $snapshot,$this->basePath,$csrf,($request->query()['updated']??null)==='1'
            ),$this->basePath,authenticated:true,viewerId:$actor->value(),staffAuthorizer:$this->authorizer))
                ->withHeader('Cache-Control','private, no-store')->withHeader('X-Robots-Tag','noindex,nofollow');
        }catch(PermissionDeniedException){return Response::text('Forbidden',403)->withHeader('Cache-Control','no-store');}
        catch(InvalidArgumentException $error){return Response::text($error->getMessage(),400)->withHeader('Cache-Control','no-store');}
    }
}
