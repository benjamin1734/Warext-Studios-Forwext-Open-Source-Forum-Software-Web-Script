<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Discovery;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseException;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Metadata\TagName;
use InvalidArgumentException;
use PDOException;

final readonly class DatabaseForumPublicReader
{
    public function __construct(private QueryExecutor $database)
    {
    }

    public function activeMemberCount(): int
    {
        return max(0, (int) $this->database->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM `forwext_users` WHERE `status` = 'active'",
        )));
    }

    /**
     * @param list<EntityId> $forumNodeIds
     * @return array<string,array{
     *   thread_count:int,
     *   post_count:int,
     *   latest_thread_id:?string,
     *   latest_thread_title:?string,
     *   latest_username:?string,
     *   latest_has_avatar:bool,
     *   latest_at:?string
     * }>
     */
    public function forumSummaries(array $forumNodeIds, bool $viewerAuthenticated = false): array
    {
        if ($forumNodeIds === []) {
            return [];
        }

        [$in, $parameters] = $this->forumIn($forumNodeIds, 'forum');
        $summaries = [];
        foreach ($forumNodeIds as $forumNodeId) {
            $summaries[$forumNodeId->value()] = [
                'thread_count' => 0,
                'post_count' => 0,
                'latest_thread_id' => null,
                'latest_thread_title' => null,
                'latest_username' => null,
                'latest_has_avatar' => false,
                'latest_at' => null,
            ];
        }

        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT t.forum_node_id, COUNT(DISTINCT t.thread_id) AS thread_count, '
            . 'COUNT(p.post_id) AS post_count '
            . 'FROM forwext_threads t '
            . 'LEFT JOIN forwext_posts p ON p.thread_id=t.thread_id '
            . "AND p.deleted=0 AND p.moderation_state='visible' "
            . 'WHERE t.forum_node_id IN (' . $in . ') '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL "
            . "AND t.moderation_state='visible' "
            . 'GROUP BY t.forum_node_id',
            $parameters,
        )) as $row) {
            $id = (string) ($row['forum_node_id'] ?? '');
            if (isset($summaries[$id])) {
                $summaries[$id]['thread_count'] = max(0, (int) ($row['thread_count'] ?? 0));
                $summaries[$id]['post_count'] = max(0, (int) ($row['post_count'] ?? 0));
            }
        }

        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT ranked.forum_node_id,ranked.thread_id,ranked.title,ranked.updated_at_utc,u.username,'
            . 'CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END AS latest_has_avatar '
            . 'FROM ('
            . 'SELECT t.forum_node_id,t.thread_id,t.title,p.author_user_id,p.updated_at_utc,p.position,p.post_id,'
            . 'ROW_NUMBER() OVER (PARTITION BY t.forum_node_id '
            . 'ORDER BY p.updated_at_utc DESC,p.position DESC,p.post_id DESC) AS fx_row_number '
            . 'FROM forwext_threads t '
            . 'INNER JOIN forwext_posts p ON p.thread_id=t.thread_id '
            . "AND p.deleted=0 AND p.moderation_state='visible' "
            . 'WHERE t.forum_node_id IN (' . $in . ') '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL "
            . "AND t.moderation_state='visible'"
            . ') ranked '
            . 'LEFT JOIN forwext_users u ON u.user_id=ranked.author_user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=u.user_id '
            . 'WHERE ranked.fx_row_number=1',
            $parameters,
        )) as $row) {
            $id = (string) ($row['forum_node_id'] ?? '');
            if (!isset($summaries[$id])) {
                continue;
            }
            $summaries[$id]['latest_thread_id'] = self::nullableString($row['thread_id'] ?? null);
            $summaries[$id]['latest_thread_title'] = self::nullableString($row['title'] ?? null);
            $summaries[$id]['latest_username'] = self::nullableString($row['username'] ?? null);
            $summaries[$id]['latest_has_avatar'] = (bool) ($row['latest_has_avatar'] ?? false);
            $summaries[$id]['latest_at'] = self::nullableString($row['updated_at_utc'] ?? null);
        }

        return $summaries;
    }

    /** @return array{thread_count:int,post_count:int,member_count:int} */
    public function forumMetrics(EntityId $forumNodeId): array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT COUNT(DISTINCT t.thread_id) AS thread_count,COUNT(p.post_id) AS post_count,'
            . 'COUNT(DISTINCT p.author_user_id) AS member_count '
            . 'FROM forwext_threads t '
            . 'LEFT JOIN forwext_posts p ON p.thread_id=t.thread_id AND p.deleted=0 '
            . "AND p.moderation_state='visible' "
            . 'WHERE t.forum_node_id=:forum_node_id AND t.deleted=0 AND t.archived=0 '
            . 'AND t.merged_into_thread_id IS NULL AND t.moderation_state=\'visible\'',
            ['forum_node_id' => $forumNodeId->value()],
        ));

        return [
            'thread_count' => max(0, (int) ($row['thread_count'] ?? 0)),
            'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
            'member_count' => max(0, (int) ($row['member_count'] ?? 0)),
        ];
    }

    /** @return list<array{username:string,post_count:int,activity_at:string,has_avatar:bool}> */
    public function activeForumContributors(EntityId $forumNodeId, int $limit = 5, bool $viewerAuthenticated = false): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new InvalidArgumentException('Forum contributor limit is invalid.');
        }

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT u.username,COUNT(*) AS post_count,MAX(p.updated_at_utc) AS activity_at,'
            . 'MAX(CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END) AS has_avatar '
            . 'FROM forwext_posts p '
            . 'INNER JOIN forwext_threads t ON t.thread_id=p.thread_id '
            . 'INNER JOIN forwext_users u ON u.user_id=p.author_user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=u.user_id '
            . 'WHERE t.forum_node_id=:forum_node_id AND t.deleted=0 AND t.archived=0 '
            . 'AND t.merged_into_thread_id IS NULL AND t.moderation_state=\'visible\' '
            . 'AND p.deleted=0 AND p.moderation_state=\'visible\' AND u.status=\'active\' '
            . 'GROUP BY u.user_id,u.username '
            . 'ORDER BY post_count DESC,activity_at DESC,u.username ASC LIMIT ' . $limit,
            ['forum_node_id' => $forumNodeId->value()],
        ));

        return array_map(static fn (array $row): array => [
            'username' => (string) $row['username'],
            'post_count' => max(0, (int) $row['post_count']),
            'activity_at' => (string) $row['activity_at'],
            'has_avatar' => (bool) ($row['has_avatar'] ?? false),
        ], $rows);
    }

    /**
     * @param list<EntityId> $forumNodeIds
     * @return list<array{
     *   thread_id:string,
     *   forum_node_id:string,
     *   title:string,
     *   author_username:?string,
     *   author_has_avatar:bool,
     *   activity_at:string
     * }>
     */
    public function recentThreads(array $forumNodeIds, int $limit = 8, bool $viewerAuthenticated = false): array
    {
        if ($forumNodeIds === []) {
            return [];
        }
        if ($limit < 1 || $limit > 30) {
            throw new InvalidArgumentException('Recent thread limit is invalid.');
        }

        [$in, $parameters] = $this->forumIn($forumNodeIds, 'recent_forum');
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT t.thread_id,t.forum_node_id,t.title,u.username AS author_username,'
            . 'MAX(CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END) AS author_has_avatar,'
            . 'COALESCE(MAX(p.updated_at_utc),t.updated_at_utc) AS activity_at '
            . 'FROM forwext_threads t '
            . 'LEFT JOIN forwext_posts p ON p.thread_id=t.thread_id '
            . "AND p.deleted=0 AND p.moderation_state='visible' "
            . 'LEFT JOIN forwext_users u ON u.user_id=t.author_user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=u.user_id '
            . 'WHERE t.forum_node_id IN (' . $in . ') '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL "
            . "AND t.moderation_state='visible' "
            . 'GROUP BY t.thread_id,t.forum_node_id,t.title,u.username,t.updated_at_utc '
            . 'ORDER BY activity_at DESC,t.thread_id DESC LIMIT ' . $limit,
            $parameters,
        ));

        return array_map(static fn (array $row): array => [
            'thread_id' => (string) $row['thread_id'],
            'forum_node_id' => (string) $row['forum_node_id'],
            'title' => (string) $row['title'],
            'author_username' => self::nullableString($row['author_username'] ?? null),
            'author_has_avatar' => (bool) ($row['author_has_avatar'] ?? false),
            'activity_at' => (string) $row['activity_at'],
        ], $rows);
    }

    /**
     * @return array{
     *   rows:list<array{
     *     thread_id:string,
     *     title:string,
     *     sticky:bool,
     *     featured:bool,
     *     locked:bool,
     *     created_at:string,
     *     author_username:?string,
     *     author_has_avatar:bool,
     *     post_count:int,
     *     last_post_at:?string,
     *     last_post_username:?string,
     *     last_post_has_avatar:bool
     *   }>,
     *   total:int,
     *   page:int,
     *   per_page:int,
     *   pages:int
     * }
     */
    public function threads(EntityId $forumNodeId, int $page = 1, int $perPage = 30, string $sort = 'recent', bool $viewerAuthenticated = false): array
    {
        if ($page < 1 || $page > 1_000_000 || $perPage < 1 || $perPage > 100
            || !in_array($sort, ['recent', 'created', 'popular', 'unanswered', 'solved'], true)) {
            throw new InvalidArgumentException('Forum thread pagination is invalid.');
        }
        $offset = ($page - 1) * $perPage;
        if ($offset > 100_000_000) {
            throw new InvalidArgumentException('Forum thread pagination offset is too large.');
        }

        $parameters = ['forum_node_id' => $forumNodeId->value()];
        $unansweredFilter = $sort === 'unanswered'
            ? "AND (SELECT COUNT(*) FROM forwext_posts filter_post WHERE filter_post.thread_id=t.thread_id "
                . "AND filter_post.deleted=0 AND filter_post.moderation_state='visible') <= 1 "
            : '';
        $solvedFilter = $sort === 'solved'
            ? 'AND EXISTS (SELECT 1 FROM forwext_thread_solutions fs '
                . 'INNER JOIN forwext_posts sp ON sp.post_id=fs.post_id AND sp.thread_id=fs.thread_id '
                . 'WHERE fs.thread_id=t.thread_id AND sp.position>1 AND sp.deleted=0 '
                . "AND sp.moderation_state='visible') "
            : '';
        $total = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_threads t '
            . 'WHERE t.forum_node_id=:forum_node_id '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL "
            . "AND t.moderation_state='visible' " . $unansweredFilter . $solvedFilter,
            $parameters,
        ));

        $threadOrder = match ($sort) {
            'popular' => 'COALESCE(pc.post_count,0) DESC,COALESCE(latest.updated_at_utc,t.updated_at_utc) DESC,t.thread_id DESC',
            'created' => 't.created_at_utc DESC,t.thread_id DESC',
            'unanswered' => 'COALESCE(latest.updated_at_utc,t.updated_at_utc) DESC,t.thread_id DESC',
            'solved' => 'COALESCE(latest.updated_at_utc,t.updated_at_utc) DESC,t.thread_id DESC',
            default => 'COALESCE(latest.updated_at_utc,t.updated_at_utc) DESC,t.thread_id DESC',
        };

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT t.thread_id,t.title,t.sticky,t.featured,t.locked,t.created_at_utc,'
            . 'author.username AS author_username,'
            . 'CASE WHEN author_profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END AS author_has_avatar,'
            . 'COALESCE(pc.post_count,0) AS post_count,'
            . 'CASE WHEN EXISTS (SELECT 1 FROM forwext_thread_solutions fs '
            . 'INNER JOIN forwext_posts sp ON sp.post_id=fs.post_id AND sp.thread_id=fs.thread_id '
            . 'WHERE fs.thread_id=t.thread_id AND sp.position>1 AND sp.deleted=0 '
            . "AND sp.moderation_state='visible') THEN 1 ELSE 0 END AS is_solved,"
            . 'latest.updated_at_utc AS last_post_at,last_user.username AS last_post_username,'
            . 'CASE WHEN last_profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END AS last_post_has_avatar '
            . 'FROM forwext_threads t '
            . 'LEFT JOIN forwext_users author ON author.user_id=t.author_user_id '
            . 'LEFT JOIN forwext_user_profiles author_profile ON author_profile.user_id=author.user_id '
            . 'LEFT JOIN ('
            . 'SELECT p.thread_id,COUNT(*) AS post_count,MAX(p.position) AS last_position '
            . 'FROM forwext_posts p '
            . "WHERE p.deleted=0 AND p.moderation_state='visible' GROUP BY p.thread_id"
            . ') pc ON pc.thread_id=t.thread_id '
            . 'LEFT JOIN forwext_posts latest ON latest.thread_id=t.thread_id '
            . 'AND latest.position=pc.last_position AND latest.deleted=0 '
            . "AND latest.moderation_state='visible' "
            . 'LEFT JOIN forwext_users last_user ON last_user.user_id=latest.author_user_id '
            . 'LEFT JOIN forwext_user_profiles last_profile ON last_profile.user_id=last_user.user_id '
            . 'WHERE t.forum_node_id=:forum_node_id '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL "
            . "AND t.moderation_state='visible' " . $unansweredFilter . $solvedFilter
            . 'ORDER BY t.sticky DESC,t.featured DESC,' . $threadOrder . ' '
            . 'LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $parameters,
        ));

        return [
            'rows' => array_map(static fn (array $row): array => [
                'thread_id' => (string) $row['thread_id'],
                'title' => (string) $row['title'],
                'sticky' => (bool) $row['sticky'],
                'featured' => (bool) $row['featured'],
                'locked' => (bool) $row['locked'],
                'created_at' => (string) $row['created_at_utc'],
                'author_username' => self::nullableString($row['author_username'] ?? null),
                'author_has_avatar' => (bool) ($row['author_has_avatar'] ?? false),
                'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
                'is_solved' => (bool) ($row['is_solved'] ?? false),
                'last_post_at' => self::nullableString($row['last_post_at'] ?? null),
                'last_post_username' => self::nullableString($row['last_post_username'] ?? null),
                'last_post_has_avatar' => (bool) ($row['last_post_has_avatar'] ?? false),
            ], $rows),
            'total' => max(0, $total),
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int) ceil(max(0, $total) / $perPage)),
        ];
    }

    /**
     * Return only visible, non-deleted threads in the supplied discoverable forums.
     *
     * @param list<EntityId> $forumNodeIds
     * @return array{rows:list<array{thread_id:string,forum_node_id:string,title:string,created_at:string,activity_at:string,author_username:?string,post_count:int}>,total:int,page:int,per_page:int,pages:int}
     */
    public function threadsByTag(array $forumNodeIds, TagName $tag, int $page = 1, int $perPage = 30): array
    {
        if ($page < 1 || $page > 1_000_000 || $perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Tagged thread pagination is invalid.');
        }
        $offset = ($page - 1) * $perPage;
        if ($offset > 100_000_000) {
            throw new InvalidArgumentException('Tagged thread pagination offset is too large.');
        }
        if ($forumNodeIds === []) {
            return ['rows' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage, 'pages' => 1];
        }

        [$in, $parameters] = $this->forumIn($forumNodeIds, 'tag_forum');
        $parameters['tag_name'] = $tag->value();
        $total = max(0, (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(DISTINCT t.thread_id) '
            . 'FROM forwext_threads t '
            . 'INNER JOIN forwext_thread_tags tt ON tt.thread_id=t.thread_id '
            . 'INNER JOIN forwext_tags tag ON tag.tag_id=tt.tag_id '
            . 'WHERE t.forum_node_id IN (' . $in . ') AND tag.name=:tag_name '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL AND t.moderation_state='visible'",
            $parameters,
        )));

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT t.thread_id,t.forum_node_id,t.title,t.created_at_utc,'
            . 'COALESCE(MAX(p.updated_at_utc),t.updated_at_utc) AS activity_at,'
            . 'author.username AS author_username,COUNT(p.post_id) AS post_count '
            . 'FROM forwext_threads t '
            . 'INNER JOIN forwext_thread_tags tt ON tt.thread_id=t.thread_id '
            . 'INNER JOIN forwext_tags tag ON tag.tag_id=tt.tag_id '
            . 'LEFT JOIN forwext_posts p ON p.thread_id=t.thread_id AND p.deleted=0 '
            . "AND p.moderation_state='visible' "
            . 'LEFT JOIN forwext_users author ON author.user_id=t.author_user_id '
            . 'WHERE t.forum_node_id IN (' . $in . ') AND tag.name=:tag_name '
            . "AND t.deleted=0 AND t.archived=0 AND t.merged_into_thread_id IS NULL AND t.moderation_state='visible' "
            . 'GROUP BY t.thread_id,t.forum_node_id,t.title,t.created_at_utc,t.updated_at_utc,author.username '
            . 'ORDER BY activity_at DESC,t.thread_id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $parameters,
        ));

        return [
            'rows' => array_map(static fn (array $row): array => [
                'thread_id' => (string) $row['thread_id'],
                'forum_node_id' => (string) $row['forum_node_id'],
                'title' => (string) $row['title'],
                'created_at' => (string) $row['created_at_utc'],
                'activity_at' => (string) $row['activity_at'],
                'author_username' => self::nullableString($row['author_username'] ?? null),
                'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
            ], $rows),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * @return array{
     *   rows:list<array{
     *     post_id:string,
     *     position:int,
     *     body_source:string,
     *     created_at:string,
     *     updated_at:string,
     *     author_user_id:?string,
     *     author_username:?string,
     *     author_has_avatar:bool
     *   }>,
     *   total:int,
     *   page:int,
     *   per_page:int,
     *   pages:int
     * }
     */
    public function posts(EntityId $threadId, int $page = 1, int $perPage = 20, bool $viewerAuthenticated = false): array
    {
        if ($page < 1 || $page > 1_000_000 || $perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException('Thread post pagination is invalid.');
        }
        $offset = ($page - 1) * $perPage;
        if ($offset > 100_000_000) {
            throw new InvalidArgumentException('Thread post pagination offset is too large.');
        }

        $parameters = ['thread_id' => $threadId->value()];
        $total = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_posts p WHERE p.thread_id=:thread_id '
            . "AND p.deleted=0 AND p.moderation_state='visible'",
            $parameters,
        ));

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT p.post_id,p.position,p.body_source,p.created_at_utc,p.updated_at_utc,'
            . 'p.author_user_id,u.username AS author_username, '
            . 'CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END AS author_has_avatar '
            . 'FROM forwext_posts p '
            . 'LEFT JOIN forwext_users u ON u.user_id=p.author_user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=p.author_user_id '
            . 'WHERE p.thread_id=:thread_id AND p.deleted=0 '
            . "AND p.moderation_state='visible' "
            . 'ORDER BY p.position ASC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $parameters,
        ));

        return [
            'rows' => array_map(static fn (array $row): array => [
                'post_id' => (string) $row['post_id'],
                'position' => (int) $row['position'],
                'body_source' => (string) $row['body_source'],
                'created_at' => (string) $row['created_at_utc'],
                'updated_at' => (string) $row['updated_at_utc'],
                'author_user_id' => self::nullableString($row['author_user_id'] ?? null),
                'author_username' => self::nullableString($row['author_username'] ?? null),
                'author_has_avatar' => (bool) ($row['author_has_avatar'] ?? false),
            ], $rows),
            'total' => max(0, $total),
            'page' => $page,
            'per_page' => $perPage,
            'pages' => max(1, (int) ceil(max(0, $total) / $perPage)),
        ];
    }

    /**
     * @return array{
     *   rows:list<array{username:string,post_count:int,has_avatar:bool}>,
     *   participant_count:int,
     *   last_reply_at:?string
     * }
     */
    public function threadParticipants(EntityId $threadId, bool $viewerAuthenticated = false, int $limit = 5): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new InvalidArgumentException('Thread participant limit is invalid.');
        }

        $parameters = ['thread_id' => $threadId->value()];
        $summary = $this->database->fetchOne(new CompiledQuery(
            'SELECT COUNT(DISTINCT u.user_id) AS participant_count,'
            . 'MAX(CASE WHEN p.position>1 THEN p.created_at_utc ELSE NULL END) AS last_reply_at '
            . 'FROM forwext_posts p '
            . 'INNER JOIN forwext_users u ON u.user_id=p.author_user_id '
            . 'WHERE p.thread_id=:thread_id AND p.deleted=0 '
            . "AND p.moderation_state='visible'",
            $parameters,
        ));

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT u.username,COUNT(*) AS post_count,'
            . 'MAX(CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END) AS has_avatar '
            . 'FROM forwext_posts p '
            . 'INNER JOIN forwext_users u ON u.user_id=p.author_user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=u.user_id '
            . 'WHERE p.thread_id=:thread_id AND p.deleted=0 '
            . "AND p.moderation_state='visible' "
            . 'GROUP BY u.user_id,u.username '
            . 'ORDER BY post_count DESC,MAX(p.created_at_utc) DESC,u.username ASC LIMIT ' . $limit,
            $parameters,
        ));

        return [
            'rows' => array_map(static fn (array $row): array => [
                'username' => (string) $row['username'],
                'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
                'has_avatar' => (bool) ($row['has_avatar'] ?? false),
            ], $rows),
            'participant_count' => max(0, (int) ($summary['participant_count'] ?? 0)),
            'last_reply_at' => self::nullableString($summary['last_reply_at'] ?? null),
        ];
    }

    /** @return array{rows:list<array{user_id:string,username:string,has_avatar:bool,last_seen_at:string}>,viewer_count:int} */
    public function threadViewers(
        EntityId $threadId,
        bool $viewerAuthenticated,
        string $onlineSinceUtc,
        int $limit = 20,
    ): array {
        if ($limit < 1 || $limit > 50
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $onlineSinceUtc) !== 1) {
            throw new InvalidArgumentException('Thread viewer query bounds are invalid.');
        }
        $visibility = $viewerAuthenticated
            ? "pr.visibility IN ('public','members')"
            : "pr.visibility='public'";
        $profileVisibility = $viewerAuthenticated
            ? "COALESCE(profile.profile_visibility,'public') IN ('public','members')"
            : "COALESCE(profile.profile_visibility,'public')='public'";
        $parameters = ['thread_id'=>$threadId->value(),'online_since'=>$onlineSinceUtc];
        $from = 'FROM forwext_user_presence pr '
            . 'INNER JOIN forwext_users u ON u.user_id=pr.user_id '
            . 'LEFT JOIN forwext_user_profiles profile ON profile.user_id=u.user_id ';
        $where = "WHERE pr.activity_type='thread' AND pr.activity_id=:thread_id "
            . 'AND pr.last_seen_at_utc>=:online_since AND ' . $visibility . ' '
            . "AND u.status='active' AND " . $profileVisibility;
        try {
            $count = max(0, (int) $this->database->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) ' . $from . $where,
                $parameters,
            )));
            $rows = $this->database->fetchAll(new CompiledQuery(
                'SELECT u.user_id,u.username,pr.last_seen_at_utc,CASE WHEN profile.avatar_path IS NOT NULL THEN 1 ELSE 0 END AS has_avatar '
                . $from . $where . ' ORDER BY pr.last_seen_at_utc DESC,u.username_key ASC LIMIT ' . $limit,
                $parameters,
            ));
        } catch (DatabaseException $failure) {
            // Current-viewer presence is auxiliary; schema, permission, or
            // transient query failures must not take down the thread itself.
            error_log('Forwext thread viewer presence unavailable (' . $failure::class . '); returning no viewers.');
            return ['rows'=>[], 'viewer_count'=>0];
        }

        return [
            'rows'=>array_map(static fn (array $row): array => [
                'user_id'=>(string) ($row['user_id'] ?? ''),
                'username'=>(string) ($row['username'] ?? ''),
                'has_avatar'=>(bool) ($row['has_avatar'] ?? false),
                'last_seen_at'=>(string) ($row['last_seen_at_utc'] ?? ''),
            ], $rows),
            'viewer_count'=>$count,
        ];
    }

    /** @param list<EntityId> $ids @return array{0:string,1:array<string,string>} */
    private function forumIn(array $ids, string $prefix): array
    {
        $parameters = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $name = $prefix . '_' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = $id->value();
        }

        return [implode(',', $placeholders), $parameters];
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function isMissingPresenceActivitySchema(DatabaseException $failure): bool
    {
        $cause = $failure->getPrevious();
        if (!$cause instanceof PDOException) {
            return false;
        }
        $errorInfo = $cause->errorInfo ?? null;
        $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;
        $message = $cause->getMessage();
        if ($driverCode === 1146) {
            return str_contains($message, 'forwext_user_presence');
        }
        return $driverCode === 1054
            && (str_contains($message, 'activity_type') || str_contains($message, 'activity_id'));
    }
}
