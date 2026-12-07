<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class SeedStarterRoleBanners implements Migration
{
    /** @var list<array{string,string,string,int,string,string}> */
    private const ROLES = [
        ['f0000000000000000000000000000001', 'veteran', 'Emektar', 400, '#FFFFFF', '#7A65B1'],
        ['f0000000000000000000000000000002', 'premium', 'Premium', 300, '#FFFFFF', '#A000E8'],
        ['f0000000000000000000000000000003', 'minepass', 'MinePass', 200, '#FFFFFF', '#4E9D32'],
        ['f0000000000000000000000000000004', 'verified_seller', 'Onaylı Satıcı', 100, '#FFFFFF', '#27206E'],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261114120000_seed_role_banners');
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
        foreach (self::ROLES as [$id, $key, $name, $priority, $text, $background]) {
            $context->execute(new CompiledQuery(
                'INSERT IGNORE INTO `forwext_roles` '
                . '(`role_id`,`role_key`,`name`,`kind`,`is_protected`,`priority`,`created_at_utc`,`updated_at_utc`) '
                . 'VALUES (:id,:role_key,:name,\'custom\',0,:priority,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                ['id' => $id, 'role_key' => $key, 'name' => $name, 'priority' => $priority],
            ));
            $context->execute(new CompiledQuery(
                'INSERT INTO `forwext_role_appearances` '
                . '(`role_id`,`text_color`,`banner_color`,`icon`,`pattern`,`animation`,`show_mobile`,`show_profile`,`show_posts`) '
                . 'SELECT `role_id`,:text_color,:banner_color,:icon,\'none\',\'none\',1,1,1 '
                . 'FROM `forwext_roles` WHERE `role_key`=:role_key '
                . 'ON DUPLICATE KEY UPDATE `role_id`=VALUES(`role_id`)',
                [
                    'role_key' => $key,
                    'text_color' => $text,
                    'banner_color' => $background,
                    'icon' => $key === 'verified_seller' ? 'check' : ($key === 'veteran' ? 'star' : 'diamond'),
                ],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $count = $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM `forwext_roles` WHERE `role_key` IN ('veteran','premium','minepass','verified_seller')",
        ));

        return (int) $count === count(self::ROLES)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Starter profile roles could not be created.');
    }
}
