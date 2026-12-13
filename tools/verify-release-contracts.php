<?php

declare(strict_types=1);

use Forwext\App\Web\Profile\MemberLeaderboardHandler;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\Request;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\SemanticVersion;
use Forwext\Core\Profile\MemberRankingReader;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Update\UpdateManifest;
use Forwext\Database\Migrations\Core\VerifyInstallerOwnerAccount;

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';

$expectedVersion = trim((string)file_get_contents($root . '/VERSION'));
$releaseNotes = (string)file_get_contents($root . '/RELEASE_NOTES.md');
$serviceWorker = (string)file_get_contents($root . '/public/sw.js');
if (
    preg_match('/^# Forwext ([0-9]+\.[0-9]+\.[0-9]+)$/m', $releaseNotes, $releaseHeading) !== 1
    || $releaseHeading[1] !== $expectedVersion
) {
    throw new RuntimeException('The latest RELEASE_NOTES.md heading must match VERSION.');
}
if (
    preg_match(
        "/^const VERSION = 'forwext-([0-9]+\\.[0-9]+\\.[0-9]+)';$/m",
        $serviceWorker,
        $workerVersion,
    ) !== 1
    || $workerVersion[1] !== $expectedVersion
) {
    throw new RuntimeException('The Service Worker cache version must match VERSION.');
}

$updateManifest = UpdateManifest::fromJson((string)file_get_contents($root . '/update-manifest.json'));
if (
    !$updateManifest->targetVersion->equals(SemanticVersion::parse($expectedVersion))
    || !$updateManifest->targetVersion->isGreaterThan($updateManifest->sourceVersion)
    || $updateManifest->migrations !== []
) {
    throw new RuntimeException('The ' . $expectedVersion . ' updater manifest is inconsistent.');
}

$database = new class implements TransactionalQueryExecutor {
    /** @var list<CompiledQuery> */
    public array $queries = [];

    /** @var list<int> */
    public array $verificationValues = [];

    public function execute(CompiledQuery $query): int
    {
        $this->queries[] = $query;
        return 1;
    }

    public function fetchOne(CompiledQuery $query): ?array
    {
        $this->queries[] = $query;
        return null;
    }

    public function fetchAll(CompiledQuery $query): array
    {
        $this->queries[] = $query;
        return [];
    }

    public function fetchValue(CompiledQuery $query): mixed
    {
        $this->queries[] = $query;
        return array_shift($this->verificationValues);
    }

    public function inTransaction(): bool
    {
        return true;
    }

    public function transaction(Closure $callback): mixed
    {
        return $callback($this);
    }
};

$migration = new VerifyInstallerOwnerAccount();
$migration->up(new MigrationContext($database));
if (count($database->queries) !== 3) {
    throw new RuntimeException('Expected three installer-owner repair statements.');
}
$repairStatements = array_map(
    static fn (CompiledQuery $query): string => $query->sql,
    $database->queries,
);
$repairSql = implode("\n", $repairStatements);
foreach (['install.bootstrap', 'install.administrator.bootstrap', 'administrator', 'forwext_permissions'] as $expected) {
    if (!str_contains($repairSql, $expected)) {
        throw new RuntimeException('Installer-owner repair SQL is missing ' . $expected . '.');
    }
}
$database->verificationValues = [0, 0, 0, 0];
if (!$migration->verify(new MigrationContext($database))->isPassed()) {
    throw new RuntimeException('A complete installer-owner permission set should verify successfully.');
}

$viewer = new class implements ProfileViewerResolver {
    public function resolve(Request $request): ?EntityId
    {
        return null;
    }
};
$handler = new MemberLeaderboardHandler(new MemberRankingReader($database), $viewer, new BasePath());
$rowsMethod = new ReflectionMethod($handler, 'rows');
$makeRow = static fn (string $username, int $posts): array => [
    'user_id' => str_repeat('a', 32),
    'username' => $username,
    'created_at_utc' => '2020-01-01 00:00:00',
    'last_seen_at_utc' => null,
    'active_seconds' => 0,
    'post_count' => $posts,
    'reaction_score' => 0,
    'solution_count' => 0,
    'listing_count' => 0,
    'points' => 0,
];
$messageRows = $rowsMethod->invoke($handler, 'messages', [
    $makeRow('zero-member', 0),
    $makeRow('active-member', 3),
], 5, 'tr');
if (str_contains($messageRows, 'zero-member') || !str_contains($messageRows, 'active-member')) {
    throw new RuntimeException('The leaderboard must hide zero-contribution members.');
}
$activeRows = $rowsMethod->invoke($handler, 'active', [[
    ...$makeRow('online-member', 0),
    'active_seconds' => 5400,
    'last_seen_at_utc' => '2026-12-05 10:00:00',
]], 5, 'tr');
if (!str_contains($activeRows, 'toplam aktiflik') || !str_contains($activeRows, '1 sa')) {
    throw new RuntimeException('Total active duration must be displayed clearly.');
}

fwrite(STDOUT, "Forwext release contracts passed.\n");
