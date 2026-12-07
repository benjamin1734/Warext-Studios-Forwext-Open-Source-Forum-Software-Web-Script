<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

final readonly class SeedMarketplaceStarterCategories implements Migration
{
    /** @var list<array{id:string,key:string,slug:string,name:string,description:string,sort:int}> */
    private const CATEGORIES = [
        [
            'id' => '00000000000000000000000000000101',
            'key' => 'digital-products',
            'slug' => 'dijital-urunler',
            'name' => 'Dijital Ürünler',
            'description' => 'Yazılım, tasarım dosyaları ve dijital kaynaklar.',
            'sort' => 10,
        ],
        [
            'id' => '00000000000000000000000000000102',
            'key' => 'services',
            'slug' => 'hizmetler',
            'name' => 'Hizmetler',
            'description' => 'Topluluk üyelerinin sunduğu hizmetler ve uzmanlıklar.',
            'sort' => 20,
        ],
        [
            'id' => '00000000000000000000000000000103',
            'key' => 'hardware-equipment',
            'slug' => 'donanim-ekipman',
            'name' => 'Donanım ve Ekipman',
            'description' => 'Donanım, aksesuar ve topluluk ekipman ilanları.',
            'sort' => 30,
        ],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261102110000_marketplace_starter_categories');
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
        $categoryCount = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_marketplace_categories',
        ));
        if ($categoryCount > 0) {
            return;
        }

        foreach (self::CATEGORIES as $category) {
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_marketplace_categories '
                . '(category_id,parent_category_id,category_key,slug,name,description,enabled,sort_order,created_at_utc,updated_at_utc) '
                . 'VALUES (:category_id,NULL,:category_key,:slug,:name,:description,1,:sort_order,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                [
                    'category_id' => $category['id'],
                    'category_key' => $category['key'],
                    'slug' => $category['slug'],
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'sort_order' => $category['sort'],
                ],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $invalidCategories = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_marketplace_categories WHERE TRIM(category_key)='' OR TRIM(slug)='' OR TRIM(name)=''",
        ));

        return $invalidCategories === 0
            ? MigrationVerification::passed()
            : MigrationVerification::failed('Marketplace contains categories without a key, slug, or name.');
    }
}
