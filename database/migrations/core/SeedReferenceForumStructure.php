<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/**
 * Expands only the untouched two-node starter forum into a useful six-forum
 * community structure. Existing administrators' forum trees are preserved.
 */
final readonly class SeedReferenceForumStructure implements Migration
{
    private const GENERAL_CATEGORY_ID = '00000000000000000000000000000001';
    private const STARTER_FORUM_ID = '00000000000000000000000000000002';
    private const TECHNOLOGY_CATEGORY_ID = '00000000000000000000000000000003';

    /** @var list<array{id:string,parent:string,title:string,slug:string,description:string,sort:int}> */
    private const NODES = [
        [
            'id' => '00000000000000000000000000000004',
            'parent' => self::GENERAL_CATEGORY_ID,
            'title' => 'Duyurular ve Güncellemeler',
            'slug' => 'duyurular-guncellemeler',
            'description' => 'Topluluk duyuruları, platform değişiklikleri ve önemli gelişmeler.',
            'sort' => 10,
        ],
        [
            'id' => '00000000000000000000000000000005',
            'parent' => self::GENERAL_CATEGORY_ID,
            'title' => 'Yardım ve Destek',
            'slug' => 'yardim-destek',
            'description' => 'Sorularını sor, çözüm önerilerini paylaş ve topluluktan destek al.',
            'sort' => 30,
        ],
        [
            'id' => self::TECHNOLOGY_CATEGORY_ID,
            'parent' => '',
            'title' => 'Teknoloji ve Profesyonel Ağ',
            'slug' => 'teknoloji-profesyonel-ag',
            'description' => 'Teknoloji, iş dünyası ve yaratıcı projeler üzerine tartışmalar.',
            'sort' => 20,
        ],
        [
            'id' => '00000000000000000000000000000006',
            'parent' => self::TECHNOLOGY_CATEGORY_ID,
            'title' => 'Yazılım ve Teknoloji',
            'slug' => 'yazilim-teknoloji',
            'description' => 'Yazılım geliştirme, tasarım ve yeni teknolojiler.',
            'sort' => 10,
        ],
        [
            'id' => '00000000000000000000000000000007',
            'parent' => self::TECHNOLOGY_CATEGORY_ID,
            'title' => 'Kariyer ve İş Hayatı',
            'slug' => 'kariyer-is-hayati',
            'description' => 'Kariyer gelişimi, iş fırsatları ve mesleki deneyimler.',
            'sort' => 20,
        ],
        [
            'id' => '00000000000000000000000000000008',
            'parent' => self::TECHNOLOGY_CATEGORY_ID,
            'title' => 'Fikirler ve Projeler',
            'slug' => 'fikirler-projeler',
            'description' => 'Projelerini paylaş, geri bildirim al ve iş birliği fırsatları yakala.',
            'sort' => 30,
        ],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261102101500_reference_forum_structure');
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
        if (!$this->isUntouchedStarterStructure($context)) {
            return;
        }

        foreach (self::NODES as $node) {
            $type = $node['parent'] === '' ? 'category' : 'forum';
            $context->execute(new CompiledQuery(
                'INSERT INTO forwext_nodes '
                . '(node_id,parent_id,node_type,title,slug,description,visibility,sort_order,'
                . 'page_content,link_target,link_new_window,created_at_utc,updated_at_utc) '
                . 'VALUES (:node_id,:parent_id,:node_type,:title,:slug,:description,'
                . "'listed',:sort_order,NULL,NULL,0,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))",
                [
                    'node_id' => $node['id'],
                    'parent_id' => $node['parent'] === '' ? null : $node['parent'],
                    'node_type' => $type,
                    'title' => $node['title'],
                    'slug' => $node['slug'],
                    'description' => $node['description'],
                    'sort_order' => $node['sort'],
                ],
            ));

            if ($type === 'forum') {
                $this->insertForumSettings($context, $node['id']);
            }
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $nodeCount = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_nodes',
        ));
        $forumsWithoutSettings = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_nodes n LEFT JOIN forwext_forum_settings s ON s.node_id=n.node_id "
            . "WHERE n.node_type='forum' AND s.node_id IS NULL",
        ));

        if ($forumsWithoutSettings > 0) {
            return MigrationVerification::failed('One or more forums have no settings row.');
        }

        // A customized installation is intentionally left alone. Only the
        // unchanged two-node seed is expected to expand.
        return $this->isUntouchedStarterStructure($context)
            ? MigrationVerification::failed('The untouched starter forum structure was not expanded.')
            : MigrationVerification::passed();
    }

    private function isUntouchedStarterStructure(MigrationContext $context): bool
    {
        $nodeCount = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_nodes',
        ));
        if ($nodeCount !== 2) {
            return false;
        }

        $starterNodes = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_nodes WHERE "
            . "(node_id=:category_id AND parent_id IS NULL AND node_type='category' AND title='Genel' AND slug='genel') OR "
            . "(node_id=:forum_id AND parent_id=:forum_parent_id AND node_type='forum' AND title='Genel Sohbet' AND slug='genel-sohbet')",
            [
                'category_id' => self::GENERAL_CATEGORY_ID,
                'forum_id' => self::STARTER_FORUM_ID,
                'forum_parent_id' => self::GENERAL_CATEGORY_ID,
            ],
        ));

        return $starterNodes === 2;
    }

    private function insertForumSettings(MigrationContext $context, string $forumId): void
    {
        $context->execute(new CompiledQuery(
            'INSERT INTO forwext_forum_settings '
            . '(node_id,allow_new_threads,allow_replies,require_thread_approval,require_post_approval,'
            . 'default_thread_sort,threads_per_page,updated_at_utc) '
            . "VALUES (:node_id,1,1,0,0,'last_post',30,UTC_TIMESTAMP(6))",
            ['node_id' => $forumId],
        ));
    }
}
