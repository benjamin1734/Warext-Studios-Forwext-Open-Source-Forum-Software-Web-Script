<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Stats;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Search\Access\SearchAccessScopeProvider;

final readonly class ForumStatsService
{
    private const FORUM_SCOPE_PREFIX = 'forum.node:';

    public function __construct(
        private QueryExecutor $database,
        private SearchAccessScopeProvider $forumScopes,
    ) {
    }

    public function forUser(EntityId $userId): ForumStats
    {
        $forumIds = $this->visibleForumIds($userId);

        $members = (int) $this->database->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM `forwext_users` WHERE `status` = 'active'",
        ));
        if ($forumIds === []) {
            return new ForumStats(0, 0, 0, $members);
        }

        $parameters = [];
        $placeholders = [];
        foreach (array_keys($forumIds) as $index => $id) {
            $name = 'forum_' . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = $id;
        }
        $in = implode(', ', $placeholders);

        $forums = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_nodes` WHERE `node_id` IN (' . $in . ') '
            . "AND `node_type` = 'forum'",
            $parameters,
        ));
        $threads = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_threads` WHERE `forum_node_id` IN (' . $in . ') '
            . "AND `deleted` = 0 AND `archived` = 0 AND `moderation_state` = 'visible' AND `merged_into_thread_id` IS NULL",
            $parameters,
        ));
        $posts = (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_posts` `p` '
            . 'INNER JOIN `forwext_threads` `t` ON `t`.`thread_id` = `p`.`thread_id` '
            . 'WHERE `t`.`forum_node_id` IN (' . $in . ') '
            . "AND `t`.`deleted` = 0 AND `t`.`archived` = 0 AND `t`.`moderation_state` = 'visible' "
            . 'AND `t`.`merged_into_thread_id` IS NULL '
            . "AND `p`.`deleted` = 0 AND `p`.`moderation_state` = 'visible'",
            $parameters,
        ));

        return new ForumStats($forums, $threads, $posts, $members);
    }

    /** @return list<array{day:DateTimeImmutable,threads:int,posts:int}> */
    public function activityByDay(EntityId $userId, int $days = 7, ?DateTimeImmutable $now = null): array
    {
        if (!in_array($days, [7, 30, 90], true)) {
            throw new \InvalidArgumentException('Forum statistics window must be 7, 30 or 90 days.');
        }
        $forumIds = $this->visibleForumIds($userId);
        $utc = new DateTimeZone('UTC');
        $today = ($now ?? new DateTimeImmutable('now', $utc))->setTimezone($utc)->setTime(0, 0);
        $start = $today->sub(new DateInterval('P' . ($days - 1) . 'D'));
        $end = $today->add(new DateInterval('P1D'));
        $rows = [];
        for ($day = $start; $day < $end; $day = $day->add(new DateInterval('P1D'))) {
            $rows[$day->format('Y-m-d')] = ['day' => $day, 'threads' => 0, 'posts' => 0];
        }
        if ($forumIds === []) {
            return array_values($rows);
        }

        [$threadIn, $threadParams] = self::inParameters($forumIds, 'thread_forum_');
        $threadParams += ['thread_start' => self::format($start), 'thread_end' => self::format($end)];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT DATE(`created_at_utc`) AS `event_day`, COUNT(*) AS `count` FROM `forwext_threads` '
            . 'WHERE `forum_node_id` IN (' . $threadIn . ') AND `created_at_utc` >= :thread_start '
            . 'AND `created_at_utc` < :thread_end AND `deleted` = 0 AND `moderation_state` = \'visible\' '
            . 'AND `archived` = 0 AND `merged_into_thread_id` IS NULL GROUP BY DATE(`created_at_utc`)',
            $threadParams,
        )) as $row) {
            $key = (string) $row['event_day'];
            if (isset($rows[$key])) {
                $rows[$key]['threads'] = max(0, (int) $row['count']);
            }
        }

        [$postIn, $postParams] = self::inParameters($forumIds, 'post_forum_');
        $postParams += ['post_start' => self::format($start), 'post_end' => self::format($end)];
        foreach ($this->database->fetchAll(new CompiledQuery(
            'SELECT DATE(p.`created_at_utc`) AS `event_day`, COUNT(*) AS `count` FROM `forwext_posts` p '
            . 'INNER JOIN `forwext_threads` t ON t.`thread_id` = p.`thread_id` '
            . 'WHERE t.`forum_node_id` IN (' . $postIn . ') AND p.`created_at_utc` >= :post_start '
            . 'AND p.`created_at_utc` < :post_end AND p.`deleted` = 0 AND p.`moderation_state` = \'visible\' '
            . 'AND t.`deleted` = 0 AND t.`archived` = 0 AND t.`moderation_state` = \'visible\' AND t.`merged_into_thread_id` IS NULL '
            . 'GROUP BY DATE(p.`created_at_utc`)',
            $postParams,
        )) as $row) {
            $key = (string) $row['event_day'];
            if (isset($rows[$key])) {
                $rows[$key]['posts'] = max(0, (int) $row['count']);
            }
        }

        return array_values($rows);
    }

    /** @return list<array{month:DateTimeImmutable,members:int,threads:int,posts:int}> */
    public function growthByMonth(EntityId $userId, int $months = 12, ?DateTimeImmutable $now = null): array
    {
        if ($months < 3 || $months > 36) {
            throw new \InvalidArgumentException('Forum growth window must be between 3 and 36 months.');
        }
        $utc = new DateTimeZone('UTC');
        $current = ($now ?? new DateTimeImmutable('now', $utc))->setTimezone($utc)
            ->modify('first day of this month')->setTime(0, 0);
        $start = $current->sub(new DateInterval('P' . ($months - 1) . 'M'));
        $end = $current->add(new DateInterval('P1M'));
        $rows = [];
        for ($month = $start; $month < $end; $month = $month->add(new DateInterval('P1M'))) {
            $rows[$month->format('Y-m')] = ['month' => $month, 'members' => 0, 'threads' => 0, 'posts' => 0];
        }
        $memberRows = $this->database->fetchAll(new CompiledQuery(
            'SELECT DATE_FORMAT(`created_at_utc`, \'%Y-%m\') AS `event_month`, COUNT(*) AS `count` '
            . 'FROM `forwext_users` WHERE `status` = \'active\' AND `created_at_utc` >= :member_start '
            . 'AND `created_at_utc` < :member_end GROUP BY DATE_FORMAT(`created_at_utc`, \'%Y-%m\')',
            ['member_start' => self::format($start), 'member_end' => self::format($end)],
        ));
        foreach ($memberRows as $row) {
            $key = (string) $row['event_month'];
            if (isset($rows[$key])) {
                $rows[$key]['members'] = max(0, (int) $row['count']);
            }
        }

        $forumIds = $this->visibleForumIds($userId);
        if ($forumIds !== []) {
            [$threadIn, $threadParams] = self::inParameters($forumIds, 'growth_thread_forum_');
            $threadParams += ['thread_start' => self::format($start), 'thread_end' => self::format($end)];
            foreach ($this->database->fetchAll(new CompiledQuery(
                'SELECT DATE_FORMAT(`created_at_utc`, \'%Y-%m\') AS `event_month`, COUNT(*) AS `count` '
                . 'FROM `forwext_threads` WHERE `forum_node_id` IN (' . $threadIn . ') '
                . 'AND `created_at_utc` >= :thread_start AND `created_at_utc` < :thread_end '
                . 'AND `deleted` = 0 AND `archived` = 0 AND `moderation_state` = \'visible\' '
                . 'AND `merged_into_thread_id` IS NULL GROUP BY DATE_FORMAT(`created_at_utc`, \'%Y-%m\')',
                $threadParams,
            )) as $row) {
                $key = (string) $row['event_month'];
                if (isset($rows[$key])) {
                    $rows[$key]['threads'] = max(0, (int) $row['count']);
                }
            }

            [$postIn, $postParams] = self::inParameters($forumIds, 'growth_post_forum_');
            $postParams += ['post_start' => self::format($start), 'post_end' => self::format($end)];
            foreach ($this->database->fetchAll(new CompiledQuery(
                'SELECT DATE_FORMAT(p.`created_at_utc`, \'%Y-%m\') AS `event_month`, COUNT(*) AS `count` '
                . 'FROM `forwext_posts` p INNER JOIN `forwext_threads` t ON t.`thread_id` = p.`thread_id` '
                . 'WHERE t.`forum_node_id` IN (' . $postIn . ') AND p.`created_at_utc` >= :post_start '
                . 'AND p.`created_at_utc` < :post_end AND p.`deleted` = 0 AND p.`moderation_state` = \'visible\' '
                . 'AND t.`deleted` = 0 AND t.`archived` = 0 AND t.`moderation_state` = \'visible\' '
                . 'AND t.`merged_into_thread_id` IS NULL GROUP BY DATE_FORMAT(p.`created_at_utc`, \'%Y-%m\')',
                $postParams,
            )) as $row) {
                $key = (string) $row['event_month'];
                if (isset($rows[$key])) {
                    $rows[$key]['posts'] = max(0, (int) $row['count']);
                }
            }
        }

        return array_values($rows);
    }

    /** @return list<array{title:string,slug:string,thread_count:int,post_count:int}> */
    public function mostActiveForums(EntityId $userId, int $limit = 5): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new \InvalidArgumentException('Forum statistics limit is invalid.');
        }
        $forumIds = $this->visibleForumIds($userId);
        if ($forumIds === []) {
            return [];
        }
        [$threadIn, $threadParams] = self::inParameters($forumIds, 'thread_forum_');
        [$postIn, $postParams] = self::inParameters($forumIds, 'post_forum_');
        [$nodeIn, $nodeParams] = self::inParameters($forumIds, 'node_forum_');
        $parameters = $threadParams + $postParams + $nodeParams;
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT n.`title`, n.`slug`, COALESCE(tc.`thread_count`, 0) AS `thread_count`, '
            . 'COALESCE(pc.`post_count`, 0) AS `post_count` FROM `forwext_nodes` n '
            . 'LEFT JOIN (SELECT `forum_node_id`, COUNT(*) AS `thread_count` FROM `forwext_threads` '
            . 'WHERE `forum_node_id` IN (' . $threadIn . ') AND `deleted` = 0 AND `archived` = 0 '
            . 'AND `moderation_state` = \'visible\' AND `merged_into_thread_id` IS NULL GROUP BY `forum_node_id`) tc '
            . 'ON tc.`forum_node_id` = n.`node_id` '
            . 'LEFT JOIN (SELECT t.`forum_node_id`, COUNT(*) AS `post_count` FROM `forwext_posts` p '
            . 'INNER JOIN `forwext_threads` t ON t.`thread_id` = p.`thread_id` '
            . 'WHERE t.`forum_node_id` IN (' . $postIn . ') AND p.`deleted` = 0 '
            . 'AND p.`moderation_state` = \'visible\' AND t.`deleted` = 0 AND t.`archived` = 0 AND t.`moderation_state` = \'visible\' '
            . 'AND t.`merged_into_thread_id` IS NULL GROUP BY t.`forum_node_id`) pc '
            . 'ON pc.`forum_node_id` = n.`node_id` WHERE n.`node_id` IN (' . $nodeIn . ') '
            . 'AND n.`node_type` = \'forum\' ORDER BY `post_count` DESC, `thread_count` DESC, n.`title` ASC LIMIT ' . $limit,
            $parameters,
        ));

        return array_map(static fn (array $row): array => [
            'title' => (string) $row['title'],
            'slug' => (string) $row['slug'],
            'thread_count' => max(0, (int) $row['thread_count']),
            'post_count' => max(0, (int) $row['post_count']),
        ], $rows);
    }

    /** @return list<array{user_id:string,username:string,post_count:int}> */
    public function topContributors(EntityId $userId, int $limit = 5): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new \InvalidArgumentException('Forum statistics limit is invalid.');
        }
        $forumIds = $this->visibleForumIds($userId);
        if ($forumIds === []) {
            return [];
        }
        [$forumIn, $parameters] = self::inParameters($forumIds, 'forum_');
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT u.`user_id`, u.`username`, COUNT(*) AS `post_count` FROM `forwext_posts` p '
            . 'INNER JOIN `forwext_threads` t ON t.`thread_id` = p.`thread_id` '
            . 'INNER JOIN `forwext_users` u ON u.`user_id` = p.`author_user_id` '
            . 'LEFT JOIN `forwext_user_profiles` profile ON profile.`user_id` = u.`user_id` '
            . 'WHERE t.`forum_node_id` IN (' . $forumIn . ') AND u.`status` = \'active\' '
            . 'AND COALESCE(profile.`profile_visibility`, \'public\') = \'public\' '
            . 'AND p.`deleted` = 0 AND p.`moderation_state` = \'visible\' AND t.`deleted` = 0 '
            . 'AND t.`moderation_state` = \'visible\' AND t.`archived` = 0 AND t.`merged_into_thread_id` IS NULL '
            . 'GROUP BY u.`user_id`, u.`username` ORDER BY `post_count` DESC, u.`username_key` ASC LIMIT ' . $limit,
            $parameters,
        ));

        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'],
            'username' => (string) $row['username'],
            'post_count' => max(0, (int) $row['post_count']),
        ], $rows);
    }

    /** @return array<string, true> */
    private function visibleForumIds(EntityId $userId): array
    {
        $forumIds = [];
        foreach ($this->forumScopes->scopes($userId) as $scope) {
            if (str_starts_with($scope, self::FORUM_SCOPE_PREFIX)) {
                $id = substr($scope, strlen(self::FORUM_SCOPE_PREFIX));
                if ($id !== '') {
                    $forumIds[$id] = true;
                }
            }
        }
        return $forumIds;
    }

    /** @param array<string, true> $forumIds
     *  @return array{0:string,1:array<string,string>}
     */
    private static function inParameters(array $forumIds, string $prefix): array
    {
        $placeholders = [];
        $parameters = [];
        foreach (array_keys($forumIds) as $index => $id) {
            $name = $prefix . $index;
            $placeholders[] = ':' . $name;
            $parameters[$name] = $id;
        }
        return [implode(', ', $placeholders), $parameters];
    }

    private static function format(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }
}
