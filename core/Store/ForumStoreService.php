<?php

declare(strict_types=1);

namespace Forwext\Core\Store;

use DateTimeImmutable;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Payment\PaymentAttemptState;
use Forwext\Core\Payment\PaymentCreateRequest;
use Forwext\Core\Payment\PaymentProviderException;
use Forwext\Core\Payment\PaymentProviderRegistry;
use Forwext\Core\Payment\PaymentWebhookRequest;
use Forwext\Core\Payment\PaymentWebhookEvent;
use Forwext\Core\Payment\PaymentWebhookVerificationException;
use Forwext\Core\Subscription\SubscriptionPurchase;
use Forwext\Core\Subscription\SubscriptionService;
use InvalidArgumentException;
use UnexpectedValueException;
use Throwable;

/**
 * @phpstan-type StoreProduct array{product_id:string,product_key:string,product_type:string,title:string,description:string,price_minor:int,currency:string,duration_days:?int,subscription_plan_id:?string,active:int,sort_order:int,plan_name:?string,plan_duration:?int}
 * @phpstan-type StoreOrder array{order_id:string,product_title:string,product_type:string,amount_minor:int,currency:string,status:string,buyer_note:string,created_at_utc:string,updated_at_utc:string}
 * @phpstan-type ManagedStoreOrder array{order_id:string,product_title:string,product_type:string,amount_minor:int,currency:string,status:string,buyer_note:string,staff_note:string,created_at_utc:string,updated_at_utc:string,username:string}
 */
final readonly class ForumStoreService
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private PermissionAuthorizer $authorizer,
        private PaymentProviderRegistry $providers,
        private SubscriptionService $subscriptions,
    ) {
    }

    /** @return list<string> */
    public function providerKeys(): array
    {
        return $this->providers->keys();
    }
    /** @return list<string> */
    public function checkoutProviderKeys(): array
    {
        return array_values(array_filter($this->providers->keys(), fn (string $key): bool => $this->providers->require($key)->capabilities()->storeCheckout));
    }
    /** @return list<string> */
    public function subscriptionProviderKeys(): array
    {
        return $this->providers->subscriptionKeys();
    }

    /** @return list<StoreProduct> */
    public function products(bool $activeOnly = true): array
    {
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT p.*,s.name AS plan_name,s.duration_days AS plan_duration '
            . 'FROM forwext_store_products p LEFT JOIN forwext_subscription_plans s ON s.plan_id=p.subscription_plan_id '
            . ($activeOnly ? 'WHERE p.active=1 AND (p.product_type<>\'membership\' OR s.active=1) ' : '')
            . 'ORDER BY p.sort_order,p.title,p.product_id LIMIT 500'
        ));
        return array_map(self::normalizeProduct(...), $rows);
    }

    /** @return list<ManagedStoreOrder> */
    public function orders(EntityId $actor): array
    {
        $this->require($actor, 'store.manage');
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT o.*,u.username FROM forwext_store_orders o '
            . 'INNER JOIN forwext_users u ON u.user_id=o.buyer_user_id '
            . 'ORDER BY FIELD(o.status,\'pending\',\'pending_payment\',\'authorized\',\'paid\',\'payment_failed\',\'refunded\',\'fulfilled\',\'cancelled\'),o.created_at_utc DESC LIMIT 500'
        ));
        return array_map(self::normalizeManagedOrder(...), $rows);
    }

    /** @return list<StoreOrder> */
    public function ordersForUser(EntityId $actor): array
    {
        $this->require($actor, 'store.purchase');
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT order_id,product_title,product_type,amount_minor,currency,status,buyer_note,created_at_utc,updated_at_utc '
            . 'FROM forwext_store_orders WHERE buyer_user_id=:buyer ORDER BY created_at_utc DESC LIMIT 100',
            ['buyer' => $actor->value()]
        ));
        return array_map(self::normalizeOrder(...), $rows);
    }

    /** @param array<string,mixed> $input */
    public function saveProduct(EntityId $actor, array $input): void
    {
        $this->require($actor, 'store.manage');
        $id = self::optional($input, 'product_id', 32);
        if ($id !== null && !preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new InvalidArgumentException('Store product id is invalid.');
        }
        $key = strtolower(self::required($input, 'product_key', 64));
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $key) !== 1) {
            throw new InvalidArgumentException('Store product key is invalid.');
        }
        $type = self::required($input, 'product_type', 24);
        if (!in_array($type, ['membership','advertising','permanent'], true)) {
            throw new InvalidArgumentException('Store product type is invalid.');
        }
        $title = self::required($input, 'title', 160);
        $description = self::optional($input, 'description', 20000) ?? '';
        $price = self::money(self::required($input, 'price', 32));
        $currency = strtoupper(self::required($input, 'currency', 3));
        if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new InvalidArgumentException('Currency is invalid.');
        }
        $duration = self::optionalInt($input, 'duration_days', 1, 3650);
        $plan = self::optional($input, 'subscription_plan_id', 32);
        if ($type === 'membership') {
            if ($plan === null || !preg_match('/^[a-f0-9]{32}$/D', $plan)) {
                throw new InvalidArgumentException('A membership product must be linked to a subscription plan.');
            }
            $linked = $this->database->fetchOne(new CompiledQuery(
                'SELECT price_minor,currency,duration_days FROM forwext_subscription_plans WHERE plan_id=:id LIMIT 1',
                ['id' => $plan]
            ));
            if ($linked === null) {
                throw new InvalidArgumentException('The linked subscription plan does not exist.');
            }
            if (
                self::rowInt($linked, 'price_minor') !== $price || strtoupper(self::rowString($linked, 'currency')) !== $currency
                || self::rowNullableInt($linked, 'duration_days') !== $duration
            ) {
                throw new InvalidArgumentException('Store membership price, currency and duration must match its subscription plan.');
            }
        } else {
            if ($plan !== null || $duration !== null) {
                throw new InvalidArgumentException('Only membership products can link subscription plans or set a duration.');
            }
        }
        $sort = self::optionalInt($input, 'sort_order', 0, 65535) ?? 100;
        $active = ($input['active'] ?? null) === '1';
        $now = (new DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $productId = $id ?? bin2hex(random_bytes(16));
        $keyOwner = $this->database->fetchOne(new CompiledQuery(
            'SELECT product_id FROM forwext_store_products WHERE product_key=:key LIMIT 1',
            ['key' => $key],
        ));
        if ($keyOwner !== null && self::rowString($keyOwner, 'product_id') !== $productId) {
            throw new InvalidArgumentException('Store product key is already in use.');
        }

        if ($id === null) {
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_store_products '
                . '(product_id,product_key,product_type,title,description,price_minor,currency,duration_days,subscription_plan_id,active,sort_order,created_by_user_id,updated_by_user_id,created_at_utc,updated_at_utc) '
                . 'VALUES (:id,:key,:type,:title,:description,:price,:currency,:duration,:plan,:active,:sort,:created_by,:updated_by,:created_at,:updated_at)',
                ['id' => $productId,'key' => $key,'type' => $type,'title' => $title,'description' => $description,'price' => $price,
                    'currency' => $currency,'duration' => $duration,'plan' => $plan,'active' => $active,'sort' => $sort,
                    'created_by' => $actor->value(),'updated_by' => $actor->value(),'created_at' => $now,'updated_at' => $now],
            ));
            return;
        }

        if ($this->database->fetchOne(new CompiledQuery(
            'SELECT product_id FROM forwext_store_products WHERE product_id=:id LIMIT 1',
            ['id' => $productId],
        )) === null) {
            throw new InvalidArgumentException('Store product does not exist.');
        }
        $this->database->execute(new CompiledQuery(
            'UPDATE forwext_store_products SET product_key=:key,product_type=:type,title=:title,description=:description,'
            . 'price_minor=:price,currency=:currency,duration_days=:duration,subscription_plan_id=:plan,active=:active,'
            . 'sort_order=:sort,updated_by_user_id=:updated_by,updated_at_utc=:updated_at WHERE product_id=:id',
            ['id' => $productId,'key' => $key,'type' => $type,'title' => $title,'description' => $description,'price' => $price,
                'currency' => $currency,'duration' => $duration,'plan' => $plan,'active' => $active,'sort' => $sort,
                'updated_by' => $actor->value(),'updated_at' => $now],
        ));
    }

    /** @return array{order_id:string,state:PaymentAttemptState,checkout_url:?string} */
    public function requestPurchase(EntityId $actor, string $productId, string $providerKey, string $idempotencyKey, string $returnPath, string $cancelPath, string $note = ''): array
    {
        $this->require($actor, 'store.purchase');
        if (
            preg_match('/^[a-f0-9]{32}$/D', $productId) !== 1
            || preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $providerKey) !== 1
            || preg_match('/^[a-f0-9]{32}$/D', $idempotencyKey) !== 1
            || strlen($note) > 1000 || preg_match('//u', $note) !== 1
        ) {
            throw new InvalidArgumentException('Store purchase request is invalid.');
        }
        $provider = $this->providers->find($providerKey);
        if ($provider === null || !$provider->capabilities()->storeCheckout) {
            throw new InvalidArgumentException('Store payment provider is not available.');
        }
        $rawProduct = $this->database->fetchOne(new CompiledQuery(
            'SELECT * FROM forwext_store_products WHERE product_id=:id AND active=1 LIMIT 1',
            ['id' => $productId]
        ));
        if ($rawProduct === null) {
            throw new InvalidArgumentException('Store product is unavailable.');
        }
        $row = self::normalizeProduct($rawProduct);
        $existing = $this->database->fetchOne(new CompiledQuery(
            'SELECT order_id,status,checkout_url FROM forwext_store_orders WHERE buyer_user_id=:buyer AND product_id=:product AND provider_key=:provider AND idempotency_key=:idem LIMIT 1',
            ['buyer' => $actor->value(),'product' => $productId,'provider' => $providerKey,'idem' => $idempotencyKey]
        ));
        if ($existing !== null) {
            $existingStatus = self::rowString($existing, 'status');
            $checkoutUrl = self::rowNullableString($existing, 'checkout_url');
            $state = PaymentAttemptState::tryFrom($existingStatus)
                ?? ($existingStatus === 'payment_failed' ? PaymentAttemptState::Failed : PaymentAttemptState::Pending);
            return ['order_id' => self::rowString($existing, 'order_id'),'state' => $state,'checkout_url' => $checkoutUrl];
        }
        if ($row['product_type'] === 'membership') {
            if ($row['subscription_plan_id'] === null || preg_match('/^[a-f0-9]{32}$/D', $row['subscription_plan_id']) !== 1) {
                throw new InvalidArgumentException('Store membership plan is invalid.');
            }
            $plan = $this->database->fetchOne(new CompiledQuery(
                'SELECT price_minor,currency,duration_days,active FROM forwext_subscription_plans WHERE plan_id=:id LIMIT 1',
                ['id' => $row['subscription_plan_id']]
            ));
            if (
                $plan === null || self::rowInt($plan, 'active') !== 1 || self::rowInt($plan, 'price_minor') !== $row['price_minor']
                || strtoupper(self::rowString($plan, 'currency')) !== strtoupper($row['currency'])
                || self::rowNullableInt($plan, 'duration_days') !== $row['duration_days']
            ) {
                throw new InvalidArgumentException('Store membership product no longer matches its active plan.');
            }
            $purchase = $this->subscriptions->initiatePurchase(
                $actor,
                EntityId::fromString($row['subscription_plan_id']),
                $providerKey,
                $idempotencyKey,
                $returnPath,
                $cancelPath,
                new DateTimeImmutable('now', new \DateTimeZone('UTC'))
            );
            $status = match ($purchase->state) {
                PaymentAttemptState::Paid=>'paid',PaymentAttemptState::Authorized=>'authorized',PaymentAttemptState::Failed,PaymentAttemptState::Cancelled=>'payment_failed',default=>'pending_payment'
            };
            $now = (new DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_store_orders(order_id,product_id,buyer_user_id,product_key,product_title,product_type,amount_minor,currency,duration_days,status,provider_key,idempotency_key,provider_reference,checkout_url,paid_at_utc,buyer_note,created_at_utc,updated_at_utc) '
                . "VALUES (:id,:product,:buyer,:key,:title,:type,:price,:currency,:duration,:status,:provider,:idem,:reference,:url,:paid,'',:created,:updated) "
                . 'ON DUPLICATE KEY UPDATE order_id=order_id',
                ['id' => $purchase->purchaseId->value(),'product' => $productId,'buyer' => $actor->value(),'key' => $row['product_key'],
                    'title' => $row['title'],'type' => 'membership','price' => $row['price_minor'],'currency' => $row['currency'],
                    'duration' => $row['duration_days'],'status' => $status,'provider' => $providerKey,'idem' => $idempotencyKey,
                    'reference' => $purchase->providerReference,'url' => $purchase->checkoutUrl,
                    'paid' => $purchase->activatedAt?->format('Y-m-d H:i:s.u'),'created' => $now,'updated' => $now]
            ));
            return ['order_id' => $purchase->purchaseId->value(),'state' => $purchase->state,'checkout_url' => $purchase->checkoutUrl];
        }
        if ($row['price_minor'] < 1) {
            throw new InvalidArgumentException('Store product price must be positive.');
        }
        $recent = self::scalarInt($this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_store_orders WHERE buyer_user_id=:buyer AND created_at_utc>=:since',
            ['buyer' => $actor->value(),'since' => (new DateTimeImmutable('now'))->modify('-10 minutes')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u')]
        )));
        if ($recent >= 10) {
            throw new InvalidArgumentException('Store purchase request rate limit reached.');
        }
        $orderId = bin2hex(random_bytes(16));
        $now = (new DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $this->database->execute(new CompiledQuery(
            'INSERT INTO forwext_store_orders(order_id,product_id,buyer_user_id,product_key,product_title,product_type,amount_minor,currency,duration_days,status,provider_key,idempotency_key,buyer_note,created_at_utc,updated_at_utc) '
            . 'VALUES (:id,:product,:buyer,:key,:title,:type,:price,:currency,NULL,\'pending\',:provider,:idem,:note,:created_at,:updated_at)',
            ['id' => $orderId,'product' => $productId,'buyer' => $actor->value(),'key' => $row['product_key'],'title' => $row['title'],
                'type' => $row['product_type'],'price' => $row['price_minor'],'currency' => $row['currency'],'provider' => $providerKey,
                'idem' => $idempotencyKey,'note' => trim($note),'created_at' => $now,'updated_at' => $now]
        ));
        try {
            $result = $provider->create(new PaymentCreateRequest(
                EntityId::fromString($orderId),
                EntityId::fromString($orderId),
                $actor,
                $row['price_minor'],
                strtoupper($row['currency']),
                $idempotencyKey,
                $returnPath,
                $cancelPath
            ));
        } catch (Throwable $exception) {
            $this->database->execute(new CompiledQuery(
                'UPDATE forwext_store_orders SET status=\'payment_failed\',updated_at_utc=:now WHERE order_id=:id AND status=\'pending\'',
                ['now' => $now,'id' => $orderId]
            ));
            throw new PaymentProviderException('Store payment initiation failed.', previous:$exception);
        }
        if ($result->state === PaymentAttemptState::Refunded) {
            throw new PaymentProviderException('Store provider returned an invalid initiation state.');
        }
        $status = match ($result->state) {
            PaymentAttemptState::Paid=>'paid',PaymentAttemptState::Failed,PaymentAttemptState::Cancelled=>'payment_failed',PaymentAttemptState::Authorized=>'authorized',default=>'pending_payment'
        };
        $this->database->execute(new CompiledQuery(
            'UPDATE forwext_store_orders SET status=:status,provider_reference=:reference,checkout_url=:url,paid_at_utc=:paid,updated_at_utc=:now WHERE order_id=:id AND status=\'pending\'',
            ['status' => $status,'reference' => $result->providerReference,'url' => $result->checkoutUrl,
                'paid' => $result->state === PaymentAttemptState::Paid ? $now : null,'now' => $now,'id' => $orderId]
        ));
        return ['order_id' => $orderId,'state' => $result->state,'checkout_url' => $result->checkoutUrl];
    }

    public function syncMembershipPurchase(SubscriptionPurchase $purchase): void
    {
        $status = match ($purchase->state) {
            PaymentAttemptState::Paid=>'paid',PaymentAttemptState::Authorized=>'authorized',PaymentAttemptState::Failed,PaymentAttemptState::Cancelled=>'payment_failed',PaymentAttemptState::Refunded=>'refunded',default=>'pending_payment'
        };
        $this->database->execute(new CompiledQuery(
            "UPDATE forwext_store_orders SET status=:status,provider_reference=COALESCE(provider_reference,:reference),checkout_url=:url,paid_at_utc=:paid,updated_at_utc=:updated WHERE order_id=:id AND product_type='membership'",
            ['status' => $status,'reference' => $purchase->providerReference,'url' => $purchase->checkoutUrl,
                'paid' => $purchase->activatedAt?->format('Y-m-d H:i:s.u'),'updated' => $purchase->updatedAt->format('Y-m-d H:i:s.u'),'id' => $purchase->purchaseId->value()]
        ));
    }

    public function handleWebhook(string $providerKey, PaymentWebhookRequest $request): void
    {
        $provider = $this->providers->find($providerKey);
        if ($provider === null) {
            throw new InvalidArgumentException('Store webhook provider is invalid.');
        }
        try {
            $event = $provider->verifyWebhook($request);
        } catch (PaymentWebhookVerificationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new PaymentWebhookVerificationException('Store webhook verification failed.', previous:$exception);
        }
        $this->handleVerifiedWebhook($providerKey, $request, $event);
    }

    public function hasOrderForWebhook(string $providerKey, PaymentWebhookEvent $event): bool
    {
        $query = $event->attemptId !== null
            ? new CompiledQuery('SELECT order_id FROM forwext_store_orders WHERE order_id=:id AND provider_key=:provider LIMIT 1', ['id' => $event->attemptId->value(), 'provider' => $providerKey])
            : new CompiledQuery('SELECT order_id FROM forwext_store_orders WHERE provider_reference=:reference AND provider_key=:provider LIMIT 1', ['reference' => $event->providerReference, 'provider' => $providerKey]);
        return $this->database->fetchOne($query) !== null;
    }

    /** Apply a provider-verified event. Call only after provider signature verification. */
    public function handleVerifiedWebhook(string $providerKey, PaymentWebhookRequest $request, PaymentWebhookEvent $event): void
    {
        $query = $event->attemptId !== null
            ? new CompiledQuery('SELECT * FROM forwext_store_orders WHERE order_id=:id AND provider_key=:provider LIMIT 1', ['id' => $event->attemptId->value(),'provider' => $providerKey])
            : new CompiledQuery('SELECT * FROM forwext_store_orders WHERE provider_reference=:reference AND provider_key=:provider LIMIT 1', ['reference' => $event->providerReference,'provider' => $providerKey]);
        $order = $this->database->fetchOne($query);
        if (
            $order === null || ($event->providerReference !== null && self::rowNullableString($order, 'provider_reference') !== null
            && !hash_equals(self::rowString($order, 'provider_reference'), $event->providerReference))
            || ($event->amountMinor !== null && self::rowInt($order, 'amount_minor') !== $event->amountMinor)
            || ($event->currency !== null && !hash_equals(self::rowString($order, 'currency'), $event->currency))
        ) {
            throw new InvalidArgumentException('Store webhook does not match its order.');
        }
        $orderId = self::rowString($order, 'order_id');
        $now = $request->receivedAt->format('Y-m-d H:i:s.u');
        $claimToken = bin2hex(random_bytes(16));
        $this->database->transaction(function () use ($providerKey, $event, $orderId, $now, $claimToken): void {
            // Claim/lock the globally unique provider event before touching the order.
            // Concurrent deliveries then serialize on (provider_key,event_id), including
            // when the provider retries the same event while the first transaction commits.
            $this->database->execute(new CompiledQuery(
                'INSERT INTO forwext_store_webhook_events(provider_key,event_id,order_id,received_at_utc,claim_token) VALUES (:provider,:event,:order,:now,:claim) ON DUPLICATE KEY UPDATE event_id=event_id',
                ['provider' => $providerKey,'event' => $event->eventId,'order' => $orderId,'now' => $now,'claim' => $claimToken]
            ));
            $existingEvent = $this->database->fetchOne(new CompiledQuery(
                'SELECT order_id,claim_token FROM forwext_store_webhook_events WHERE provider_key=:provider AND event_id=:event LIMIT 1 FOR UPDATE',
                ['provider' => $providerKey,'event' => $event->eventId]
            ));
            if ($existingEvent === null) {
                throw new InvalidArgumentException('Store webhook event could not be recorded.');
            }
            if (!hash_equals(self::rowString($existingEvent, 'order_id'), $orderId)) {
                throw new InvalidArgumentException('Store webhook event was already applied to another order.');
            }
            // Only the transaction that inserted its unpredictable claim token may apply
            // the event. This does not depend on PDO/MySQL rowCount or FOUND_ROWS settings.
            $storedClaimToken = self::rowNullableString($existingEvent, 'claim_token');
            if ($storedClaimToken === null || !hash_equals($storedClaimToken, $claimToken)) {
                return;
            }
            $lockedOrder = $this->database->fetchOne(new CompiledQuery(
                'SELECT status FROM forwext_store_orders WHERE order_id=:id FOR UPDATE',
                ['id' => $orderId]
            ));
            if ($lockedOrder === null) {
                throw new InvalidArgumentException('Store order no longer exists.');
            }
            $current = self::rowString($lockedOrder, 'status');
            $shouldApply = !in_array($current, ['fulfilled','refunded'], true)
                && !($current === 'paid' && in_array($event->state, [PaymentAttemptState::Pending,PaymentAttemptState::RequiresAction,PaymentAttemptState::Authorized,PaymentAttemptState::Failed,PaymentAttemptState::Cancelled], true));
            if ($shouldApply) {
                $status = match ($event->state) {
                    PaymentAttemptState::Paid=>'paid',PaymentAttemptState::Authorized=>'authorized',PaymentAttemptState::Failed,PaymentAttemptState::Cancelled=>'payment_failed',PaymentAttemptState::Refunded=>'refunded',default=>'pending_payment'
                };
                $this->database->execute(new CompiledQuery(
                    'UPDATE forwext_store_orders SET status=:status,provider_reference=COALESCE(provider_reference,:reference),paid_at_utc=:paid,updated_at_utc=:now WHERE order_id=:id',
                    ['status' => $status,'reference' => $event->providerReference,'paid' => $event->state === PaymentAttemptState::Paid ? $now : null,'now' => $now,'id' => $orderId]
                ));
            }
            // The token is only a transaction-local claim marker; remove it after
            // handling so the event ledger retains no unnecessary random token.
            $this->database->execute(new CompiledQuery(
                'UPDATE forwext_store_webhook_events SET claim_token=NULL WHERE provider_key=:provider AND event_id=:event AND claim_token=:claim',
                ['provider' => $providerKey,'event' => $event->eventId,'claim' => $claimToken]
            ));
        });
    }

    public function updateOrder(EntityId $actor, string $orderId, string $status, string $staffNote = ''): void
    {
        $this->require($actor, 'store.manage');
        if (
            preg_match('/^[a-f0-9]{32}$/D', $orderId) !== 1 || $status !== 'fulfilled'
            || strlen($staffNote) > 1000 || preg_match('//u', $staffNote) !== 1
        ) {
            throw new InvalidArgumentException('Store order update is invalid.');
        }
        $this->database->execute(new CompiledQuery(
            'UPDATE forwext_store_orders SET status=:status,staff_note=:note,updated_at_utc=:now WHERE order_id=:id AND status=\'paid\'',
            ['status' => $status,'note' => trim($staffNote),'now' => (new DateTimeImmutable('now'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),'id' => $orderId]
        ));
    }

    private function require(EntityId $actor, string $permission): void
    {
        $decision = $this->authorizer->resolve($actor, PermissionKey::fromString($permission));
        if (!$decision->isAllowed()) {
            throw new PermissionDeniedException($decision);
        }
    }
    /** @param array<string,mixed> $data */
    private static function required(array $data, string $key, int $max): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $max || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('Store field is invalid: ' . $key);
        }
        return trim($value);
    }
    /** @param array<string,mixed> $data */
    private static function optional(array $data, string $key, int $max): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || strlen($value) > $max || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('Store field is invalid: ' . $key);
        }
        return trim($value) === '' ? null : trim($value);
    }
    /** @param array<string,mixed> $data */
    private static function optionalInt(array $data, string $key, int $min, int $max): ?int
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Store number is invalid.');
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        if ($parsed === false || $parsed < $min || $parsed > $max) {
            throw new InvalidArgumentException('Store number is out of range.');
        }return $parsed;
    }
    private static function money(string $value): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new InvalidArgumentException('Store price is invalid.');
        }
        [$whole,$fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int)$whole * 100) + (int)str_pad($fraction, 2, '0');
    }

    /** @param array<string,mixed> $row
     *  @return StoreProduct
     */
    private static function normalizeProduct(array $row): array
    {
        return [
            'product_id' => self::rowString($row, 'product_id'),'product_key' => self::rowString($row, 'product_key'),
            'product_type' => self::rowString($row, 'product_type'),'title' => self::rowString($row, 'title'),
            'description' => self::rowString($row, 'description'),'price_minor' => self::rowInt($row, 'price_minor'),
            'currency' => self::rowString($row, 'currency'),'duration_days' => self::rowNullableInt($row, 'duration_days'),
            'subscription_plan_id' => self::rowNullableString($row, 'subscription_plan_id'),'active' => self::rowInt($row, 'active'),
            'sort_order' => self::rowInt($row, 'sort_order'),'plan_name' => self::rowNullableString($row, 'plan_name'),
            'plan_duration' => self::rowNullableInt($row, 'plan_duration'),
        ];
    }

    /** @param array<string,mixed> $row
     *  @return StoreOrder
     */
    private static function normalizeOrder(array $row): array
    {
        return [
            'order_id' => self::rowString($row, 'order_id'),'product_title' => self::rowString($row, 'product_title'),
            'product_type' => self::rowString($row, 'product_type'),'amount_minor' => self::rowInt($row, 'amount_minor'),
            'currency' => self::rowString($row, 'currency'),'status' => self::rowString($row, 'status'),
            'buyer_note' => self::rowString($row, 'buyer_note'),'created_at_utc' => self::rowString($row, 'created_at_utc'),
            'updated_at_utc' => self::rowString($row, 'updated_at_utc'),
        ];
    }

    /** @param array<string,mixed> $row
     *  @return ManagedStoreOrder
     */
    private static function normalizeManagedOrder(array $row): array
    {
        return self::normalizeOrder($row) + [
            'staff_note' => self::rowString($row, 'staff_note'),'username' => self::rowString($row, 'username'),
        ];
    }

    /** @param array<string,mixed> $row */
    private static function rowString(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException('Store query returned an invalid string field.');
        }
        return $value;
    }

    /** @param array<string,mixed> $row */
    private static function rowNullableString(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new UnexpectedValueException('Store query returned an invalid nullable string field.');
        }
        return $value;
    }

    /** @param array<string,mixed> $row */
    private static function rowInt(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1) {
            return (int)$value;
        }
        throw new UnexpectedValueException('Store query returned an invalid integer field.');
    }

    /** @param array<string,mixed> $row */
    private static function rowNullableInt(array $row, string $key): ?int
    {
        if (!array_key_exists($key, $row) || $row[$key] === null) {
            return null;
        }
        return self::rowInt($row, $key);
    }

    private static function scalarInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1) {
            return (int)$value;
        }
        throw new UnexpectedValueException('Store query returned an invalid count.');
    }
}
