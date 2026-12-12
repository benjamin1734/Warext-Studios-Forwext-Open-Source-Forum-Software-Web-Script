<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Store;

use Closure;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDefinition;
use Forwext\Core\Domain\Access\Permission\PermissionEffect;
use Forwext\Core\Domain\Access\Permission\PermissionEngine;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Access\Permission\PermissionRule;
use Forwext\Core\Domain\Access\Permission\PermissionRuleRepository;
use Forwext\Core\Domain\Access\Permission\PermissionSubjectType;
use Forwext\Core\Domain\Access\Permission\PermissionValueType;
use Forwext\Core\Domain\Access\UserAccessAssignment;
use Forwext\Core\Domain\Access\UserAccessAssignmentProvider;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Payment\PaymentProviderRegistry;
use Forwext\Core\Store\ForumStoreService;
use Forwext\Core\Subscription\SubscriptionService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ForumStoreProductPersistenceTest extends TestCase
{
    public function testDuplicateProductKeyCannotOverwriteAnotherProduct(): void
    {
        $actor = EntityId::fromString(str_repeat('a', 32));
        $otherProduct = str_repeat('b', 32);
        $database = new ForumStorePersistenceDatabase(static fn (CompiledQuery $query): ?array =>
            str_contains($query->sql, 'WHERE product_key=:key') ? ['product_id' => $otherProduct] : null
        );
        $service = $this->service($database, $actor);

        try {
            $service->saveProduct($actor, [
                'product_key' => 'existing-product',
                'product_type' => 'permanent',
                'title' => 'New title',
                'price' => '10.00',
                'currency' => 'TRY',
            ]);
            self::fail('A duplicate product key must be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Store product key is already in use.', $exception->getMessage());
        }

        self::assertSame([], $database->executed);
    }

    public function testCreateAndEditUseDistinctInsertAndUpdateStatements(): void
    {
        $actor = EntityId::fromString(str_repeat('a', 32));
        $productId = str_repeat('b', 32);
        $database = new ForumStorePersistenceDatabase(static function (CompiledQuery $query) use ($productId): ?array {
            if (str_contains($query->sql, 'WHERE product_key=:key')) {
                return str_contains($query->sql, 'product_key=:key') && ($query->parameters['key'] ?? '') === 'edited-product'
                    ? ['product_id' => $productId]
                    : null;
            }
            if (str_contains($query->sql, 'WHERE product_id=:id')) {
                return ['product_id' => $productId];
            }
            return null;
        });
        $service = $this->service($database, $actor);

        $service->saveProduct($actor, [
            'product_key' => 'new-product',
            'product_type' => 'permanent',
            'title' => 'New product',
            'price' => '10.00',
            'currency' => 'TRY',
        ]);
        $service->saveProduct($actor, [
            'product_id' => $productId,
            'product_key' => 'edited-product',
            'product_type' => 'permanent',
            'title' => 'Edited product',
            'price' => '12.00',
            'currency' => 'TRY',
        ]);

        self::assertCount(2, $database->executed);
        self::assertStringStartsWith('INSERT INTO forwext_store_products', $database->executed[0]->sql);
        self::assertStringStartsWith('UPDATE forwext_store_products SET', $database->executed[1]->sql);
        self::assertStringContainsString('WHERE product_id=:id', $database->executed[1]->sql);
        foreach ($database->executed as $query) {
            self::assertStringNotContainsString('ON DUPLICATE KEY UPDATE', $query->sql);
        }
    }

    private function service(ForumStorePersistenceDatabase $database, EntityId $actor): ForumStoreService
    {
        $groupId = EntityId::fromString('member');
        $assignments = new ForumStoreTestAssignments(new UserAccessAssignment($actor, $groupId));
        $authorizer = new PermissionAuthorizer(
            new PermissionEngine(new ForumStoreTestPermissionRules($groupId)),
            $assignments,
        );
        $subscriptions = (new ReflectionClass(SubscriptionService::class))->newInstanceWithoutConstructor();

        return new ForumStoreService($database, $authorizer, new PaymentProviderRegistry(), $subscriptions);
    }
}

final readonly class ForumStoreTestAssignments implements UserAccessAssignmentProvider
{
    public function __construct(private UserAccessAssignment $assignment)
    {
    }

    public function find(EntityId $userId): ?UserAccessAssignment
    {
        return $this->assignment->userId()->equals($userId) ? $this->assignment : null;
    }
}

final readonly class ForumStoreTestPermissionRules implements PermissionRuleRepository
{
    public function __construct(private EntityId $groupId)
    {
    }

    public function definition(PermissionKey $key): ?PermissionDefinition
    {
        return $key->value() === 'store.manage'
            ? new PermissionDefinition($key, PermissionValueType::Flag)
            : null;
    }

    public function rules(PermissionKey $key, UserAccessAssignment $assignment, ?EntityId $nodeId): array
    {
        return [new PermissionRule(PermissionSubjectType::Group, $this->groupId, PermissionEffect::Allow)];
    }
}

final class ForumStorePersistenceDatabase implements TransactionalQueryExecutor
{
    /** @var list<CompiledQuery> */
    public array $executed = [];

    /** @param Closure(CompiledQuery):?array $fetchOne */
    public function __construct(private readonly Closure $fetchOne)
    {
    }

    public function execute(CompiledQuery $query): int
    {
        $this->executed[] = $query;
        return 1;
    }

    public function fetchOne(CompiledQuery $query): ?array
    {
        return ($this->fetchOne)($query);
    }

    public function fetchAll(CompiledQuery $query): array
    {
        return [];
    }

    public function fetchValue(CompiledQuery $query): mixed
    {
        return null;
    }

    public function inTransaction(): bool
    {
        return false;
    }

    public function transaction(Closure $callback): mixed
    {
        return $callback($this);
    }
}
