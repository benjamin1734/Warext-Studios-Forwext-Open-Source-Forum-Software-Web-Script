<?php

declare(strict_types=1);

namespace Forwext\Core\Profile;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseException;
use Forwext\Core\Database\QueryExecutor;

/** Reads public member ranking metrics from visible community activity. */
final readonly class MemberRankingReader
{
    private const SORTS = [
        'messages' => '`metrics`.`post_count` DESC, `users`.`created_at_utc` ASC',
        'reactions' => '`metrics`.`reaction_score` DESC, `metrics`.`post_count` DESC',
        'points' => '`metrics`.`points` DESC, `users`.`created_at_utc` ASC',
        'solutions' => '`metrics`.`solution_count` DESC, `metrics`.`post_count` DESC',
        'listings' => '`metrics`.`listing_count` DESC, `users`.`created_at_utc` ASC',
    ];

    public function __construct(private QueryExecutor $database)
    {
    }

    /** @return list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> */
    public function top(string $ranking, int $limit = 5, int $offset = 0, bool $includeMembersOnly = false): array
    {
        if ($ranking === 'active') {
            return $this->topActive($limit, $offset, $includeMembersOnly);
        }
        if (!isset(self::SORTS[$ranking])) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, min(10000, $offset));
        $visibility = $includeMembersOnly
            ? "COALESCE(`profiles`.`profile_visibility`,'public') IN ('public','members')"
            : "COALESCE(`profiles`.`profile_visibility`,'public')='public'";
        $metrics = self::metricsSql($ranking);
        $order = self::SORTS[$ranking];
        $metricFilter = match ($ranking) {
            'messages' => 'COALESCE(`metrics`.`post_count`,0)>0',
            'reactions' => 'COALESCE(`metrics`.`reaction_score`,0)<>0',
            'points' => '(GREATEST(TIMESTAMPDIFF(YEAR,`users`.`created_at_utc`,UTC_TIMESTAMP()),0)*1000+COALESCE(`metrics`.`post_count`,0)+COALESCE(`metrics`.`reaction_score`,0))>0',
            'solutions' => 'COALESCE(`metrics`.`solution_count`,0)>0',
            'listings' => 'COALESCE(`metrics`.`listing_count`,0)>0',
            default => '1=0',
        };
        $query = static fn (string $metricSql): CompiledQuery => new CompiledQuery(
            'SELECT `users`.`user_id`,`users`.`username`,`users`.`created_at_utc`, '
            . 'NULL AS `last_seen_at_utc`, '
            . '`metrics`.`post_count`,`metrics`.`reaction_score`,`metrics`.`solution_count`,`metrics`.`listing_count`, '
            . '(GREATEST(TIMESTAMPDIFF(YEAR,`users`.`created_at_utc`,UTC_TIMESTAMP()),0)*1000 '
            . '+ COALESCE(`metrics`.`post_count`,0) + COALESCE(`metrics`.`reaction_score`,0)) AS `points` '
            . 'FROM `forwext_users` `users` '
            . 'LEFT JOIN `forwext_user_profiles` `profiles` ON `profiles`.`user_id`=`users`.`user_id` '
            . 'LEFT JOIN (' . $metricSql . ') `metrics` ON `metrics`.`user_id`=`users`.`user_id` '
            . "WHERE `users`.`status`='active' AND " . $visibility . ' AND ' . $metricFilter . ' '
            . 'ORDER BY ' . $order . ',`users`.`username_key` ASC LIMIT ' . $limit . ' OFFSET ' . $offset,
        );
        try {
            $rows = $this->database->fetchAll($query($metrics));
        } catch (DatabaseException $failure) {
            if ($ranking !== 'points') {
                throw $failure;
            }
            // Reaction tables may be absent in older upgraded installations.
            // Preserve the points page using account age and visible posts.
            try {
                $rows = $this->database->fetchAll($query(self::metricsSql('points', false)));
            } catch (DatabaseException) {
                // Older schemas may also be missing visibility columns on posts
                // or threads. Account age is still a safe, public fallback.
                $rows = $this->database->fetchAll($query(self::accountAgeMetricsSql()));
            }
        }

        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'],
            'username' => (string) $row['username'],
            'created_at_utc' => (string) $row['created_at_utc'],
            'last_seen_at_utc' => is_string($row['last_seen_at_utc'] ?? null) ? $row['last_seen_at_utc'] : null,
            'active_seconds' => 0,
            'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
            'reaction_score' => (int) ($row['reaction_score'] ?? 0),
            'solution_count' => max(0, (int) ($row['solution_count'] ?? 0)),
            'listing_count' => max(0, (int) ($row['listing_count'] ?? 0)),
            'points' => (int) ($row['points'] ?? 0),
        ], $rows);
    }

    /** @return list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> */
    private function topActive(int $limit, int $offset, bool $includeMembersOnly): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, min(10000, $offset));
        $visibility = $includeMembersOnly ? "`presence`.`visibility` IN ('public','members')" : "`presence`.`visibility`='public'";
        $profileVisibility = $includeMembersOnly
            ? "COALESCE(`profiles`.`profile_visibility`,'public') IN ('public','members')"
            : "COALESCE(`profiles`.`profile_visibility`,'public')='public'";
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT `users`.`user_id`,`users`.`username`,`users`.`created_at_utc`,`presence`.`last_seen_at_utc`, '
            . '`presence`.`active_seconds`,0 AS `post_count`,0 AS `reaction_score`,0 AS `solution_count`,0 AS `listing_count`,0 AS `points` '
            . 'FROM `forwext_user_presence` `presence` INNER JOIN `forwext_users` `users` ON `users`.`user_id`=`presence`.`user_id` '
            . 'LEFT JOIN `forwext_user_profiles` `profiles` ON `profiles`.`user_id`=`users`.`user_id` '
            . "WHERE `users`.`status`='active' AND " . $visibility . ' AND ' . $profileVisibility . ' AND `presence`.`active_seconds`>0 '
            . 'ORDER BY `presence`.`active_seconds` DESC,`users`.`username_key` ASC LIMIT ' . $limit . ' OFFSET ' . $offset,
        ));
        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'], 'username' => (string) $row['username'],
            'created_at_utc' => (string) $row['created_at_utc'],
            'last_seen_at_utc' => is_string($row['last_seen_at_utc'] ?? null) ? $row['last_seen_at_utc'] : null,
            'active_seconds' => max(0, (int) ($row['active_seconds'] ?? 0)),
            'post_count' => 0, 'reaction_score' => 0, 'solution_count' => 0, 'listing_count' => 0, 'points' => 0,
        ], $rows);
    }

    /** @return list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> */
    public function topMonthlyMessages(int $limit = 5, int $offset = 0, bool $includeMembersOnly = false): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, min(10000, $offset));
        $visibility = $includeMembersOnly
            ? "COALESCE(`profiles`.`profile_visibility`,'public') IN ('public','members')"
            : "COALESCE(`profiles`.`profile_visibility`,'public')='public'";
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT `users`.`user_id`,`users`.`username`,`users`.`created_at_utc`,NULL AS `last_seen_at_utc`, '
            . 'COUNT(`p`.`post_id`) AS `post_count`,0 AS `reaction_score`,0 AS `solution_count`,0 AS `listing_count`, '
            . 'COUNT(`p`.`post_id`) AS `points` FROM `forwext_posts` `p` '
            . 'INNER JOIN `forwext_threads` `t` ON `t`.`thread_id`=`p`.`thread_id` '
            . 'INNER JOIN `forwext_users` `users` ON `users`.`user_id`=`p`.`author_user_id` '
            . 'LEFT JOIN `forwext_user_profiles` `profiles` ON `profiles`.`user_id`=`users`.`user_id` '
            . "WHERE `users`.`status`='active' AND " . $visibility . ' '
            . "AND `p`.`deleted`=0 AND `p`.`moderation_state`='visible' "
            . "AND `t`.`deleted`=0 AND `t`.`archived`=0 AND `t`.`merged_into_thread_id` IS NULL AND `t`.`moderation_state`='visible' "
            . "AND `p`.`created_at_utc` >= DATE_FORMAT(UTC_TIMESTAMP(),'%Y-%m-01 00:00:00') "
            . 'GROUP BY `users`.`user_id`,`users`.`username`,`users`.`created_at_utc` '
            . 'ORDER BY `post_count` DESC,`users`.`created_at_utc` ASC,`users`.`username_key` ASC LIMIT ' . $limit . ' OFFSET ' . $offset,
        ));

        return array_map(static fn (array $row): array => [
            'user_id' => (string) $row['user_id'],
            'username' => (string) $row['username'],
            'created_at_utc' => (string) $row['created_at_utc'],
            'last_seen_at_utc' => null,
            'active_seconds' => 0,
            'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
            'reaction_score' => 0,
            'solution_count' => 0,
            'listing_count' => 0,
            'points' => max(0, (int) ($row['points'] ?? 0)),
        ], $rows);
    }

    private static function metricsSql(string $ranking, bool $includeReactions = true): string
    {
        $needsReactions = $includeReactions && in_array($ranking, ['reactions', 'points'], true);
        $needsSolutions = $ranking === 'solutions';
        $needsListings = $ranking === 'listings';
        // Start from active users so account-age points are included even before
        // a member has published a visible post. Contribution rankings still
        // filter out zero-value rows in the outer query.
        $sql = 'SELECT `users`.`user_id`, COALESCE(`visible_posts`.`post_count`,0) AS `post_count`, '
            . ($needsReactions ? 'COALESCE(`reaction_scores`.`reaction_score`,0)' : '0') . ' AS `reaction_score`, '
            . ($needsSolutions ? 'COALESCE(`solutions`.`solution_count`,0)' : '0') . ' AS `solution_count`, '
            . ($needsListings ? 'COALESCE(`listings`.`listing_count`,0)' : '0') . ' AS `listing_count` '
            . 'FROM `forwext_users` `users` LEFT JOIN (SELECT `p`.`author_user_id` AS `user_id`,COUNT(*) AS `post_count` '
            . 'FROM `forwext_posts` `p` INNER JOIN `forwext_threads` `t` ON `t`.`thread_id`=`p`.`thread_id` '
            . "WHERE `p`.`author_user_id` IS NOT NULL AND `p`.`deleted`=0 AND `p`.`moderation_state`='visible' "
            . "AND `t`.`deleted`=0 AND `t`.`archived`=0 AND `t`.`merged_into_thread_id` IS NULL AND `t`.`moderation_state`='visible' "
            . 'GROUP BY `p`.`author_user_id`) `visible_posts` ON `visible_posts`.`user_id`=`users`.`user_id` ';
        if ($needsReactions) {
            $sql .= 'LEFT JOIN (SELECT `p`.`author_user_id` AS `user_id`,SUM(`types`.`score`) AS `reaction_score` '
            . 'FROM `forwext_post_reactions` `r` INNER JOIN `forwext_reaction_types` `types` ON `types`.`reaction_key`=`r`.`reaction_key` '
            . 'INNER JOIN `forwext_posts` `p` ON `p`.`post_id`=`r`.`post_id` '
            . 'INNER JOIN `forwext_threads` `t` ON `t`.`thread_id`=`p`.`thread_id` '
            . "WHERE `p`.`author_user_id` IS NOT NULL AND `p`.`deleted`=0 AND `p`.`moderation_state`='visible' "
            . "AND `t`.`deleted`=0 AND `t`.`archived`=0 AND `t`.`merged_into_thread_id` IS NULL AND `t`.`moderation_state`='visible' "
            . 'GROUP BY `p`.`author_user_id`) `reaction_scores` ON `reaction_scores`.`user_id`=`users`.`user_id` ';
        }
        if ($needsSolutions) {
            $sql .= 'LEFT JOIN (SELECT `p`.`author_user_id` AS `user_id`,COUNT(*) AS `solution_count` '
            . 'FROM `forwext_thread_solutions` `s` INNER JOIN `forwext_posts` `p` ON `p`.`post_id`=`s`.`post_id` '
            . 'INNER JOIN `forwext_threads` `t` ON `t`.`thread_id`=`s`.`thread_id` '
            . "WHERE `p`.`author_user_id` IS NOT NULL AND `p`.`deleted`=0 AND `p`.`moderation_state`='visible' "
            . "AND `t`.`deleted`=0 AND `t`.`archived`=0 AND `t`.`merged_into_thread_id` IS NULL AND `t`.`moderation_state`='visible' "
            . 'GROUP BY `p`.`author_user_id`) `solutions` ON `solutions`.`user_id`=`users`.`user_id` ';
        }
        if ($needsListings) {
            $sql .= 'LEFT JOIN (SELECT `seller_user_id` AS `user_id`,COUNT(*) AS `listing_count` '
            . "FROM `forwext_marketplace_listings` WHERE `state` IN ('active','sold') GROUP BY `seller_user_id`) `listings` "
            . 'ON `listings`.`user_id`=`users`.`user_id` ';
        }

        return $sql;
    }

    private static function accountAgeMetricsSql(): string
    {
        return 'SELECT `users`.`user_id`,0 AS `post_count`,0 AS `reaction_score`, '
            . '0 AS `solution_count`,0 AS `listing_count` FROM `forwext_users` `users`';
    }
}
