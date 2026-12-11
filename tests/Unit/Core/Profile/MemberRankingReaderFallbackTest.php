<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Profile;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseException;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Profile\MemberRankingReader;
use PHPUnit\Framework\TestCase;
use Closure;

final class MemberRankingReaderFallbackTest extends TestCase
{
    public function testPointsRankingFallsBackToAccountAgeWhenLegacyPostSchemaFails(): void
    {
        $database = new MemberRankingFallbackQueryExecutor();
        $database->failWhen = static fn (string $sql): bool => str_contains($sql, 'forwext_post_reactions')
            || str_contains($sql, 'forwext_posts');
        $database->rows = [[
            'user_id' => '0123456789abcdef0123456789abcdef',
            'username' => 'Ada',
            'created_at_utc' => '2020-01-01 00:00:00.000000',
            'last_seen_at_utc' => null,
            'post_count' => 0,
            'reaction_score' => 0,
            'solution_count' => 0,
            'listing_count' => 0,
            'points' => 6000,
        ]];

        $rows = (new MemberRankingReader($database))->top('points');

        self::assertCount(3, $database->queries);
        self::assertStringContainsString('forwext_post_reactions', $database->queries[0]);
        self::assertStringNotContainsString('forwext_post_reactions', $database->queries[1]);
        self::assertStringContainsString('forwext_posts', $database->queries[1]);
        self::assertStringNotContainsString('forwext_posts', $database->queries[2]);
        self::assertStringNotContainsString('forwext_threads', $database->queries[2]);
        self::assertStringContainsString("COALESCE(`profiles`.`profile_visibility`,'public')='public'", $database->queries[2]);
        foreach ($database->queries as $query) {
            self::assertStringContainsString('ORDER BY `points` DESC', $query);
            self::assertStringNotContainsString('`metrics`.`points`', $query);
        }
        self::assertSame('Ada', $rows[0]['username']);
        self::assertSame(6000, $rows[0]['points']);
    }

    public function testNonPointsRankingsDoNotHideDatabaseFailures(): void
    {
        $database = new MemberRankingFallbackQueryExecutor();
        $database->failWhen = static fn (string $sql): bool => true;

        try {
            (new MemberRankingReader($database))->top('messages');
            self::fail('The database error should be propagated for non-points rankings.');
        } catch (DatabaseException) {
            self::assertCount(1, $database->queries);
        }
    }
}

final class MemberRankingFallbackQueryExecutor implements QueryExecutor
{
    /** @var list<string> */
    public array $queries = [];

    /** @var list<array<string,mixed>> */
    public array $rows = [];

    public ?Closure $failWhen = null;

    public function execute(CompiledQuery $query): int
    {
        return 0;
    }

    public function fetchOne(CompiledQuery $query): ?array
    {
        return null;
    }

    public function fetchAll(CompiledQuery $query): array
    {
        $this->queries[] = $query->sql;
        if ($this->failWhen !== null && ($this->failWhen)($query->sql)) {
            throw new DatabaseException('Simulated missing legacy schema field.');
        }
        return $this->rows;
    }

    public function fetchValue(CompiledQuery $query): mixed
    {
        return null;
    }
}
