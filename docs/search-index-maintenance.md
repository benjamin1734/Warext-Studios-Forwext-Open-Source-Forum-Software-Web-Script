# Search index maintenance

Forwext stores search index changes in the database. Run the bundled worker from the application root so new and edited content becomes searchable:

```sh
php bin/search-index-worker.php 100
```

Schedule this command every minute with the host's cron service or task scheduler. It claims due changes safely, updates the index, and retries failures with backoff. The command exits with a non-zero status if a batch contains failed changes; keep its exit status in the scheduler log and investigate repeated failures.

After a fresh installation, restoring a database, or upgrading from a release with an empty or stale search index, rebuild the registered core search sources once:

```sh
php bin/search-index-worker.php 250 --rebuild
```

The rebuild uses bounded batches and has a two-million-document safety limit. It can take time on large forums; run it during a low-traffic period and allow the process to finish. The same invocation then drains pending changes. Rebuilds are safe to repeat.

The worker uses the site's generated database configuration and secret store. Do not copy a local configuration file into a production installation. The PHP CLI runtime used by cron must have `pdo_mysql` enabled; web PHP and CLI PHP can load different extensions. Verify the same CLI binary that cron will run with `php -m` before scheduling the worker.
