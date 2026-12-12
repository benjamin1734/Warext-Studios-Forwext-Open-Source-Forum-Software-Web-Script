<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Domain\Access\Permission\FirstPartyPermissionCatalog;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateFirstPartyForumStore implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261212120000_first_party_forum_store');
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
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_store_products ('
            . 'product_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'product_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'product_type VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'title VARCHAR(160) NOT NULL,description TEXT NOT NULL,price_minor BIGINT UNSIGNED NOT NULL,'
            . 'currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'duration_days INT UNSIGNED NULL,subscription_plan_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,'
            . 'active TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,'
            . 'created_by_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'updated_by_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(product_id),UNIQUE KEY uq_forwext_store_product_key(product_key),'
            . 'KEY idx_forwext_store_product_active(active,sort_order,product_type,product_id),'
            . 'CONSTRAINT fk_forwext_store_product_plan FOREIGN KEY(subscription_plan_id) REFERENCES forwext_subscription_plans(plan_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_store_product_creator FOREIGN KEY(created_by_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_store_product_updater FOREIGN KEY(updated_by_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_store_orders ('
            . 'order_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'product_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'buyer_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'product_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,product_title VARCHAR(160) NOT NULL,'
            . 'product_type VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,amount_minor BIGINT UNSIGNED NOT NULL,'
            . 'currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,duration_days INT UNSIGNED NULL,'
            . 'status VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'pending_payment\','
            . 'provider_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,idempotency_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,'
            . 'provider_reference VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,checkout_url VARCHAR(2048) CHARACTER SET ascii COLLATE ascii_bin NULL,paid_at_utc DATETIME(6) NULL,'
            . 'buyer_note VARCHAR(1000) NOT NULL DEFAULT \'\',staff_note VARCHAR(1000) NOT NULL DEFAULT \'\','
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(order_id),KEY idx_forwext_store_order_buyer(buyer_user_id,created_at_utc),'
            . 'KEY idx_forwext_store_order_status(status,created_at_utc),'
            . 'UNIQUE KEY uq_forwext_store_order_idempotency(buyer_user_id,product_id,provider_key,idempotency_key),'
            . 'UNIQUE KEY uq_forwext_store_order_reference(provider_key,provider_reference),'
            . 'CONSTRAINT fk_forwext_store_order_product FOREIGN KEY(product_id) REFERENCES forwext_store_products(product_id) ON DELETE RESTRICT,'
            . 'CONSTRAINT fk_forwext_store_order_buyer FOREIGN KEY(buyer_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_store_webhook_events ('
            . 'provider_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,event_id VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'order_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,received_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(provider_key,event_id),KEY idx_forwext_store_webhook_order(order_id),'
            . 'CONSTRAINT fk_forwext_store_webhook_order FOREIGN KEY(order_id) REFERENCES forwext_store_orders(order_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        ));
        foreach (FirstPartyPermissionCatalog::entries() as $entry) {
            if (!in_array($entry->key()->value(), ['store.purchase', 'store.manage'], true)) {
                continue;
            }
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permissions(permission_key,value_type,description,created_at_utc,updated_at_utc) '
                . 'VALUES (:key,:value_type,:description,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) '
                . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
                ['key' => $entry->key()->value(),'value_type' => $entry->valueType()->value,'description' => $entry->description()]
            ));
        }
        foreach (
            [
            ['administrator','store.manage','allow'],['administrator','store.purchase','allow'],
            ['member','store.purchase','allow'],['verified','store.purchase','allow'],
            ['moderator','store.purchase','allow'],['new_user','store.purchase','deny'],
            ] as [$template,$permission,$effect]
        ) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_permission_template_rules(template_key,permission_key,effect,numeric_limit) '
                . 'VALUES (:template,:permission,:effect,NULL) ON DUPLICATE KEY UPDATE effect=:effect,numeric_limit=NULL',
                ['template' => $template,'permission' => $permission,'effect' => $effect]
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $tables = self::countValue($context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_store_products','forwext_store_orders','forwext_store_webhook_events')"
        )));
        $permissions = self::countValue($context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key IN ('store.purchase','store.manage')"
        )));
        $templateRules = self::countValue($context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permission_template_rules WHERE (template_key='administrator' AND permission_key='store.manage' AND effect='allow') OR (template_key='administrator' AND permission_key='store.purchase' AND effect='allow') OR (template_key IN ('member','verified','moderator') AND permission_key='store.purchase' AND effect='allow') OR (template_key='new_user' AND permission_key='store.purchase' AND effect='deny')"
        )));
        return $tables === 3 && $permissions === 2 && $templateRules === 6 ? MigrationVerification::passed()
            : MigrationVerification::failed('First-party store tables or permissions are missing.');
    }

    private static function countValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1) {
            return (int)$value;
        }
        return 0;
    }
}
