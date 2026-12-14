<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Adds a transaction-owned claim marker for idempotent store webhook delivery. */
final readonly class AddStoreWebhookClaimToken implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261214170000_store_webhook_claim_token');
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
        if (!self::exists($context)) {
            $context->execute(new CompiledQuery(
                'ALTER TABLE `forwext_store_webhook_events` ADD COLUMN `claim_token` CHAR(32) '
                . 'CHARACTER SET ascii COLLATE ascii_bin NULL AFTER `received_at_utc`',
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        return self::exists($context)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Store webhook claim token column is missing.');
    }

    private static function exists(MigrationContext $context): bool
    {
        return (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() '
            . "AND `TABLE_NAME` = 'forwext_store_webhook_events' AND `COLUMN_NAME` = 'claim_token'",
        )) === 1;
    }
}
