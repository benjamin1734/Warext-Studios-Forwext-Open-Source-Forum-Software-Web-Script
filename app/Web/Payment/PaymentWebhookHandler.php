<?php

declare(strict_types=1);

namespace Forwext\App\Web\Payment;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Payment\PaymentService;
use Forwext\Core\Payment\PaymentWebhookRequest;
use Forwext\Core\Payment\PaymentWebhookVerificationException;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Store\ForumStoreService;
use InvalidArgumentException;

final readonly class PaymentWebhookHandler implements RequestHandlerInterface
{
    public function __construct(private PaymentService $payments, private BasePath $basePath, private ForumStoreService $store)
    {
    }

    public function handle(Request $request): Response
    {
        $params = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $provider = is_array($params) ? ($params['providerKey'] ?? null) : null;
        if (!is_string($provider) || preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $provider) !== 1) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        if (!in_array($provider, $this->payments->providerKeys(), true)) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        try {
            $webhookRequest = new PaymentWebhookRequest(
                $request->rawBody(),
                $request->headers()->all(),
                new DateTimeImmutable('now', new DateTimeZone('UTC'))
            );
            $event = $this->payments->verifyWebhookEvent($provider, $webhookRequest);
            if ($this->store->hasOrderForWebhook($provider, $event)) {
                $this->store->handleVerifiedWebhook($provider, $webhookRequest, $event);
                if ($provider === 'paytr') {
                    return Response::text('OK', 200)->withHeader('Cache-Control', 'no-store');
                }
                if ($provider === 'iyzico' && !str_starts_with(ltrim($request->rawBody()), '{')) {
                    return Response::redirect(
                        $this->basePath->prepend('/store') . '?' . http_build_query(['payment' => $event->state->value]),
                        303
                    )->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex,nofollow');
                }
                return new Response('', 204)->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex,nofollow');
            }
            $attempt = $this->payments->handleVerifiedWebhook($provider, $webhookRequest, $event);
            if ($provider === 'paytr') {
                return Response::text('OK', 200)->withHeader('Cache-Control', 'no-store');
            }
            // iyzico V3 server-to-server notifications must receive a successful
            // response; only the browser's form-token return should be redirected.
            if ($provider === 'iyzico' && !str_starts_with(ltrim($request->rawBody()), '{')) {
                return Response::redirect(
                    $this->basePath->prepend('/marketplace/orders/' . $attempt->orderId->value())
                    . '?' . http_build_query(['payment' => $attempt->state->value]),
                    303
                )->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex,nofollow');
            }
            return new Response('', 204)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        } catch (PaymentWebhookVerificationException | InvalidArgumentException) {
            return Response::text('Invalid webhook.', 400)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }
    }
}
