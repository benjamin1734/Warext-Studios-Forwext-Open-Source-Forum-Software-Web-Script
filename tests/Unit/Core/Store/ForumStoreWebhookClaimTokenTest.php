<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Store;

use Closure;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Payment\PaymentAttemptState;
use Forwext\Core\Payment\PaymentProviderRegistry;
use Forwext\Core\Payment\PaymentWebhookEvent;
use Forwext\Core\Payment\PaymentWebhookRequest;
use Forwext\Core\Store\ForumStoreService;
use Forwext\Core\Subscription\SubscriptionService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

final class ForumStoreWebhookClaimTokenTest extends TestCase
{
    public function testDuplicateDeliveryIsIgnoredEvenWhenNoOpUpsertReportsOneAffectedRow(): void
    {
        $orderId = str_repeat('a', 32);
        $database = new ForumStoreWebhookClaimTokenDatabase($orderId);
        $service = $this->service($database);
        $request = new PaymentWebhookRequest('', [], new \DateTimeImmutable('2026-12-14T10:00:00Z'));
        $event = $this->event('event-1', $orderId, 'ref-1');

        $service->handleVerifiedWebhook('test', $request, $event);
        $service->handleVerifiedWebhook('test', $request, $event);

        self::assertSame('paid', $database->orders[$orderId]['status']);
        self::assertCount(1, $database->statusUpdates);
        self::assertSame(1, $database->duplicateUpserts);
        self::assertNull($database->events['test:event-1']['claim_token']);
    }

    public function testExistingEventCannotBeReusedForAnotherOrder(): void
    {
        $firstOrderId = str_repeat('a', 32);
        $secondOrderId = str_repeat('b', 32);
        $database = new ForumStoreWebhookClaimTokenDatabase($firstOrderId, $secondOrderId);
        $service = $this->service($database);
        $request = new PaymentWebhookRequest('', [], new \DateTimeImmutable('2026-12-14T10:00:00Z'));

        $service->handleVerifiedWebhook('test', $request, $this->event('event-1', $firstOrderId, 'ref-1'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Store webhook event was already applied to another order.');
        $service->handleVerifiedWebhook('test', $request, $this->event('event-1', $secondOrderId, 'ref-2'));
    }

    private function service(ForumStoreWebhookClaimTokenDatabase $database): ForumStoreService
    {
        $authorizer = (new ReflectionClass(\Forwext\Core\Domain\Access\Permission\PermissionAuthorizer::class))
            ->newInstanceWithoutConstructor();
        $providers = (new ReflectionClass(PaymentProviderRegistry::class))->newInstanceWithoutConstructor();
        $subscriptions = (new ReflectionClass(SubscriptionService::class))->newInstanceWithoutConstructor();

        return new ForumStoreService($database, $authorizer, $providers, $subscriptions);
    }

    private function event(string $eventId, string $orderId, string $reference): PaymentWebhookEvent
    {
        return new PaymentWebhookEvent(
            $eventId,
            PaymentAttemptState::Paid,
            EntityId::fromString($orderId),
            $reference,
            null,
            1500,
            'TRY',
            new \DateTimeImmutable('2026-12-14T09:59:00Z'),
        );
    }
}

/** @internal Test double intentionally reports FOUND_ROWS-style affected counts for duplicate upserts. */
final class ForumStoreWebhookClaimTokenDatabase implements TransactionalQueryExecutor
{
    /** @var array<string,array<string,mixed>> */
    public array $orders = [];

    /** @var array<string,array{order_id:string,claim_token:?string}> */
    public array $events = [];

    /** @var list<CompiledQuery> */
    public array $statusUpdates = [];

    public int $duplicateUpserts = 0;

    private bool $transaction = false;

    public function __construct(string ...$orderIds)
    {
        foreach ($orderIds as $index => $orderId) {
            $this->orders[$orderId] = [
                'order_id' => $orderId,
                'provider_reference' => 'ref-' . ($index + 1),
                'amount_minor' => 1500,
                'currency' => 'TRY',
                'status' => 'pending_payment',
            ];
        }
    }

    public function execute(CompiledQuery $query): int
    {
        if (str_starts_with($query->sql, 'INSERT INTO forwext_store_webhook_events')) {
            $key = $query->parameters['provider'] . ':' . $query->parameters['event'];
            if (isset($this->events[$key])) {
                ++$this->duplicateUpserts;
                return 1; // Simulate MYSQL_ATTR_FOUND_ROWS being enabled.
            }
            $this->events[$key] = [
                'order_id' => $query->parameters['order'],
                'claim_token' => $query->parameters['claim'],
            ];
            return 1;
        }

        if (str_starts_with($query->sql, 'UPDATE forwext_store_webhook_events SET claim_token=NULL')) {
            $key = $query->parameters['provider'] . ':' . $query->parameters['event'];
            if (isset($this->events[$key]) && $this->events[$key]['claim_token'] === $query->parameters['claim']) {
                $this->events[$key]['claim_token'] = null;
                return 1;
            }
            return 0;
        }

        if (str_starts_with($query->sql, 'UPDATE forwext_store_orders SET status=')) {
            $this->orders[$query->parameters['id']]['status'] = $query->parameters['status'];
            $this->statusUpdates[] = $query;
            return 1;
        }

        throw new RuntimeException('Unexpected execute query: ' . $query->sql);
    }

    public function fetchOne(CompiledQuery $query): ?array
    {
        if (str_starts_with($query->sql, 'SELECT * FROM forwext_store_orders')) {
            return $this->orders[$query->parameters['id']] ?? null;
        }

        if (str_starts_with($query->sql, 'SELECT order_id,claim_token FROM forwext_store_webhook_events')) {
            $key = $query->parameters['provider'] . ':' . $query->parameters['event'];
            return $this->events[$key] ?? null;
        }

        if (str_starts_with($query->sql, 'SELECT status FROM forwext_store_orders')) {
            $order = $this->orders[$query->parameters['id']] ?? null;
            return $order === null ? null : ['status' => $order['status']];
        }

        throw new RuntimeException('Unexpected fetchOne query: ' . $query->sql);
    }

    public function fetchAll(CompiledQuery $query): array
    {
        throw new RuntimeException('Unused query.');
    }

    public function fetchValue(CompiledQuery $query): mixed
    {
        throw new RuntimeException('Unused query.');
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function transaction(Closure $callback): mixed
    {
        $this->transaction = true;
        try {
            return $callback($this);
        } finally {
            $this->transaction = false;
        }
    }
}
