<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateCommunityGroupEvents implements Migration
{
    public function id(): MigrationId { return MigrationId::fromString('20261102123000_community_group_events'); }
    public function owner(): MigrationOwner { return MigrationOwner::core(); }
    public function isIdempotent(): bool { return true; }
    public function isTransactional(): bool { return false; }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_group_events ('
            . 'event_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'group_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'creator_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'title VARCHAR(120) NOT NULL,description TEXT NOT NULL,location VARCHAR(240) NOT NULL DEFAULT \'\','
            . 'starts_at_utc DATETIME(6) NOT NULL,ends_at_utc DATETIME(6) NULL,'
            . "state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'scheduled',"
            . 'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,'
            . 'PRIMARY KEY(event_id),KEY idx_forwext_group_events_upcoming(group_id,state,starts_at_utc,event_id),'
            . 'CONSTRAINT fk_forwext_group_event_group FOREIGN KEY(group_id) REFERENCES forwext_groups(group_id) ON DELETE CASCADE,'
            . 'CONSTRAINT fk_forwext_group_event_creator FOREIGN KEY(creator_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
        $context->execute(new CompiledQuery(
            'CREATE TABLE IF NOT EXISTS forwext_group_event_responses ('
            . 'event_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . 'user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            . "response_key VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,updated_at_utc DATETIME(6) NOT NULL,"
            . 'PRIMARY KEY(event_id,user_id),KEY idx_forwext_group_event_response_user(user_id,event_id),'
            . 'CONSTRAINT fk_forwext_group_event_response_event FOREIGN KEY(event_id) REFERENCES forwext_group_events(event_id) ON DELETE CASCADE,'
            . 'CONSTRAINT fk_forwext_group_event_response_user FOREIGN KEY(user_id) REFERENCES forwext_users(user_id) ON DELETE CASCADE'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $tables=(int)$context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_group_events','forwext_group_event_responses')",
        ));
        $keys=(int)$context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() '
            . "AND CONSTRAINT_NAME IN ('fk_forwext_group_event_group','fk_forwext_group_event_creator','fk_forwext_group_event_response_event','fk_forwext_group_event_response_user')",
        ));
        return $tables===2 && $keys===4
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Community group event schema is incomplete.');
    }
}
