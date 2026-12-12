<?php

declare(strict_types=1);

namespace Forwext\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AccountDataExportSecurityPolicyTest extends TestCase
{
    public function testExportUsesExplicitOwnershipAllowlistAndRateLimit(): void
    {
        $root = dirname(__DIR__, 2);
        $handler = file_get_contents($root . '/app/Web/Account/AccountDataExportHandler.php');
        $factory = file_get_contents($root . '/app/Web/WebApplicationFactory.php');
        if (!is_string($handler) || !is_string($factory)) {
            throw new RuntimeException('Account export policy source could not be read.');
        }

        self::assertStringContainsString('private const EXPORT_TABLES = [', $handler);
        self::assertStringNotContainsString('information_schema', strtolower($handler));
        self::assertStringNotContainsString('str_ends_with($name,', $handler);
        $ownerClause = <<<'SOURCE'
WHERE `' . $definition['owner'] . '`=:actor_id'
SOURCE;
        self::assertStringContainsString($ownerClause, $handler);
        self::assertStringContainsString("'condition' => \"`visibility`='public'\"", $handler);
        self::assertStringContainsString("'forwext_user_legal_acceptances' => ['owner' => 'user_id'", $handler);
        self::assertStringContainsString("'forwext_direct_messages' => ['owner' => 'author_user_id'", $handler);
        self::assertStringContainsString("'forwext_marketplace_sales' => ['table' => 'forwext_marketplace_orders'", $handler);
        self::assertStringNotContainsString("'client_fingerprint'", $handler);
        self::assertStringNotContainsString("'staff_note'", $handler);
        self::assertStringContainsString("new RateLimitPolicy('account.data-export', 5, 300)", $factory);
        self::assertStringContainsString("'forwext_user_ignores' => ['owner' => 'user_id'", $handler);
        self::assertStringNotContainsString("'owner' => 'ignored_user_id'", $handler);
        self::assertStringContainsString("'forwext_user_follows' => ['owner' => 'follower_user_id'", $handler);
    }
}
