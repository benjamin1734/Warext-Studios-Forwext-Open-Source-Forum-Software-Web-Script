<?php

declare(strict_types=1);

namespace Forwext\Core\Presence;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\DatabaseException;
use Forwext\Core\Database\QueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserId;
use PDOException;
use RuntimeException;
use ValueError;

final readonly class DatabasePresenceRepository
{
    private const WRITE_THROTTLE_SECONDS = 60;

    public function __construct(private QueryExecutor $database)
    {
    }

    public function touch(EntityId $userId, DateTimeImmutable $now, ?string $activityType = null, ?string $activityId = null): void
    {
        UserId::assert($userId);
        $allowedActivityTypes = ['home', 'thread', 'listing', 'server', 'forums', 'forum', 'marketplace', 'servers', 'members', 'online-members', 'staff', 'member-profile', 'help', 'groups', 'portfolio', 'giveaways'];
        if ($activityType !== null && !in_array($activityType, $allowedActivityTypes, true)) {
            $activityType = null;
            $activityId = null;
        }
        if (in_array($activityType, ['home', 'forums', 'forum', 'marketplace', 'servers', 'members', 'online-members', 'staff', 'member-profile', 'help', 'groups', 'portfolio', 'giveaways'], true)) {
            $activityId = null;
        } elseif ($activityType === null || $activityId === null
            || preg_match('/^[a-f0-9]{32}$/D', $activityId) !== 1) {
            $activityType = null;
            $activityId = null;
        }
        $now = $now->setTimezone(new DateTimeZone('UTC'));
        $writeBefore = $now->sub(new DateInterval('PT' . self::WRITE_THROTTLE_SECONDS . 'S'));
        $activeSince = $now->sub(new DateInterval('PT300S'));
        $parameters = [
            'user_id' => $userId->value(),
            'last_seen' => self::format($now),
            'updated_at' => self::format($now),
            'write_before' => self::format($writeBefore),
            'write_before_2' => self::format($writeBefore),
            'write_before_active' => self::format($writeBefore),
            'active_since' => self::format($activeSince),
            'activity_type' => $activityType,
            'activity_id' => $activityId,
        ];
        try {
            $this->database->execute(new CompiledQuery(
                'INSERT INTO `forwext_user_presence` '
                . '(`user_id`, `last_seen_at_utc`, `visibility`, `updated_at_utc`, `activity_type`, `activity_id`, `active_seconds`) '
                . "VALUES (:user_id, :last_seen, 'members', :updated_at, :activity_type, :activity_id, 0) "
                . 'ON DUPLICATE KEY UPDATE '
                . '`active_seconds` = `active_seconds` + IF(`last_seen_at_utc` <= :write_before_active AND `last_seen_at_utc` >= :active_since, '
                . 'LEAST(GREATEST(TIMESTAMPDIFF(SECOND,`last_seen_at_utc`,VALUES(`last_seen_at_utc`)),0),300),0), '
                . '`updated_at_utc` = IF(`last_seen_at_utc` <= :write_before, VALUES(`updated_at_utc`), `updated_at_utc`), '
                . '`last_seen_at_utc` = IF(`last_seen_at_utc` <= :write_before_2, VALUES(`last_seen_at_utc`), `last_seen_at_utc`), '
                . '`activity_type` = VALUES(`activity_type`), `activity_id` = VALUES(`activity_id`)',
                $parameters,
            ));
        } catch (DatabaseException $failure) {
            if (self::isMissingActiveDurationColumn($failure)) {
                $this->touchLegacy($parameters, true);
                return;
            }
            if (!self::isMissingActivityColumn($failure)) {
                throw $failure;
            }
            // Keep online status working during a manual file-only update or
            // an interrupted migration. Activity details resume after the
            // additive migration adds both optional columns.
            $this->touchLegacy($parameters, false);
        }
    }

    public function setVisibility(
        EntityId $userId,
        PresenceVisibility $visibility,
        DateTimeImmutable $now,
    ): void {
        UserId::assert($userId);
        $now = $now->setTimezone(new DateTimeZone('UTC'));
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_user_presence` '
            . '(`user_id`, `last_seen_at_utc`, `visibility`, `updated_at_utc`) '
            . 'VALUES (:user_id, :last_seen, :visibility, :updated_at) '
            . 'ON DUPLICATE KEY UPDATE `visibility` = VALUES(`visibility`), '
            . '`updated_at_utc` = VALUES(`updated_at_utc`)',
            [
                'user_id' => $userId->value(),
                'last_seen' => self::format($now),
                'visibility' => $visibility->value,
                'updated_at' => self::format($now),
            ],
        ));
    }

    public function visibility(EntityId $userId): PresenceVisibility
    {
        UserId::assert($userId);
        $value = $this->database->fetchValue(new CompiledQuery(
            'SELECT `visibility` FROM `forwext_user_presence` WHERE `user_id` = :user_id LIMIT 1',
            ['user_id' => $userId->value()],
        ));
        // PDOStatement::fetchColumn() returns false when the query has no row.
        // A new account has no presence record until its first activity, so
        // both absence sentinels must use the same safe default visibility.
        if ($value === null || $value === false) {
            return PresenceVisibility::Members;
        }
        if (!is_string($value)) {
            throw new RuntimeException('Stored presence visibility is invalid.');
        }

        try {
            return PresenceVisibility::from($value);
        } catch (ValueError) {
            // Unknown legacy values must not turn the online page into a 500
            // or accidentally broaden visibility.
            return PresenceVisibility::Hidden;
        }
    }

    /** @return list<OnlineUser> */
    public function online(
        bool $viewerAuthenticated,
        DateTimeImmutable $since,
        int $limit,
        ?EntityId $viewerId = null,
    ): array
    {
        return $this->onlineDirectory($viewerAuthenticated, $since, $limit, $viewerId)->users;
    }

    public function onlineDirectory(
        bool $viewerAuthenticated,
        DateTimeImmutable $since,
        int $limit,
        ?EntityId $viewerId = null,
    ): OnlineDirectoryResult
    {
        if ($limit < 1 || $limit > 100) {
            throw new RuntimeException('Online user limit must be 1..100.');
        }
        if ($viewerId !== null) {
            UserId::assert($viewerId);
            $viewerAuthenticated = true;
        }

        $visibility = $viewerAuthenticated
            ? "`pr`.`visibility` IN ('public','members')"
            : "`pr`.`visibility` = 'public'";
        $parameters = ['since' => self::format($since), 'activity_since' => self::format($since)];
        $query = static function (bool $includeActivity, bool $includeProfileVisibility, bool $includeAvatar) use (
            $parameters,
            $viewerAuthenticated,
            $visibility,
            $limit,
        ): CompiledQuery {
            $activityProjection = $includeActivity
                ? 'CASE WHEN `pr`.`last_seen_at_utc` >= :activity_since THEN '
                    . "CASE `pr`.`activity_type` WHEN 'home' THEN 'Forum ana sayfasını görüntülüyor' "
                    . "WHEN 'thread' THEN 'Bir konuyu inceliyor' "
                    . "WHEN 'listing' THEN 'Bir ürünü inceliyor' "
                    . "WHEN 'server' THEN 'Bir sunucuyu inceliyor' "
                    . "WHEN 'forums' THEN 'Forumları keşfediyor' "
                    . "WHEN 'forum' THEN 'Bir forumu inceliyor' "
                    . "WHEN 'marketplace' THEN 'Marketplace alanını inceliyor' "
                    . "WHEN 'servers' THEN 'Sunucu listesini inceliyor' "
                    . "WHEN 'members' THEN 'Üyeler dizinini inceliyor' "
                    . "WHEN 'online-members' THEN 'Çevrimiçi üyeleri inceliyor' "
                    . "WHEN 'staff' THEN 'Yetkili ekibi inceliyor' "
                    . "WHEN 'member-profile' THEN 'Bir üye profilini inceliyor' "
                    . "WHEN 'help' THEN 'Yardım merkezini inceliyor' "
                    . "WHEN 'groups' THEN 'Topluluk gruplarını inceliyor' "
                    . "WHEN 'portfolio' THEN 'Portfolyoları inceliyor' "
                    . "WHEN 'giveaways' THEN 'Çekilişleri inceliyor' ELSE NULL END "
                    . 'ELSE NULL END AS `activity_label` '
                : 'NULL AS `activity_label` ';
            $queryParameters = $includeActivity
                ? $parameters
                : ['since' => $parameters['since']];
            $avatarProjection = $includeAvatar
                ? '`p`.`avatar_path`'
                : 'NULL';
            $profileVisibility = !$includeProfileVisibility
                ? "'public' = 'public'"
                : ($viewerAuthenticated
                    ? "COALESCE(`p`.`profile_visibility`, 'public') IN ('public','members')"
                    : "COALESCE(`p`.`profile_visibility`, 'public') = 'public'");

            return new CompiledQuery(
                'SELECT `u`.`user_id`, `u`.`username`, `pr`.`last_seen_at_utc`, '
                . $avatarProjection . ' AS `visible_avatar_path`, ' . $activityProjection
                . 'FROM `forwext_user_presence` `pr` '
                . 'INNER JOIN `forwext_users` `u` ON `u`.`user_id` = `pr`.`user_id` '
                . 'LEFT JOIN `forwext_user_profiles` `p` ON `p`.`user_id` = `u`.`user_id` '
                . "WHERE `u`.`status` = 'active' "
                . 'AND ' . $profileVisibility . ' '
                . 'AND `pr`.`last_seen_at_utc` >= :since AND ' . $visibility . ' '
                . 'ORDER BY `pr`.`last_seen_at_utc` DESC, `u`.`username_key` ASC LIMIT ' . $limit,
                $queryParameters,
            );
        };
        $includeActivity = true;
        $includeProfileVisibility = true;
        $includeAvatar = true;
        while (true) {
            try {
                $rows = $this->database->fetchAll($query(
                    $includeActivity,
                    $includeProfileVisibility,
                    $includeAvatar,
                ));
                break;
            } catch (DatabaseException $failure) {
                if (self::isMissingPresenceTable($failure)) {
                    // Presence is optional until its first migration runs.
                    error_log('Forwext online directory table unavailable; reporting presence as unavailable.');
                    return new OnlineDirectoryResult([], false);
                }
                if ($includeActivity && self::isMissingActivityColumn($failure)) {
                    // Older installations can receive files before the additive
                    // activity migration; keep the online directory available.
                    error_log('Forwext online presence activity columns unavailable; using basic online query.');
                    $includeActivity = false;
                    continue;
                }
                $missingProfileColumn = self::missingProfileDirectoryColumn($failure);
                if ($missingProfileColumn === 'profile_visibility' && $includeProfileVisibility) {
                    // Before profile visibility shipped, profiles defaulted to
                    // public. Preserve that default while an update is pending.
                    error_log('Forwext profile visibility column unavailable; using the legacy public default.');
                    $includeProfileVisibility = false;
                    continue;
                }
                if ($missingProfileColumn === 'avatar_path' && $includeAvatar) {
                    // Avatar media is optional; names and online state remain useful.
                    error_log('Forwext profile avatar column unavailable; showing initials.');
                    $includeAvatar = false;
                    continue;
                }
                throw $failure;
            }
        }

        $users = [];
        $invalidRows = 0;
        foreach ($rows as $row) {
            $username = $row['username'] ?? null;
            $lastSeenValue = $row['last_seen_at_utc'] ?? null;
            if (!is_string($username) || $username === '' || !is_string($lastSeenValue)) {
                $invalidRows++;
                continue;
            }
            $lastSeen = self::parsePresenceTimestamp($lastSeenValue);
            if ($lastSeen === null) {
                $invalidRows++;
                continue;
            }
            $activityLabel = $row['activity_label'] ?? null;
            $users[] = new OnlineUser(
                $username,
                $lastSeen,
                is_string($row['visible_avatar_path'] ?? null) && $row['visible_avatar_path'] !== '',
                is_string($activityLabel) && $activityLabel !== '' ? $activityLabel : null,
                is_string($row['user_id'] ?? null) ? $row['user_id'] : null,
            );
        }
        if ($invalidRows > 0) {
            error_log('Forwext online directory skipped ' . $invalidRows . ' invalid presence row(s).');
        }

        return new OnlineDirectoryResult($users, true);
    }

    private static function parsePresenceTimestamp(string $value): ?DateTimeImmutable
    {
        $timezone = new DateTimeZone('UTC');
        foreach (['!Y-m-d H:i:s.u', '!Y-m-d H:i:s'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value, $timezone);
            $errors = DateTimeImmutable::getLastErrors();
            if ($parsed instanceof DateTimeImmutable
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $parsed;
            }
        }

        return null;
    }

    private static function format(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private static function isMissingActivityColumn(DatabaseException $failure): bool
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

    private function touchLegacy(array $parameters, bool $includeActivity): void
    {
        $columns = $includeActivity ? ', `activity_type`, `activity_id`' : '';
        $values = $includeActivity ? ', :activity_type, :activity_id' : '';
        $assignments = $includeActivity ? ', `activity_type`=VALUES(`activity_type`), `activity_id`=VALUES(`activity_id`)' : '';
        $keys = ['user_id','last_seen','updated_at','write_before','write_before_2'];
        if ($includeActivity) {
            $keys[] = 'activity_type';
            $keys[] = 'activity_id';
        }
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_user_presence` (`user_id`,`last_seen_at_utc`,`visibility`,`updated_at_utc`' . $columns . ') '
            . "VALUES (:user_id,:last_seen,'members',:updated_at" . $values . ') '
            . 'ON DUPLICATE KEY UPDATE `updated_at_utc`=IF(`last_seen_at_utc`<=:write_before,VALUES(`updated_at_utc`),`updated_at_utc`), '
            . '`last_seen_at_utc`=IF(`last_seen_at_utc`<=:write_before_2,VALUES(`last_seen_at_utc`),`last_seen_at_utc`)' . $assignments,
            array_intersect_key($parameters, array_flip($keys)),
        ));
    }

    private static function isMissingActiveDurationColumn(DatabaseException $failure): bool
    {
        $cause = $failure->getPrevious();
        if (!$cause instanceof PDOException) {
            return false;
        }
        $errorInfo = $cause->errorInfo ?? null;
        $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;
        return $driverCode === 1054 && str_contains($cause->getMessage(), 'active_seconds');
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

    private static function missingProfileDirectoryColumn(DatabaseException $failure): ?string
    {
        $cause = $failure->getPrevious();
        if (!$cause instanceof PDOException) {
            return null;
        }
        $errorInfo = $cause->errorInfo ?? null;
        $driverCode = is_array($errorInfo) ? (int) ($errorInfo[1] ?? 0) : 0;
        if ($driverCode !== 1054) {
            return null;
        }
        $message = $cause->getMessage();
        foreach (['profile_visibility', 'avatar_path'] as $column) {
            if (str_contains($message, $column)) {
                return $column;
            }
        }
        return null;
    }
}
