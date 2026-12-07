<?php

declare(strict_types=1);

namespace Forwext\Core\Seo\Discovery;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;

final readonly class DatabaseForumContentSeoReader
{
    public function __construct(private QueryExecutor $database)
    {
    }

    /** @return array{title:string,slug:string,description:string}|null */
    public function findForum(string $slug): ?array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'WITH RECURSIVE forum_path AS ('
            . "SELECT node_id,parent_id,visibility,node_id AS root_id FROM forwext_nodes "
            . "WHERE node_type='forum' AND slug=:slug "
            . 'UNION ALL '
            . 'SELECT parent.node_id,parent.parent_id,parent.visibility,path.root_id '
            . 'FROM forwext_nodes parent INNER JOIN forum_path path ON parent.node_id=path.parent_id'
            . ') '
            . 'SELECT forum.title,forum.slug,forum.description FROM forum_path root '
            . 'INNER JOIN forwext_nodes forum ON forum.node_id=root.root_id '
            . "WHERE root.node_id=root.root_id AND forum.visibility='listed' "
            . "AND NOT EXISTS (SELECT 1 FROM forum_path ancestor WHERE ancestor.visibility<>'listed') LIMIT 1",
            ['slug' => rawurldecode($slug)],
        ));
        if ($row === null) {
            return null;
        }

        return [
            'title' => (string) ($row['title'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
        ];
    }

    /** @return array{thread_id:string,title:string,forum_title:string,forum_slug:string,description:string,tags:list<string>,created_at:string,updated_at:string}|null */
    public function findThread(string $threadId): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $threadId) !== 1) {
            return null;
        }

        $row = $this->database->fetchOne(new CompiledQuery(
            'WITH RECURSIVE forum_path AS ('
            . 'SELECT n.node_id,n.parent_id,n.visibility,n.node_id AS root_id,t.thread_id '
            . 'FROM forwext_threads t INNER JOIN forwext_nodes n ON n.node_id=t.forum_node_id '
            . 'WHERE t.thread_id=:thread_id AND t.deleted=0 AND t.archived=0 '
            . 'AND t.merged_into_thread_id IS NULL AND t.moderation_state=\'visible\' '
            . 'UNION ALL '
            . 'SELECT parent.node_id,parent.parent_id,parent.visibility,path.root_id,path.thread_id '
            . 'FROM forwext_nodes parent INNER JOIN forum_path path ON parent.node_id=path.parent_id'
            . ') '
            . 'SELECT t.thread_id,t.title,t.created_at_utc,t.updated_at_utc,n.title AS forum_title,n.slug AS forum_slug,'
            . 'p.body_source,GROUP_CONCAT(DISTINCT tag.name ORDER BY tag.name SEPARATOR ",") AS tags '
            . 'FROM forum_path root '
            . 'INNER JOIN forwext_nodes n ON n.node_id=root.root_id AND n.node_type=\'forum\' '
            . 'INNER JOIN forwext_threads t ON t.thread_id=root.thread_id AND t.forum_node_id=n.node_id '
            . 'INNER JOIN forwext_posts p ON p.thread_id=t.thread_id AND p.position=1 AND p.deleted=0 '
            . "AND p.moderation_state='visible' "
            . 'LEFT JOIN forwext_thread_tags tt ON tt.thread_id=t.thread_id '
            . 'LEFT JOIN forwext_tags tag ON tag.tag_id=tt.tag_id '
            . 'WHERE root.node_id=root.root_id AND n.visibility=\'listed\' '
            . "AND NOT EXISTS (SELECT 1 FROM forum_path ancestor WHERE ancestor.visibility<>'listed') "
            . 'GROUP BY t.thread_id,t.title,t.created_at_utc,t.updated_at_utc,n.title,n.slug,p.body_source LIMIT 1',
            ['thread_id' => $threadId],
        ));
        if ($row === null) {
            return null;
        }

        $tags = is_string($row['tags'] ?? null) && $row['tags'] !== ''
            ? array_values(array_filter(array_map('trim', explode(',', (string) $row['tags']))))
            : [];

        return [
            'thread_id' => (string) $row['thread_id'],
            'title' => (string) $row['title'],
            'forum_title' => (string) $row['forum_title'],
            'forum_slug' => (string) $row['forum_slug'],
            'description' => (string) $row['body_source'],
            'tags' => $tags,
            'created_at' => (string) $row['created_at_utc'],
            'updated_at' => (string) $row['updated_at_utc'],
        ];
    }
}
