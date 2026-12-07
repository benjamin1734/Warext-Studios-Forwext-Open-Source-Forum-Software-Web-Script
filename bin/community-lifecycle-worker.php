<?php

declare(strict_types=1);

use Forwext\App\Web\WebApplicationFactory;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

try {
    $result = (new WebApplicationFactory($root))->createCommunityStaffLifecycleService()
        ->run(new DateTimeImmutable('now', new DateTimeZone('UTC')));
    printf(
        "Community lifecycle: new_member_expirations=%d members=%d veterans=%d retired=%d reports=%d.\n",
        $result['new_members'], $result['members'], $result['veterans'], $result['retired'], $result['reports'],
    );
    exit(0);
} catch (Throwable $exception) {
    $state = $exception->getPrevious()?->getCode();
    $diagnostic = is_string($state) && preg_match('/^[A-Z0-9]{5}$/D', $state) === 1 ? ' SQLSTATE ' . $state . '.' : '';
    fwrite(STDERR, 'Community lifecycle worker failed (' . $exception::class . ').' . $diagnostic . " Check application configuration and database health.\n");
    exit(1);
}
