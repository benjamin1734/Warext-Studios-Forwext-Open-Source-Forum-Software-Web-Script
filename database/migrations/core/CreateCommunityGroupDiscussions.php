<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class CreateCommunityGroupDiscussions implements Migration
{
    public function id():MigrationId{return MigrationId::fromString('20261102140000_community_group_discussions');}
    public function owner():MigrationOwner{return MigrationOwner::core();}
    public function isIdempotent():bool{return true;}
    public function isTransactional():bool{return false;}
    public function up(MigrationContext $context):void
    {
        $context->execute(new CompiledQuery('CREATE TABLE IF NOT EXISTS forwext_group_discussions ('
            .'discussion_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,group_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'author_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,title VARCHAR(160) NOT NULL,body TEXT NOT NULL,is_pinned TINYINT(1) NOT NULL DEFAULT 0,'
            .'created_at_utc DATETIME(6) NOT NULL,updated_at_utc DATETIME(6) NOT NULL,PRIMARY KEY(discussion_id),KEY idx_group_discussions(group_id,is_pinned,updated_at_utc),'
            .'CONSTRAINT fk_group_discussion_group FOREIGN KEY(group_id) REFERENCES forwext_groups(group_id) ON DELETE CASCADE,'
            .'CONSTRAINT fk_group_discussion_author FOREIGN KEY(author_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'));
        $context->execute(new CompiledQuery('CREATE TABLE IF NOT EXISTS forwext_group_discussion_replies ('
            .'reply_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,discussion_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'
            .'author_user_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,body TEXT NOT NULL,created_at_utc DATETIME(6) NOT NULL,PRIMARY KEY(reply_id),'
            .'KEY idx_group_discussion_replies(discussion_id,created_at_utc),CONSTRAINT fk_group_discussion_reply_discussion FOREIGN KEY(discussion_id) REFERENCES forwext_group_discussions(discussion_id) ON DELETE CASCADE,'
            .'CONSTRAINT fk_group_discussion_reply_author FOREIGN KEY(author_user_id) REFERENCES forwext_users(user_id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'));
    }
    public function verify(MigrationContext $context):MigrationVerification
    {
        $n=(int)$context->fetchValue(new CompiledQuery("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('forwext_group_discussions','forwext_group_discussion_replies')"));
        return $n===2?MigrationVerification::passed():MigrationVerification::failed('Group discussion schema is incomplete.');
    }
}
