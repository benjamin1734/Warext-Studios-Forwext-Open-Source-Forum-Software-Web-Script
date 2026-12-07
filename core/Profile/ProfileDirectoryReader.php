<?php

declare(strict_types=1);

namespace Forwext\Core\Profile;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseException;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use PDOException;

final readonly class ProfileDirectoryReader
{
    public function __construct(private QueryExecutor $database)
    {
    }

    /** @return array{post_count:int,thread_count:int,follower_count:int,following_count:int,reaction_count:int,reaction_score:int,trophy_count:int} */
    public function accountSummary(EntityId $userId): array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT '
            . '(SELECT COUNT(*) FROM `forwext_posts` p INNER JOIN `forwext_threads` t ON t.`thread_id`=p.`thread_id` '
            . "WHERE p.`author_user_id`=:post_user AND p.`deleted`=0 AND p.`moderation_state`='visible' "
            . 'AND t.`deleted`=0 AND t.`archived`=0 AND t.`merged_into_thread_id` IS NULL '
            . "AND t.`moderation_state`='visible') AS `post_count`, "
            . '(SELECT COUNT(*) FROM `forwext_threads` t '
            . "WHERE t.`author_user_id`=:thread_user AND t.`deleted`=0 AND t.`archived`=0 "
            . "AND t.`merged_into_thread_id` IS NULL AND t.`moderation_state`='visible') AS `thread_count`, "
            . '(SELECT COUNT(*) FROM `forwext_user_follows` f WHERE f.`followed_user_id`=:follower_user) AS `follower_count`, '
            . '(SELECT COUNT(*) FROM `forwext_user_follows` f WHERE f.`follower_user_id`=:following_user) AS `following_count`, '
            . '(SELECT COUNT(*) FROM `forwext_post_reactions` r '
            . 'INNER JOIN `forwext_posts` p ON p.`post_id`=r.`post_id` '
            . 'INNER JOIN `forwext_threads` t ON t.`thread_id`=p.`thread_id` '
            . 'WHERE p.`author_user_id`=:reaction_user AND p.`deleted`=0 AND p.`moderation_state`=\'visible\' '
            . 'AND t.`deleted`=0 AND t.`archived`=0 AND t.`merged_into_thread_id` IS NULL '
            . "AND t.`moderation_state`='visible') AS `reaction_count`, "
            . '(SELECT COALESCE(SUM(rt.`score`),0) FROM `forwext_post_reactions` r '
            . 'INNER JOIN `forwext_reaction_types` rt ON rt.`reaction_key`=r.`reaction_key` '
            . 'INNER JOIN `forwext_posts` p ON p.`post_id`=r.`post_id` '
            . 'INNER JOIN `forwext_threads` t ON t.`thread_id`=p.`thread_id` '
            . 'WHERE p.`author_user_id`=:score_user AND p.`deleted`=0 AND p.`moderation_state`=\'visible\' '
            . 'AND t.`deleted`=0 AND t.`archived`=0 AND t.`merged_into_thread_id` IS NULL '
            . "AND t.`moderation_state`='visible') AS `reaction_score`, "
            . '(SELECT COUNT(*) FROM `forwext_user_trophies` g '
            . 'INNER JOIN `forwext_trophies` tr ON tr.`trophy_id`=g.`trophy_id` '
            . 'WHERE g.`user_id`=:trophy_user AND g.`revoked_at_utc` IS NULL AND tr.`active`=1) AS `trophy_count`',
            [
                'post_user' => $userId->value(),
                'thread_user' => $userId->value(),
                'follower_user' => $userId->value(),
                'following_user' => $userId->value(),
                'reaction_user' => $userId->value(),
                'score_user' => $userId->value(),
                'trophy_user' => $userId->value(),
            ],
        ));

        return [
            'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
            'thread_count' => max(0, (int) ($row['thread_count'] ?? 0)),
            'follower_count' => max(0, (int) ($row['follower_count'] ?? 0)),
            'following_count' => max(0, (int) ($row['following_count'] ?? 0)),
            'reaction_count' => max(0, (int) ($row['reaction_count'] ?? 0)),
            'reaction_score' => (int) ($row['reaction_score'] ?? 0),
            'trophy_count' => max(0, (int) ($row['trophy_count'] ?? 0)),
        ];
    }

    /** @return list<array{name:string,kind:string,text_color:?string,banner_color:?string}> */
    public function memberCardRoles(EntityId $userId): array
    {
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT r.`name`, r.`kind`, a.`text_color`, a.`banner_color` '
            . 'FROM `forwext_user_role_assignments` ura '
            . 'INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` '
            . 'LEFT JOIN `forwext_role_appearances` a ON a.`role_id`=r.`role_id` '
            . "WHERE ura.`user_id`=:user_id AND r.`kind` IN ('staff','custom') "
            . 'AND COALESCE(a.`show_posts`,1)=1 '
            . 'ORDER BY r.`priority` DESC, r.`name`, r.`role_id` LIMIT 6',
            ['user_id' => $userId->value()],
        ));

        $roles = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $kind = (string) ($row['kind'] ?? 'custom');
            $textColor = is_string($row['text_color'] ?? null) ? strtoupper($row['text_color']) : null;
            $bannerColor = is_string($row['banner_color'] ?? null) ? strtoupper($row['banner_color']) : null;
            $roles[] = [
                'name' => mb_substr($name, 0, 100, 'UTF-8'),
                'kind' => $kind === 'staff' ? 'staff' : 'custom',
                'text_color' => $textColor !== null && preg_match('/^#[0-9A-F]{6}$/D', $textColor) === 1 ? $textColor : null,
                'banner_color' => $bannerColor !== null && preg_match('/^#[0-9A-F]{6}$/D', $bannerColor) === 1 ? $bannerColor : null,
            ];
        }

        return $roles;
    }

    /** @return list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}> */
    public function memberProfileRoleBanners(EntityId $userId): array
    {
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT r.`name`, r.`kind`, a.`banner_text`, a.`text_color`, a.`banner_color`, '
            . 'a.`gradient_from`, a.`gradient_to`, a.`gradient_angle`, a.`icon`, '
            . 'COALESCE(a.`pattern`,\'none\') AS `pattern`, COALESCE(a.`animation`,\'none\') AS `animation`, '
            . 'COALESCE(a.`show_mobile`,1) AS `show_mobile` '
            . 'FROM `forwext_user_role_assignments` ura '
            . 'INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` '
            . 'LEFT JOIN `forwext_role_appearances` a ON a.`role_id`=r.`role_id` '
            . "WHERE ura.`user_id`=:user_id AND r.`kind` IN ('staff','custom') "
            . 'AND COALESCE(a.`show_profile`,1)=1 '
            . 'ORDER BY r.`priority` DESC, r.`name`, r.`role_id` LIMIT 6',
            ['user_id' => $userId->value()],
        ));

        return array_values(array_filter(array_map(
            fn (array $row): ?array => $this->normalizeRoleBannerRow($row),
            $rows,
        )));
    }

    /**
     * @param list<EntityId> $userIds
     * @return array<string,list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}>>
     */
    public function memberProfileRoleBannersForUsers(array $userIds): array
    {
        $uniqueIds = [];
        foreach ($userIds as $userId) {
            if ($userId instanceof EntityId) {
                $uniqueIds[$userId->value()] = $userId->value();
            }
        }
        if ($uniqueIds === []) {
            return [];
        }

        $parameters = [];
        $placeholders = [];
        foreach (array_values($uniqueIds) as $index => $userId) {
            $key = 'profile_role_user_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $userId;
        }

        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT ura.`user_id`, r.`name`, r.`kind`, a.`banner_text`, a.`text_color`, a.`banner_color`, '
            . 'a.`gradient_from`, a.`gradient_to`, a.`gradient_angle`, a.`icon`, '
            . 'COALESCE(a.`pattern`,\'none\') AS `pattern`, COALESCE(a.`animation`,\'none\') AS `animation`, '
            . 'COALESCE(a.`show_mobile`,1) AS `show_mobile` '
            . 'FROM `forwext_user_role_assignments` ura '
            . 'INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` '
            . 'LEFT JOIN `forwext_role_appearances` a ON a.`role_id`=r.`role_id` '
            . 'WHERE ura.`user_id` IN (' . implode(',', $placeholders) . ') '
            . "AND r.`kind` IN ('staff','custom') AND COALESCE(a.`show_profile`,1)=1 "
            . 'ORDER BY ura.`user_id`, r.`priority` DESC, r.`name`, r.`role_id`',
            $parameters,
        ));

        $bannersByUser = [];
        foreach ($rows as $row) {
            $userId = is_string($row['user_id'] ?? null) ? $row['user_id'] : '';
            if (!isset($uniqueIds[$userId]) || count($bannersByUser[$userId] ?? []) >= 6) {
                continue;
            }
            $banner = $this->normalizeRoleBannerRow($row);
            if ($banner !== null) {
                $bannersByUser[$userId][] = $banner;
            }
        }

        return $bannersByUser;
    }

    /** @param list<EntityId> $userIds
     *  @return array<string,list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}>>
     */
    public function memberPostRoleBannersForUsers(array $userIds): array
    {
        $uniqueIds = [];
        foreach ($userIds as $userId) {
            if ($userId instanceof EntityId) {
                $uniqueIds[$userId->value()] = $userId->value();
            }
        }
        if ($uniqueIds === []) {
            return [];
        }

        $parameters = [];
        $placeholders = [];
        foreach (array_values($uniqueIds) as $index => $userId) {
            $key = 'role_user_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $userId;
        }
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT ura.`user_id`, r.`name`, r.`kind`, a.`banner_text`, a.`text_color`, a.`banner_color`, '
            . 'a.`gradient_from`, a.`gradient_to`, a.`gradient_angle`, a.`icon`, '
            . 'COALESCE(a.`pattern`,\'none\') AS `pattern`, COALESCE(a.`animation`,\'none\') AS `animation`, '
            . 'COALESCE(a.`show_mobile`,1) AS `show_mobile` '
            . 'FROM `forwext_user_role_assignments` ura '
            . 'INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` '
            . 'LEFT JOIN `forwext_role_appearances` a ON a.`role_id`=r.`role_id` '
            . 'WHERE ura.`user_id` IN (' . implode(',', $placeholders) . ') AND r.`kind` IN (\'staff\',\'custom\') '
            . 'AND COALESCE(a.`show_posts`,1)=1 '
            . 'ORDER BY ura.`user_id`, r.`priority` DESC, r.`name`, r.`role_id`',
            $parameters,
        ));

        $rolesByUser = [];
        foreach ($rows as $row) {
            $userId = is_string($row['user_id'] ?? null) ? $row['user_id'] : '';
            if (!isset($uniqueIds[$userId]) || count($rolesByUser[$userId] ?? []) >= 6) {
                continue;
            }
            $role = $this->normalizeRoleBannerRow($row);
            if ($role !== null) {
                $rolesByUser[$userId][] = $role;
            }
        }

        return $rolesByUser;
    }

    /** @return array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}|null */
    private function normalizeRoleBannerRow(array $row): ?array
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $color = static function (mixed $value): ?string {
            if (!is_string($value) || preg_match('/^#[0-9A-Fa-f]{6}$/D', $value) !== 1) {
                return null;
            }
            return strtoupper($value);
        };
        $storedIcon = is_string($row['icon'] ?? null) ? $row['icon'] : null;
        $icon = $storedIcon !== null && in_array(
            $storedIcon, ['shield', 'star', 'crown', 'hammer', 'check', 'diamond'], true,
        ) ? $storedIcon : ($storedIcon !== null
            && strlen($storedIcon) <= 255
            && preg_match('//u', $storedIcon) === 1
            && preg_match('/[\x00-\x1F\x7F]/', $storedIcon) !== 1
            && (strlen($storedIcon) <= 32 || preg_match('#^/uploads/role-icons/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#D', $storedIcon) === 1)
            ? $storedIcon
            : null);
        return [
            'name' => mb_substr($name, 0, 100, 'UTF-8'),
            'kind' => ($row['kind'] ?? null) === 'staff' ? 'staff' : 'custom',
            'banner_text' => is_string($row['banner_text'] ?? null) ? mb_substr(trim($row['banner_text']), 0, 64, 'UTF-8') : null,
            'text_color' => $color($row['text_color'] ?? null),
            'banner_color' => $color($row['banner_color'] ?? null),
            'gradient_from' => $color($row['gradient_from'] ?? null),
            'gradient_to' => $color($row['gradient_to'] ?? null),
            'gradient_angle' => max(0, min(360, (int) ($row['gradient_angle'] ?? 90))),
            'icon' => $icon,
            'pattern' => is_string($row['pattern'] ?? null) && in_array(
                $row['pattern'], ['none', 'stripes', 'dots', 'grid', 'diagonal'], true,
            ) ? $row['pattern'] : 'none',
            'animation' => is_string($row['animation'] ?? null) && in_array(
                $row['animation'], ['none', 'pulse', 'glow', 'shimmer', 'rainbow'], true,
            ) ? $row['animation'] : 'none',
            'show_mobile' => (bool) ($row['show_mobile'] ?? true),
        ];
    }

    /** @return array{is_staff:bool,presence_visible:bool,is_online:bool,last_seen_at_utc:?string,activity_label:?string} */
    public function memberSignals(
        EntityId $userId,
        bool $viewerAuthenticated,
        ?string $onlineSinceUtc = null,
    ): array {
        $onlineSinceUtc ??= gmdate('Y-m-d H:i:s', time() - 300);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $onlineSinceUtc) !== 1) {
            throw new ProfileException('Member presence window is invalid.');
        }

        $presenceVisibility = $viewerAuthenticated
            ? "pr.`visibility` IN ('public','members')"
            : "pr.`visibility` = 'public'";
        $query = new CompiledQuery(
            'SELECT '
            . 'CASE WHEN ' . $presenceVisibility . ' THEN 1 ELSE 0 END AS `presence_visible`, '
            . 'CASE WHEN ' . $presenceVisibility . ' AND pr.`last_seen_at_utc` >= :presence_since THEN 1 ELSE 0 END AS `is_online`, '
            . 'CASE WHEN ' . $presenceVisibility . ' THEN pr.`last_seen_at_utc` ELSE NULL END AS `last_seen_at_utc`, '
            . 'CASE WHEN ' . $presenceVisibility . ' AND pr.`last_seen_at_utc` >= :presence_since_activity THEN '
            . "CASE pr.`activity_type` WHEN 'home' THEN 'Forum ana sayfasını görüntülüyor' "
            . "WHEN 'thread' THEN 'Bir konuyu inceliyor' WHEN 'listing' THEN 'Bir ürünü inceliyor' "
            . "WHEN 'server' THEN 'Bir sunucuyu inceliyor' WHEN 'forums' THEN 'Forumları keşfediyor' "
            . "WHEN 'forum' THEN 'Bir forumu inceliyor' WHEN 'marketplace' THEN 'Marketplace alanını inceliyor' "
            . "WHEN 'servers' THEN 'Sunucu listesini inceliyor' WHEN 'members' THEN 'Üye profillerini inceliyor' "
            . "WHEN 'help' THEN 'Yardım merkezini inceliyor' WHEN 'groups' THEN 'Topluluk gruplarını inceliyor' "
            . "WHEN 'portfolio' THEN 'Portfolyoları inceliyor' WHEN 'giveaways' THEN 'Çekilişleri inceliyor' "
            . "ELSE NULL END ELSE NULL END AS `activity_label`, "
            . "EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
            . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
            . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff') AS `is_staff` "
            . 'FROM `forwext_users` u '
            . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id`=u.`user_id` '
            . 'LEFT JOIN `forwext_user_presence` pr ON pr.`user_id`=u.`user_id` '
            . "WHERE u.`user_id`=:user_id AND u.`status`='active' "
            . "AND COALESCE(p.`profile_visibility`,'public')='public' LIMIT 1",
            ['presence_since' => $onlineSinceUtc, 'presence_since_activity' => $onlineSinceUtc, 'user_id' => $userId->value()],
        );
        try {
            $row = $this->database->fetchOne($query);
        } catch (DatabaseException $failure) {
            if (self::isMissingPresenceTable($failure)) {
                // Keep profile cards available on installations where the
                // additive presence migration has not created its table yet.
                error_log('Forwext member presence table unavailable; using profile-only signals.');
                $row = $this->database->fetchOne(new CompiledQuery(
                    'SELECT 0 AS `presence_visible`, 0 AS `is_online`, '
                    . 'NULL AS `last_seen_at_utc`, NULL AS `activity_label`, '
                    . "EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
                    . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
                    . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff') AS `is_staff` "
                    . 'FROM `forwext_users` u '
                    . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id`=u.`user_id` '
                    . "WHERE u.`user_id`=:user_id AND u.`status`='active' "
                    . "AND COALESCE(p.`profile_visibility`,'public')='public' LIMIT 1",
                    ['user_id' => $userId->value()],
                ));
            } elseif (!self::isMissingPresenceActivityColumn($failure)) {
                throw $failure;
            } else {
                // Activity columns are additive. If an installation is between
                // file deployment and migration, preserve the member card and its
                // core online state while omitting only the activity label.
                error_log('Forwext member presence activity columns unavailable; using basic presence query.');
                $row = $this->database->fetchOne(new CompiledQuery(
                    'SELECT '
                    . 'CASE WHEN ' . $presenceVisibility . ' THEN 1 ELSE 0 END AS `presence_visible`, '
                    . 'CASE WHEN ' . $presenceVisibility . ' AND pr.`last_seen_at_utc` >= :presence_since THEN 1 ELSE 0 END AS `is_online`, '
                    . 'CASE WHEN ' . $presenceVisibility . ' THEN pr.`last_seen_at_utc` ELSE NULL END AS `last_seen_at_utc`, '
                    . 'NULL AS `activity_label`, '
                    . "EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
                    . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
                    . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff') AS `is_staff` "
                    . 'FROM `forwext_users` u '
                    . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id`=u.`user_id` '
                    . 'LEFT JOIN `forwext_user_presence` pr ON pr.`user_id`=u.`user_id` '
                    . "WHERE u.`user_id`=:user_id AND u.`status`='active' "
                    . "AND COALESCE(p.`profile_visibility`,'public')='public' LIMIT 1",
                    ['presence_since' => $onlineSinceUtc, 'user_id' => $userId->value()],
                ));
            }
        }

        return [
            'is_staff' => (bool) ($row['is_staff'] ?? false),
            'presence_visible' => (bool) ($row['presence_visible'] ?? false),
            'is_online' => (bool) ($row['is_online'] ?? false),
            'last_seen_at_utc' => is_string($row['last_seen_at_utc'] ?? null)
                ? $row['last_seen_at_utc']
                : null,
            'activity_label' => is_string($row['activity_label'] ?? null) && $row['activity_label'] !== ''
                ? $row['activity_label']
                : null,
        ];
    }

    /** @return list<array{user_id:string,username:string,created_at:string,has_avatar:bool,post_count:int,thread_count:int,is_staff:bool,is_online:bool}> */
    public function latestPublic(int $limit = 24): array
    {
        return $this->searchPublic('', 'newest', $limit, 0);
    }

    /** @return list<array{user_id:string,username:string,created_at:string,has_avatar:bool,post_count:int,thread_count:int,is_staff:bool,is_online:bool}> */
    public function searchPublic(
        string $query = '',
        string $sort = 'newest',
        int $limit = 24,
        int $offset = 0,
        bool $staffOnly = false,
        bool $viewerAuthenticated = false,
        ?string $onlineSinceUtc = null,
        bool $onlineOnly = false,
        string $locationQuery = '',
        string $interestsQuery = '',
        ?EntityId $viewerId = null,
    ): array {
        if ($limit < 1 || $limit > 100 || $offset < 0 || $offset > 100000) {
            throw new ProfileException('Member directory pagination is invalid.');
        }
        if (strlen($query) > 64 || strlen($locationQuery) > 120 || strlen($interestsQuery) > 120
            || !in_array($sort, ['newest', 'username', 'messages'], true)) {
            throw new ProfileException('Member directory query is invalid.');
        }
        $onlineSinceUtc ??= gmdate('Y-m-d H:i:s');
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $onlineSinceUtc) !== 1) {
            throw new ProfileException('Member directory presence window is invalid.');
        }

        $where = "u.`status` = 'active' AND COALESCE(p.`profile_visibility`, 'public') = 'public'";
        $presenceVisibility = $viewerAuthenticated
            ? "pr.`visibility` IN ('public','members')"
            : "pr.`visibility` = 'public'";
        if ($onlineOnly) {
            $where .= ' AND pr.`last_seen_at_utc` >= :online_since AND ' . $presenceVisibility;
        }
        if ($staffOnly) {
            $where .= " AND EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
                . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
                . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff')";
        }
        $parameters = [];
        $parameters['presence_since'] = $onlineSinceUtc;
        if ($onlineOnly) {
            $parameters['online_since'] = $onlineSinceUtc;
        }
        if ($query !== '') {
            $where .= ' AND u.`username` LIKE :username_query ESCAPE \'=\'';
            $parameters['username_query'] = '%' . self::escapeLike($query) . '%';
        }
        if ($locationQuery !== '') {
            $where .= ' AND p.`location` LIKE :location_query ESCAPE \'=\' AND p.`location_visibility` '
                . ($viewerAuthenticated ? "IN ('public','members')" : "='public'");
            $parameters['location_query'] = '%' . self::escapeLike($locationQuery) . '%';
        }
        if ($interestsQuery !== '') {
            $where .= ' AND p.`interests` LIKE :interests_query ESCAPE \'=\' AND p.`interests_visibility` '
                . ($viewerAuthenticated ? "IN ('public','members')" : "='public'");
            $parameters['interests_query'] = '%' . self::escapeLike($interestsQuery) . '%';
        }
        $order = match ($sort) {
            'username' => 'u.`username_key` ASC,u.`user_id` ASC',
            'messages' => 'COALESCE(stats.`post_count`,0) DESC,u.`created_at_utc` DESC,u.`user_id` DESC',
            default => 'u.`created_at_utc` DESC,u.`user_id` DESC',
        };

        $directoryQuery = static function (bool $includePresence) use (
            $where,
            $order,
            $limit,
            $offset,
            $parameters,
            $presenceVisibility,
            $onlineSinceUtc,
            $viewerAuthenticated,
        ): CompiledQuery {
            $queryParameters = $parameters;
            if ($includePresence) {
                $onlineProjection = 'CASE WHEN pr.`last_seen_at_utc` >= :presence_since AND '
                    . $presenceVisibility . ' THEN 1 ELSE 0 END AS `is_online`, ';
                $presenceJoin = 'LEFT JOIN `forwext_user_presence` pr ON pr.`user_id` = u.`user_id` ';
                $queryParameters['presence_since'] = $onlineSinceUtc;
            } else {
                $onlineProjection = '0 AS `is_online`, ';
                $presenceJoin = '';
                unset($queryParameters['presence_since']);
            }

            return new CompiledQuery(
                'SELECT u.`user_id`,u.`username`,u.`created_at_utc`, '
                . 'p.`avatar_path` AS `avatar_path`, '
                . 'CASE WHEN p.`location_visibility` ' . ($viewerAuthenticated ? "IN ('public','members')" : "='public'")
                . ' THEN p.`location` ELSE \'\' END AS `location`, '
                . 'CASE WHEN p.`interests_visibility` ' . ($viewerAuthenticated ? "IN ('public','members')" : "='public'")
                . ' THEN p.`interests` ELSE \'\' END AS `interests`, '
                . 'COALESCE(stats.`post_count`,0) AS `post_count`,COALESCE(stats.`thread_count`,0) AS `thread_count`,'
                . $onlineProjection
                . "EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
                . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
                . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff') AS `is_staff` "
                . 'FROM `forwext_users` u '
                . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id` = u.`user_id` '
                . $presenceJoin
                . 'LEFT JOIN (SELECT p.`author_user_id`,COUNT(*) AS `post_count`,COUNT(DISTINCT p.`thread_id`) AS `thread_count` '
                . 'FROM `forwext_posts` p INNER JOIN `forwext_threads` t ON t.`thread_id`=p.`thread_id` '
                . "WHERE p.`deleted`=0 AND p.`moderation_state`='visible' AND t.`deleted`=0 AND t.`archived`=0 "
                . "AND t.`merged_into_thread_id` IS NULL AND t.`moderation_state`='visible' GROUP BY p.`author_user_id`) stats "
                . 'ON stats.`author_user_id`=u.`user_id` '
                . 'WHERE ' . $where . ' ORDER BY ' . $order
                . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
                $queryParameters,
            );
        };
        try {
            $rows = $this->database->fetchAll($directoryQuery(true));
        } catch (DatabaseException $failure) {
            if (!self::isMissingPresenceTable($failure)) {
                throw $failure;
            }
            if ($onlineOnly) {
                return [];
            }
            error_log('Forwext member directory presence table unavailable; showing members without online state.');
            $rows = $this->database->fetchAll($directoryQuery(false));
        }

        return array_map(
            static fn (array $row): array => [
                'user_id' => (string) $row['user_id'],
                'username' => (string) $row['username'],
                'created_at' => (string) $row['created_at_utc'],
                'has_avatar' => is_string($row['avatar_path'] ?? null)
                    && $row['avatar_path'] !== '',
                'post_count' => max(0, (int) ($row['post_count'] ?? 0)),
                'thread_count' => max(0, (int) ($row['thread_count'] ?? 0)),
                'is_staff' => (bool) ($row['is_staff'] ?? false),
                'is_online' => (bool) ($row['is_online'] ?? false),
                'location' => (string) ($row['location'] ?? ''),
                'interests' => (string) ($row['interests'] ?? ''),
            ],
            $rows,
        );
    }

    /** @return list<array{user_id:string,username:string,created_at:string,has_avatar:bool}> */
    public function searchPublicStaff(
        string $query = '',
        int $limit = 24,
        int $offset = 0,
        bool $viewerAuthenticated = false,
        ?EntityId $viewerId = null,
    ): array {
        if ($limit < 1 || $limit > 100 || $offset < 0 || $offset > 100000) {
            throw new ProfileException('Staff directory pagination is invalid.');
        }
        if (strlen($query) > 64) {
            throw new ProfileException('Staff directory query is invalid.');
        }

        $where = "u.`status` = 'active' AND COALESCE(p.`profile_visibility`, 'public') = 'public' "
            . "AND EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
            . "INNER JOIN `forwext_roles` r ON r.`role_id` = ura.`role_id` "
            . "WHERE ura.`user_id` = u.`user_id` AND r.`kind` = 'staff')";
        $parameters = [];
        if ($query !== '') {
            $where .= ' AND u.`username` LIKE :username_query ESCAPE \'=\'';
            $parameters['username_query'] = '%' . self::escapeLike($query) . '%';
        }
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT u.`user_id`, u.`username`, u.`created_at_utc`, '
            . 'p.`avatar_path` AS `avatar_path` '
            . 'FROM `forwext_users` u '
            . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id` = u.`user_id` '
            . 'WHERE ' . $where
            . ' ORDER BY u.`username_key` ASC, u.`user_id` ASC'
            . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
            $parameters,
        ));

        return array_map(
            static fn (array $row): array => [
                'user_id' => (string) $row['user_id'],
                'username' => (string) $row['username'],
                'created_at' => (string) $row['created_at_utc'],
                'has_avatar' => is_string($row['avatar_path'] ?? null)
                    && $row['avatar_path'] !== '',
            ],
            $rows,
        );
    }

    public function countPublicStaff(string $query = ''): int
    {
        if (strlen($query) > 64) {
            throw new ProfileException('Staff directory query is invalid.');
        }

        $where = "u.`status` = 'active' AND COALESCE(p.`profile_visibility`, 'public') = 'public' "
            . "AND EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
            . "INNER JOIN `forwext_roles` r ON r.`role_id` = ura.`role_id` "
            . "WHERE ura.`user_id` = u.`user_id` AND r.`kind` = 'staff')";
        $parameters = [];
        if ($query !== '') {
            $where .= ' AND u.`username` LIKE :username_query ESCAPE \'=\'';
            $parameters['username_query'] = '%' . self::escapeLike($query) . '%';
        }

        return (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_users` u '
            . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id` = u.`user_id` '
            . 'WHERE ' . $where,
            $parameters,
        ));
    }

    public function countPublic(
        string $query = '',
        bool $staffOnly = false,
        bool $onlineOnly = false,
        bool $viewerAuthenticated = false,
        ?string $onlineSinceUtc = null,
        string $locationQuery = '',
        string $interestsQuery = '',
    ): int
    {
        if (strlen($query) > 64 || strlen($locationQuery) > 120 || strlen($interestsQuery) > 120) {
            throw new ProfileException('Member directory query is invalid.');
        }
        $where = "u.`status` = 'active' AND COALESCE(p.`profile_visibility`, 'public') = 'public'";
        $parameters = [];
        if ($onlineOnly) {
            $onlineSinceUtc ??= gmdate('Y-m-d H:i:s');
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $onlineSinceUtc) !== 1) {
                throw new ProfileException('Member directory presence window is invalid.');
            }
            $visibility = $viewerAuthenticated
                ? "pr.`visibility` IN ('public','members')"
                : "pr.`visibility` = 'public'";
            $where .= ' AND pr.`last_seen_at_utc` >= :online_since AND ' . $visibility;
            $parameters['online_since'] = $onlineSinceUtc;
        }
        if ($staffOnly) {
            $where .= " AND EXISTS (SELECT 1 FROM `forwext_user_role_assignments` ura "
                . "INNER JOIN `forwext_roles` r ON r.`role_id`=ura.`role_id` "
                . "WHERE ura.`user_id`=u.`user_id` AND r.`kind`='staff')";
        }
        if ($query !== '') {
            $where .= ' AND u.`username` LIKE :username_query ESCAPE \'=\'';
            $parameters['username_query'] = '%' . self::escapeLike($query) . '%';
        }
        if ($locationQuery !== '') {
            $where .= ' AND p.`location` LIKE :location_query ESCAPE \'=\' AND p.`location_visibility` '
                . ($viewerAuthenticated ? "IN ('public','members')" : "='public'");
            $parameters['location_query'] = '%' . self::escapeLike($locationQuery) . '%';
        }
        if ($interestsQuery !== '') {
            $where .= ' AND p.`interests` LIKE :interests_query ESCAPE \'=\' AND p.`interests_visibility` '
                . ($viewerAuthenticated ? "IN ('public','members')" : "='public'");
            $parameters['interests_query'] = '%' . self::escapeLike($interestsQuery) . '%';
        }

        try {
            return max(0, (int) $this->database->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM `forwext_users` u '
                . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id` = u.`user_id` '
                . ($onlineOnly ? 'LEFT JOIN `forwext_user_presence` pr ON pr.`user_id` = u.`user_id` ' : '')
                . 'WHERE ' . $where,
                $parameters,
            )));
        } catch (DatabaseException $failure) {
            if (!$onlineOnly || !self::isMissingPresenceTable($failure)) {
                throw $failure;
            }
            error_log('Forwext online member filter unavailable; returning zero until presence migration is installed.');
            return 0;
        }
    }

    public function countPublicOnline(bool $viewerAuthenticated, string $onlineSinceUtc): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $onlineSinceUtc) !== 1) {
            throw new ProfileException('Member directory presence window is invalid.');
        }
        $visibility = $viewerAuthenticated
            ? "pr.`visibility` IN ('public','members')"
            : "pr.`visibility` = 'public'";
        $profileVisibility = $viewerAuthenticated
            ? "COALESCE(p.`profile_visibility`,'public') IN ('public','members')"
            : "COALESCE(p.`profile_visibility`,'public')='public'";
        try {
            return max(0, (int) $this->database->fetchValue(new CompiledQuery(
                'SELECT COUNT(*) FROM `forwext_user_presence` pr '
                . 'INNER JOIN `forwext_users` u ON u.`user_id` = pr.`user_id` '
                . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id` = u.`user_id` '
                . "WHERE u.`status`='active' AND " . $profileVisibility . ' '
                . 'AND pr.`last_seen_at_utc` >= :online_since AND ' . $visibility,
                ['online_since' => $onlineSinceUtc],
            )));
        } catch (DatabaseException $failure) {
            if (!self::isMissingPresenceTable($failure)) {
                throw $failure;
            }
            error_log('Forwext online member count unavailable; returning zero until presence migration is installed.');
            return 0;
        }
    }

    public function countPublicCreatedSince(string $utcDate): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $utcDate) !== 1) {
            throw new ProfileException('Member directory date is invalid.');
        }
        return max(0, (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_users` u '
            . 'LEFT JOIN `forwext_user_profiles` p ON p.`user_id`=u.`user_id` '
            . "WHERE u.`status`='active' AND COALESCE(p.`profile_visibility`,'public')='public' "
            . 'AND u.`created_at_utc`>=:created_since',
            ['created_since'=>$utcDate],
        )));
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['=', '%', '_'], ['==', '=%', '=_'], $value);
    }

    private static function isMissingPresenceActivityColumn(DatabaseException $failure): bool
    {
        $cause = $failure->getPrevious();
        if (!$cause instanceof PDOException) {
            return false;
        }
        $errorInfo = $cause->errorInfo ?? null;
        $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;
        $message = $cause->getMessage();
        return $driverCode === 1054
            && (str_contains($message, 'activity_type') || str_contains($message, 'activity_id'));
    }

    private static function isMissingPresenceTable(DatabaseException $failure): bool
    {
        $cause = $failure->getPrevious();
        if (!$cause instanceof PDOException) {
            return false;
        }
        $errorInfo = $cause->errorInfo ?? null;
        $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;
        return $driverCode === 1146 && str_contains($cause->getMessage(), 'forwext_user_presence');
    }
}
