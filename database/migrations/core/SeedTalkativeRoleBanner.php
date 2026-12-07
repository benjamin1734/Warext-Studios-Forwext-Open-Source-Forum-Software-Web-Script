<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class SeedTalkativeRoleBanner implements Migration
{
    private const ROLE_ID = 'f0000000000000000000000000000005';
    private const ROLE_KEY = 'talkative';

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261117100000_seed_talkative_role_banner');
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
            'INSERT IGNORE INTO `forwext_roles` '
            . '(`role_id`,`role_key`,`name`,`kind`,`is_protected`,`priority`,`created_at_utc`,`updated_at_utc`) '
            . 'VALUES (:id,:role_key,:name,\'custom\',0,50,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
            ['id' => self::ROLE_ID, 'role_key' => self::ROLE_KEY, 'name' => 'Konuşkan'],
        ));
        $context->execute(new CompiledQuery(
            'INSERT INTO `forwext_role_appearances` '
            . '(`role_id`,`text_color`,`banner_color`,`icon`,`pattern`,`animation`,`show_mobile`,`show_profile`,`show_posts`) '
            . 'SELECT `role_id`,\'#FFFFFF\',\'#46515D\',\'💬\',\'none\',\'none\',1,1,1 '
            . 'FROM `forwext_roles` WHERE `role_key`=:role_key '
            . 'ON DUPLICATE KEY UPDATE `role_id`=VALUES(`role_id`)',
            ['role_key' => self::ROLE_KEY],
        ));
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $count = $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_roles` r '
            . 'INNER JOIN `forwext_role_appearances` a ON a.`role_id`=r.`role_id` '
            . 'WHERE r.`role_key`=:role_key AND r.`name`=:name',
            ['role_key' => self::ROLE_KEY, 'name' => 'Konuşkan'],
        ));

        return (int) $count === 1
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Talkative profile role and banner appearance could not be created.');
    }
}
