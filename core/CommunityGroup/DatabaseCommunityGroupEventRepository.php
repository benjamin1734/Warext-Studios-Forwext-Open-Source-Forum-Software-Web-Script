<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserId;
use InvalidArgumentException;
use RuntimeException;

final readonly class DatabaseCommunityGroupEventRepository implements CommunityGroupEventRepository
{
    public function __construct(private TransactionalQueryExecutor $database)
    {
    }

    public function upcoming(EntityId $groupId, int $limit = 8): array
    {
        if ($limit < 1 || $limit > 50) {
            throw new InvalidArgumentException('Community group event limit is invalid.');
        }
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT e.event_id,e.group_id,e.creator_user_id,e.title,e.description,e.location,e.starts_at_utc,'
            . 'e.ends_at_utc,e.state,e.created_at_utc,e.updated_at_utc,'
            . "SUM(CASE WHEN r.response_key='attending' THEN 1 ELSE 0 END) AS attending_count,"
            . "SUM(CASE WHEN r.response_key='interested' THEN 1 ELSE 0 END) AS interested_count "
            . 'FROM forwext_group_events e LEFT JOIN forwext_group_event_responses r ON r.event_id=e.event_id '
            . "WHERE e.group_id=:group_id AND e.state='scheduled' AND e.starts_at_utc>=UTC_TIMESTAMP(6) "
            . 'GROUP BY e.event_id,e.group_id,e.creator_user_id,e.title,e.description,e.location,e.starts_at_utc,'
            . 'e.ends_at_utc,e.state,e.created_at_utc,e.updated_at_utc '
            . 'ORDER BY e.starts_at_utc ASC,e.event_id ASC LIMIT ' . $limit,
            ['group_id'=>$groupId->value()],
        ));
        return array_map(self::hydrate(...), $rows);
    }

    public function create(
        EntityId $groupId,
        EntityId $creatorUserId,
        string $title,
        string $description,
        string $location,
        DateTimeImmutable $startsAt,
        ?DateTimeImmutable $endsAt,
        DateTimeImmutable $now,
    ): EntityId {
        UserId::assert($creatorUserId);
        $eventId = EntityId::fromString(bin2hex(random_bytes(16)));
        $this->database->transaction(function (TransactionalQueryExecutor $database) use (
            $eventId,$groupId,$creatorUserId,$title,$description,$location,$startsAt,$endsAt,$now,
        ): void {
            $group = $database->fetchOne(new CompiledQuery(
                "SELECT state FROM forwext_groups WHERE group_id=:group_id FOR UPDATE",
                ['group_id'=>$groupId->value()],
            ));
            if ($group === null || (string) $group['state'] !== 'active') {
                throw new InvalidArgumentException('Community group is unavailable.');
            }
            $database->execute(new CompiledQuery(
                'INSERT INTO forwext_group_events '
                . '(event_id,group_id,creator_user_id,title,description,location,starts_at_utc,ends_at_utc,state,created_at_utc,updated_at_utc) '
                . "VALUES (:event_id,:group_id,:creator,:title,:description,:location,:starts_at,:ends_at,'scheduled',:created_at,:updated_at)",
                [
                    'event_id'=>$eventId->value(),'group_id'=>$groupId->value(),'creator'=>$creatorUserId->value(),
                    'title'=>$title,'description'=>$description,'location'=>$location,
                    'starts_at'=>self::format($startsAt),'ends_at'=>$endsAt === null ? null : self::format($endsAt),
                    'created_at'=>self::format($now),'updated_at'=>self::format($now),
                ],
                true,
            ));
        });
        return $eventId;
    }

    public function cancel(EntityId $groupId, EntityId $eventId, DateTimeImmutable $now): void
    {
        $changed = $this->database->execute(new CompiledQuery(
            "UPDATE forwext_group_events SET state='cancelled',updated_at_utc=:now "
            . "WHERE group_id=:group_id AND event_id=:event_id AND state='scheduled'",
            ['now'=>self::format($now),'group_id'=>$groupId->value(),'event_id'=>$eventId->value()],
            true,
        ));
        if ($changed !== 1) {
            throw new InvalidArgumentException('Community group event is no longer available.');
        }
    }

    public function respond(
        EntityId $groupId,
        EntityId $eventId,
        EntityId $userId,
        string $response,
        DateTimeImmutable $now,
    ): void {
        UserId::assert($userId);
        if (!in_array($response, ['attending','interested'], true)) {
            throw new InvalidArgumentException('Community group event response is invalid.');
        }
        $this->database->transaction(function (TransactionalQueryExecutor $database) use (
            $groupId,$eventId,$userId,$response,$now,
        ): void {
            $access = $database->fetchOne(new CompiledQuery(
                "SELECT e.event_id FROM forwext_group_events e INNER JOIN forwext_group_members m "
                . "ON m.group_id=e.group_id AND m.user_id=:user_id AND m.state='active' "
                . "WHERE e.group_id=:group_id AND e.event_id=:event_id AND e.state='scheduled' "
                . 'AND e.starts_at_utc>=UTC_TIMESTAMP(6) FOR UPDATE',
                ['user_id'=>$userId->value(),'group_id'=>$groupId->value(),'event_id'=>$eventId->value()],
            ));
            if ($access === null) {
                throw new InvalidArgumentException('Active group membership and an upcoming event are required.');
            }
            $database->execute(new CompiledQuery(
                'INSERT INTO forwext_group_event_responses (event_id,user_id,response_key,updated_at_utc) '
                . 'VALUES (:event_id,:user_id,:response,:updated_at) '
                . 'ON DUPLICATE KEY UPDATE response_key=VALUES(response_key),updated_at_utc=VALUES(updated_at_utc)',
                ['event_id'=>$eventId->value(),'user_id'=>$userId->value(),'response'=>$response,'updated_at'=>self::format($now)],
                true,
            ));
        });
    }

    public function response(EntityId $eventId, EntityId $userId): ?string
    {
        UserId::assert($userId);
        $value = $this->database->fetchValue(new CompiledQuery(
            'SELECT response_key FROM forwext_group_event_responses WHERE event_id=:event_id AND user_id=:user_id LIMIT 1',
            ['event_id'=>$eventId->value(),'user_id'=>$userId->value()],
        ));
        return is_string($value) ? $value : null;
    }

    private static function hydrate(array $row): CommunityGroupEvent
    {
        return new CommunityGroupEvent(
            EntityId::fromString((string) $row['event_id']),
            EntityId::fromString((string) $row['group_id']),
            UserId::fromStored((string) $row['creator_user_id']),
            (string) $row['title'],(string) $row['description'],(string) $row['location'],
            self::parse((string) $row['starts_at_utc']),
            $row['ends_at_utc'] === null ? null : self::parse((string) $row['ends_at_utc']),
            (int) $row['attending_count'],(int) $row['interested_count'],(string) $row['state'],
        );
    }

    private static function format(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private static function parse(string $value): DateTimeImmutable
    {
        foreach (['!Y-m-d H:i:s.u','!Y-m-d H:i:s'] as $format) {
            $time = DateTimeImmutable::createFromFormat($format,$value,new DateTimeZone('UTC'));
            if ($time instanceof DateTimeImmutable) { return $time; }
        }
        throw new RuntimeException('Stored community group event timestamp is invalid.');
    }
}
