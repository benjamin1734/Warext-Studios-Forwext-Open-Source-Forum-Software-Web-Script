<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use Forwext\App\Web\Account\AccountDataExportHandler;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Request;
use Forwext\Core\Routing\BasePath;
use PHPUnit\Framework\TestCase;

final class AccountDataExportHandlerTest extends TestCase
{
    public function testExportQueriesOnlyAllowlistedOwnerDataAndPublicSupportReplies(): void
    {
        $userId = EntityId::fromString('11111111111111111111111111111111');
        $resolver = new class($userId) implements ProfileViewerResolver {
            public function __construct(private EntityId $userId) {}
            public function resolve(Request $request): ?EntityId { return $this->userId; }
        };
        $database = new class implements QueryExecutor {
            /** @var list<CompiledQuery> */
            public array $queries = [];
            public function execute(CompiledQuery $query): int { $this->queries[] = $query; return 0; }
            public function fetchOne(CompiledQuery $query): ?array { $this->queries[] = $query; return null; }
            public function fetchAll(CompiledQuery $query): array { $this->queries[] = $query; return [['fixture' => 'owned']]; }
            public function fetchValue(CompiledQuery $query): mixed { $this->queries[] = $query; return 0; }
        };
        $handler = new AccountDataExportHandler($resolver, $database, new BasePath(''));

        $response = $handler->handle(new Request(HttpMethod::Get, '/account/data-export'));
        $export = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->status());
        self::assertSame('private, no-store, max-age=0', $response->headers()->first('Cache-Control'));
        self::assertSame($userId->value(), $export['user_id']);
        self::assertArrayHasKey('forwext_user_legal_acceptances', $export['tables']);
        self::assertArrayHasKey('forwext_direct_messages', $export['tables']);
        self::assertArrayHasKey('forwext_marketplace_sales', $export['tables']);
        self::assertNotSame([], $database->queries);

        $supportMessages = array_values(array_filter(
            $database->queries,
            static fn (CompiledQuery $query): bool => str_contains($query->sql, 'forwext_support_ticket_messages'),
        ));
        self::assertCount(1, $supportMessages);
        self::assertStringContainsString("`visibility`='public'", $supportMessages[0]->sql);
        self::assertStringContainsString("`author_user_id`=:actor_id", $supportMessages[0]->sql);

        foreach ($database->queries as $query) {
            self::assertStringNotContainsString('information_schema', strtolower($query->sql));
            self::assertArrayHasKey('actor_id', $query->parameters);
            self::assertSame($userId->value(), $query->parameters['actor_id']);
            self::assertStringNotContainsString('client_fingerprint', $query->sql);
            self::assertStringNotContainsString('staff_note', $query->sql);
        }

        $buyerOrders = array_values(array_filter(
            $database->queries,
            static fn (CompiledQuery $query): bool => str_contains($query->sql, 'FROM `forwext_marketplace_orders` WHERE `buyer_user_id`=:actor_id'),
        ));
        self::assertCount(1, $buyerOrders);
        self::assertStringContainsString('`billing_json`', $buyerOrders[0]->sql);

        $sellerSales = array_values(array_filter(
            $database->queries,
            static fn (CompiledQuery $query): bool => str_contains($query->sql, 'FROM `forwext_marketplace_orders` WHERE `seller_user_id`=:actor_id'),
        ));
        self::assertCount(1, $sellerSales);
        self::assertStringNotContainsString('`billing_json`', $sellerSales[0]->sql);
    }
}
