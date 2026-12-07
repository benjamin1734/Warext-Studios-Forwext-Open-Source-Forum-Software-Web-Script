<?php

declare(strict_types=1);

namespace Forwext\Core\Staff;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use JsonException;
use RuntimeException;

/** Applies date based community roles and emits immutable weekly/monthly moderation summaries. */
final readonly class CommunityStaffLifecycleService
{
    public function __construct(private TransactionalQueryExecutor $database) {}

    /** @return array{new_members:int,members:int,veterans:int,retired:int,reports:int} */
    public function run(DateTimeImmutable $at): array
    {
        $at = $at->setTimezone(new DateTimeZone('UTC'));
        return $this->database->transaction(function () use ($at): array {
            $date = $at->format('Y-m-d H:i:s.u');
            $newMembers = $this->database->execute(new CompiledQuery(
                "INSERT IGNORE INTO forwext_user_role_assignments(user_id,role_id,assigned_at_utc) "
                . "SELECT a.user_id,member.role_id,:now FROM forwext_user_role_assignments a "
                . "INNER JOIN forwext_roles newbie ON newbie.role_id=a.role_id AND newbie.role_key='new_user' "
                . "INNER JOIN forwext_roles member ON member.role_key='member' "
                . "INNER JOIN forwext_users u ON u.user_id=a.user_id AND u.created_at_utc<=DATE_SUB(:cutoff,INTERVAL 7 DAY) "
                . "WHERE u.status IN ('active','pending_email_verification')",
                ['now'=>$date,'cutoff'=>$date],
            ));
            $this->database->execute(new CompiledQuery(
                "DELETE a FROM forwext_user_role_assignments a INNER JOIN forwext_roles r ON r.role_id=a.role_id "
                . "INNER JOIN forwext_users u ON u.user_id=a.user_id WHERE r.role_key='new_user' "
                . "AND u.created_at_utc<=DATE_SUB(:cutoff,INTERVAL 7 DAY)", ['cutoff'=>$date],
            ));
            $members = $this->database->execute(new CompiledQuery(
                "INSERT IGNORE INTO forwext_user_role_assignments(user_id,role_id,assigned_at_utc) "
                . "SELECT u.user_id,member.role_id,:now FROM forwext_users u INNER JOIN forwext_roles member ON member.role_key='member' "
                . "WHERE u.status='active' AND NOT EXISTS(SELECT 1 FROM forwext_user_role_assignments a "
                . "INNER JOIN forwext_roles r ON r.role_id=a.role_id WHERE a.user_id=u.user_id AND r.role_key IN ('member','new_user'))",
                ['now'=>$date],
            ));
            $veterans = $this->database->execute(new CompiledQuery(
                "INSERT IGNORE INTO forwext_user_role_assignments(user_id,role_id,assigned_at_utc) "
                . "SELECT u.user_id,r.role_id,:now FROM forwext_users u INNER JOIN forwext_roles r ON r.role_key='veteran' "
                . "WHERE u.status='active' AND u.created_at_utc<=DATE_SUB(:cutoff,INTERVAL 5 YEAR)",
                ['now'=>$date,'cutoff'=>$date],
            ));
            $this->database->execute(new CompiledQuery(
                'DELETE retired_assignment FROM forwext_user_role_assignments retired_assignment '
                . 'INNER JOIN forwext_roles retired_role ON retired_role.role_id=retired_assignment.role_id AND retired_role.role_key=\'emekli\' '
                . 'INNER JOIN forwext_user_role_assignments active_assignment '
                . 'ON active_assignment.user_id=retired_assignment.user_id '
                . 'INNER JOIN forwext_roles active_role ON active_role.role_id=active_assignment.role_id AND active_role.kind=\'staff\'',
            ));
            $retired = $this->assignEligibleRetirees($date);
            $reports = $this->createClosedReports($at, 'weekly');
            $reports += $this->createClosedReports($at, 'monthly');
            return ['new_members'=>$newMembers,'members'=>$members,'veterans'=>$veterans,'retired'=>$retired,'reports'=>$reports];
        });
    }

    /** Assign Emekli after six months of non-overlapping service and reaching Super rank. */
    private function assignEligibleRetirees(string $date): int
    {
        $rows = $this->database->fetchAll(new CompiledQuery(
            "SELECT user_id,role_key,started_at_utc,ended_at_utc FROM forwext_staff_role_history "
            . "WHERE team_key IN ('moderation','support','writing') AND ended_at_utc IS NOT NULL "
            . "AND NOT EXISTS (SELECT 1 FROM forwext_user_role_assignments active_assignment "
            . "INNER JOIN forwext_roles active_role ON active_role.role_id=active_assignment.role_id AND active_role.kind='staff' "
            . 'WHERE active_assignment.user_id=forwext_staff_role_history.user_id) '
            . 'ORDER BY user_id,started_at_utc,ended_at_utc',
        ));

        /** @var array<string,list<array{0:int,1:int}>> $intervals */
        $intervals = [];
        /** @var array<string,bool> $reachedSuper */
        $reachedSuper = [];
        foreach ($rows as $row) {
            $userId = (string) ($row['user_id'] ?? '');
            $roleKey = (string) ($row['role_key'] ?? '');
            $startedAt = $row['started_at_utc'] ?? null;
            $endedAt = $row['ended_at_utc'] ?? null;
            if (preg_match('/^[a-f0-9]{32}$/D', $userId) !== 1
                || !is_string($startedAt) || !is_string($endedAt)) {
                continue;
            }
            try {
                $start = new DateTimeImmutable($startedAt, new DateTimeZone('UTC'));
                $end = new DateTimeImmutable($endedAt, new DateTimeZone('UTC'));
            } catch (\Throwable) {
                continue;
            }
            $from = $start->getTimestamp();
            $to = $end->getTimestamp();
            if ($to <= $from) {
                continue;
            }
            $intervals[$userId][] = [$from, $to];
            if (preg_match('/^(?:moderator|support|writer)_(?:super|senior|inspector|chief)$/D', $roleKey) === 1) {
                $reachedSuper[$userId] = true;
            }
        }

        $eligible = [];
        foreach ($intervals as $userId => $periods) {
            if (!isset($reachedSuper[$userId])) {
                continue;
            }
            usort($periods, static fn(array $left, array $right): int => $left[0] <=> $right[0]);
            $serviceSeconds = 0;
            $windowStart = null;
            $windowEnd = null;
            foreach ($periods as [$start, $end]) {
                if ($windowStart === null) {
                    $windowStart = $start;
                    $windowEnd = $end;
                    continue;
                }
                if ($start <= $windowEnd) {
                    $windowEnd = max($windowEnd, $end);
                    continue;
                }
                $serviceSeconds += $windowEnd - $windowStart;
                $windowStart = $start;
                $windowEnd = $end;
            }
            if ($windowStart !== null && $windowEnd !== null) {
                $serviceSeconds += $windowEnd - $windowStart;
            }
            if ($serviceSeconds >= 15552000) {
                $eligible[] = $userId;
            }
        }

        if ($eligible === []) {
            return 0;
        }
        $retiredRole = $this->database->fetchOne(new CompiledQuery(
            "SELECT role_id FROM forwext_roles WHERE role_key='emekli' LIMIT 1",
        ));
        if ($retiredRole === null) {
            return 0;
        }

        $assigned = 0;
        foreach (array_chunk($eligible, 100) as $chunkIndex => $userIds) {
            $values = [];
            $parameters = ['role_id' => (string) $retiredRole['role_id'], 'assigned_at' => $date];
            foreach ($userIds as $index => $userId) {
                $parameter = 'user_' . $chunkIndex . '_' . $index;
                $values[] = '(:' . $parameter . ',:role_id,:assigned_at)';
                $parameters[$parameter] = $userId;
            }
            $assigned += $this->database->execute(new CompiledQuery(
                'INSERT IGNORE INTO forwext_user_role_assignments(user_id,role_id,assigned_at_utc) VALUES '
                . implode(',', $values),
                $parameters,
            ));
        }
        return $assigned;
    }

    /** Fill every closed period since the first moderation event, including periods missed by an offline worker. */
    private function createClosedReports(DateTimeImmutable $at, string $period): int
    {
        $firstEvent = $this->database->fetchOne(new CompiledQuery(
            "SELECT MIN(occurred_at_utc) AS first_event FROM forwext_core_audit_events WHERE scope='moderation'",
        ));
        $firstEventAt = $firstEvent['first_event'] ?? null;
        if (!is_string($firstEventAt) || $firstEventAt === '') {
            return 0;
        }

        $first = new DateTimeImmutable($firstEventAt, new DateTimeZone('UTC'));
        if ($period === 'weekly') {
            $cursor = $this->weekStart($first);
            $current = $this->weekStart($at);
            $step = '+7 days';
        } else {
            $cursor = $first->modify('first day of this month')->setTime(0, 0);
            $current = $at->modify('first day of this month')->setTime(0, 0);
            $step = '+1 month';
        }

        $created = 0;
        while ($cursor < $current) {
            $created += $this->createReport($period, $cursor, $at);
            $cursor = $cursor->modify($step);
        }
        return $created;
    }

    private function createReport(string $period, DateTimeImmutable $start, DateTimeImmutable $at): int
    {
        $end = $period === 'weekly' ? $start->modify('+7 days') : $start->modify('+1 month');
        if ($at < $end) { return 0; }
        $from = $start->format('Y-m-d');
        $to = $end->format('Y-m-d');
        $rows = $this->database->fetchAll(new CompiledQuery(
            "SELECT action,COUNT(*) event_count,COUNT(DISTINCT actor_user_id) actor_count "
            . "FROM forwext_core_audit_events WHERE scope='moderation' AND occurred_at_utc>=:from "
            . "AND occurred_at_utc<:to GROUP BY action ORDER BY action",
            ['from'=>$start->format('Y-m-d H:i:s.u'),'to'=>$end->format('Y-m-d H:i:s.u')],
        ));
        $total = array_sum(array_map(static fn(array $row): int => (int)($row['event_count'] ?? 0), $rows));
        try { $payload = json_encode(['event_total'=>$total,'distinct_actions'=>$rows,'generated_at_utc'=>$at->format(DATE_ATOM)], JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); }
        catch (JsonException $exception) { throw new RuntimeException('Staff audit report could not be encoded.', previous:$exception); }
        return $this->database->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_staff_audit_reports(report_id,period_key,period_start_utc,period_end_utc,payload_json,created_at_utc) '
            . 'VALUES(:id,:period,:start,:end,:payload,:created)',
            ['id'=>bin2hex(random_bytes(16)),'period'=>$period,'start'=>$from,'end'=>$to,'payload'=>$payload,'created'=>$at->format('Y-m-d H:i:s.u')],
        ));
    }

    private function weekStart(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->modify('monday this week')->setTime(0,0);
    }
}
