<?php

declare(strict_types=1);

namespace Forwext\Core\Search\Lifecycle;

use DateTimeImmutable;
use RuntimeException;

final readonly class SearchIndexWorker
{
    private const MAX_REBUILD_DOCUMENTS = 2_000_000;

    public function __construct(
        private SearchIndexLifecycleService $lifecycle,
        private SearchContentSourceRegistry $sources,
    ) {
    }

    public function drain(DateTimeImmutable $now, int $limit = 100): SearchIndexDrainResult
    {
        return $this->lifecycle->drain($now, $limit);
    }

    /** Rebuild every registered search source in bounded batches. */
    public function rebuildAll(int $batchSize = 250): int
    {
        if ($batchSize < 1 || $batchSize > 500) {
            throw new RuntimeException('Search rebuild batch size must be between 1 and 500.');
        }

        $processed = 0;
        foreach ($this->sources->types() as $documentType) {
            $cursor = null;
            do {
                $page = $this->lifecycle->rebuild($documentType, $cursor, $batchSize);
                $processed += $page->processed;
                if ($processed > self::MAX_REBUILD_DOCUMENTS) {
                    throw new RuntimeException('Search rebuild exceeded its safety document limit.');
                }
                if ($page->nextCursor !== null && ($page->processed === 0 || $page->nextCursor === $cursor)) {
                    throw new RuntimeException('Search rebuild did not advance its continuation cursor.');
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
        }

        return $processed;
    }
}
