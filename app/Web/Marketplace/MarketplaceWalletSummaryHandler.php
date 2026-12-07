<?php

declare(strict_types=1);

namespace Forwext\App\Web\Marketplace;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Payment\WalletLedgerService;

final readonly class MarketplaceWalletSummaryHandler implements RequestHandlerInterface
{
    public function __construct(
        private WalletLedgerService $wallet,
        private ProfileViewerResolver $viewers,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::json(['error'=>'authentication_required'], 401)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        return Response::json(['balances'=>$this->wallet->balances($actor)])
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Vary', 'Cookie')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }
}
