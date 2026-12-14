<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Reapplies the idempotent store schema migration to recover installations missing its tables. */
final readonly class RepairFirstPartyForumStoreSchema implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261213150000_repair_first_party_forum_store_schema');
    }

    public function owner(): MigrationOwner
    {
        return MigrationOwner::core();
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(MigrationContext $context): void
    {
        // The original migration uses CREATE TABLE IF NOT EXISTS and idempotent permission upserts.
        // Reusing it repairs missing tables without dropping any existing store data.
        (new CreateFirstPartyForumStore())->up($context);
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return (new CreateFirstPartyForumStore())->verify($context);
    }
}
