<?php

declare(strict_types=1);

namespace Forwext\App\Web\Store;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Payment\PaymentWebhookRequest;
use Forwext\Core\Payment\PaymentWebhookVerificationException;
use Forwext\Core\Routing\Router;
use Forwext\Core\Store\ForumStoreService;
use InvalidArgumentException;

final readonly class ForumStoreWebhookHandler implements RequestHandlerInterface
{
    public function __construct(private ForumStoreService $store)
    {
    }

    public function handle(Request $request): Response
    {
        $params = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $provider = is_array($params) ? ($params['providerKey'] ?? null) : null;
        if (!is_string($provider) || !in_array($provider, $this->store->providerKeys(), true)) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        try {
            $this->store->handleWebhook($provider, new PaymentWebhookRequest(
                $request->rawBody(),
                $request->headers()->all(),
                new DateTimeImmutable('now', new DateTimeZone('UTC'))
            ));
            return new Response('', 204)->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        } catch (PaymentWebhookVerificationException) {
            return Response::text('Invalid webhook.', 400)->withHeader('Cache-Control', 'no-store');
        } catch (InvalidArgumentException) {
            return Response::text('Invalid webhook order.', 400)->withHeader('Cache-Control', 'no-store');
        }
    }
}
