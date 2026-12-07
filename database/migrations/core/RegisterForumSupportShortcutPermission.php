<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class RegisterForumSupportShortcutPermission implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261127190000_register_forum_support_shortcut_permission');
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
        return true;
    }

    public function up(MigrationContext $context): void
    {
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_permissions '
            . '(permission_key,value_type,description,created_at_utc,updated_at_utc) '
            . "VALUES ('support.forum.access','flag','Show the forum-side support shortcut; forum and moderation access remains controlled by forum-node permissions.',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6)) "
            . 'ON DUPLICATE KEY UPDATE value_type=VALUES(value_type),description=VALUES(description),updated_at_utc=VALUES(updated_at_utc)',
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $registered = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_permissions WHERE permission_key='support.forum.access' AND value_type='flag'",
        ));

        return $registered === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Forum support shortcut permission is not registered.');
    }
}
