<?php

declare(strict_types=1);

namespace Forwext\Core\Seo\Discovery;

use DateTimeImmutable;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Forum\Metadata\TagSeoIndexabilityPolicy;

final readonly class DatabasePublicTagDiscoverySource implements PublicDiscoverySource
{
    public function __construct(private QueryExecutor $database)
    {
    }

    public function sitemapEntries(int $limit): array
    {
        if ($limit < 1) {
            return [];
        }
        $rows = $this->database->fetchAll(new CompiledQuery(
            'WITH RECURSIVE forum_path AS ('
            . "SELECT n.node_id,n.parent_id,n.visibility,n.node_id AS root_id FROM forwext_nodes n WHERE n.node_type='forum' "
            . 'UNION ALL '
            . 'SELECT parent.node_id,parent.parent_id,parent.visibility,path.root_id '
            . 'FROM forwext_nodes parent INNER JOIN forum_path path ON parent.node_id=path.parent_id'
            . ') '
            . 'SELECT tag.name,seo.seo_title,seo.seo_description,MAX(seo.intro_text) AS intro_text,'
            . 'MAX(t.updated_at_utc) AS updated_at_utc '
            . 'FROM forum_path root '
            . "INNER JOIN forwext_nodes forum ON forum.node_id=root.root_id AND forum.node_type='forum' "
            . 'INNER JOIN forwext_threads t ON t.forum_node_id=forum.node_id '
            . 'INNER JOIN forwext_posts first_post ON first_post.thread_id=t.thread_id AND first_post.position=1 '
            . 'AND first_post.deleted=0 AND first_post.moderation_state=\'visible\' '
            . 'INNER JOIN forwext_thread_tags tt ON tt.thread_id=t.thread_id '
            . 'INNER JOIN forwext_tags tag ON tag.tag_id=tt.tag_id '
            . 'INNER JOIN forwext_tag_seo_content seo ON seo.tag_id=tag.tag_id '
            . "WHERE root.node_id=root.root_id AND forum.visibility='listed' "
            . "AND NOT EXISTS (SELECT 1 FROM forum_path ancestor WHERE ancestor.root_id=root.root_id AND ancestor.visibility<>'listed') "
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL AND t.moderation_state='visible' "
            . "AND seo.indexable=1 AND seo.seo_title<>'' AND seo.seo_description<>'' AND seo.intro_text<>'' "
            . 'AND CHAR_LENGTH(seo.intro_text)>=500 '
            . 'GROUP BY tag.tag_id,tag.name,seo.seo_title,seo.seo_description '
            . 'ORDER BY updated_at_utc DESC,tag.name ASC LIMIT ' . min($limit, 50000),
        ));

        $entries = [];
        foreach ($rows as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name === '' || strlen($name) > 64 || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
                continue;
            }
            $intro = $row['intro_text'] ?? null;
            if (!is_string($intro) || !TagSeoIndexabilityPolicy::allowsIndexing(
                true,
                (string) ($row['seo_title'] ?? ''),
                (string) ($row['seo_description'] ?? ''),
                $intro,
            )) {
                continue;
            }
            $updatedAt = null;
            try {
                $rawDate = $row['updated_at_utc'] ?? null;
                $updatedAt = is_string($rawDate) && $rawDate !== '' ? new DateTimeImmutable($rawDate) : null;
            } catch (\Throwable) {
                $updatedAt = null;
            }
            $entries[] = new PublicDiscoveryEntry(
                '/tags/' . rawurlencode($name),
                self::limitedTitle((string) $row['seo_title']),
                (string) $row['seo_description'],
                $updatedAt,
            );
        }

        return $entries;
    }

    public function feedEntries(int $limit): array
    {
        return [];
    }

    private static function limitedTitle(string $title): string
    {
        if (strlen($title) <= 200) {
            return $title;
        }
        $short = substr($title, 0, 197);
        while ($short !== '' && preg_match('//u', $short) !== 1) {
            $short = substr($short, 0, -1);
        }
        return rtrim($short) . '...';
    }

}
