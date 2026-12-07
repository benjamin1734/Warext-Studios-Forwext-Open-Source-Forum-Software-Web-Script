<?php

declare(strict_types=1);

use Forwext\App\Web\WebApplicationFactory;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$limit = 100;
$rebuild = false;
$limitProvided = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--rebuild' && !$rebuild) {
        $rebuild = true;
        continue;
    }
    if (!$limitProvided && preg_match('/^[1-9][0-9]{0,2}$/D', $argument) === 1) {
        $limit = (int) $argument;
        $limitProvided = true;
        continue;
    }
    fwrite(STDERR, "Usage: php bin/search-index-worker.php [1-500] [--rebuild]\n");
    exit(2);
}
if ($limit < 1 || $limit > 500) {
    fwrite(STDERR, "Search worker batch limit must be 1-500.\n");
    exit(2);
}

try {
    $worker = (new WebApplicationFactory($root))->createSearchIndexWorker();
    if ($rebuild) {
        printf("Search index rebuilt for %d document(s).\n", $worker->rebuildAll(min(250, $limit)));
    }
    $result = $worker->drain(new DateTimeImmutable('now', new DateTimeZone('UTC')), $limit);
    printf(
        "Search index changes: processed=%d succeeded=%d failed=%d superseded=%d.\n",
        $result->processed,
        $result->succeeded,
        $result->failed,
        $result->superseded,
    );
    exit($result->failed === 0 ? 0 : 1);
} catch (Throwable $exception) {
    $state = $exception->getPrevious()?->getCode();
    $diagnostic = is_string($state) && preg_match('/^[A-Z0-9]{5}$/D', $state) === 1 ? ' SQLSTATE ' . $state . '.' : '';
    $reason = $exception instanceof Forwext\Core\Database\DatabaseException
        ? ' ' . $exception->getMessage()
        : '';
    fwrite(STDERR, 'Search index worker failed (' . $exception::class . ').' . $diagnostic . $reason . " Check the application configuration and database health.\n");
    exit(1);
}
