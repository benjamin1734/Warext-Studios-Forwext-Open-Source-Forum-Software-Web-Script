<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserId;

final readonly class DatabaseCommunityGroupDiscussionRepository implements CommunityGroupDiscussionRepository
{
    public function __construct(private TransactionalQueryExecutor $database) {}

    public function recent(EntityId $groupId, int $limit = 12): array
    {
        $rows = $this->database->fetchAll(new CompiledQuery(
            'SELECT d.discussion_id,d.group_id,d.author_user_id,u.username author_username,d.title,d.body,d.is_pinned,d.created_at_utc,d.updated_at_utc,'
            . 'COUNT(r.reply_id) reply_count,MAX(r.created_at_utc) last_reply_at '
            . 'FROM forwext_group_discussions d INNER JOIN forwext_users u ON u.user_id=d.author_user_id '
            . 'LEFT JOIN forwext_group_discussion_replies r ON r.discussion_id=d.discussion_id '
            . 'WHERE d.group_id=:group_id GROUP BY d.discussion_id,d.group_id,d.author_user_id,u.username,d.title,d.body,d.is_pinned,d.created_at_utc,d.updated_at_utc '
            . 'ORDER BY d.is_pinned DESC,d.updated_at_utc DESC LIMIT ' . max(1, min(30, $limit)),
            ['group_id'=>$groupId->value()],
        ));
        $items=[];
        foreach ($rows as $row) {
            $last = $row['last_reply_at'] === null ? null : $this->database->fetchOne(new CompiledQuery(
                'SELECT r.body,u.username FROM forwext_group_discussion_replies r INNER JOIN forwext_users u ON u.user_id=r.author_user_id '
                . 'WHERE r.discussion_id=:discussion AND r.created_at_utc=:created ORDER BY r.reply_id DESC LIMIT 1',
                ['discussion'=>(string)$row['discussion_id'],'created'=>(string)$row['last_reply_at']],
            ));
            $items[]=new CommunityGroupDiscussion(
                EntityId::fromString((string)$row['discussion_id']),EntityId::fromString((string)$row['group_id']),
                UserId::fromStored((string)$row['author_user_id']),(string)$row['author_username'],(string)$row['title'],(string)$row['body'],
                (bool)$row['is_pinned'],(int)$row['reply_count'],is_array($last)?(string)$last['body']:null,
                is_array($last)?(string)$last['username']:null,self::parse((string)$row['created_at_utc']),self::parse((string)$row['updated_at_utc']),
            );
        }
        return $items;
    }

    public function create(EntityId $groupId, EntityId $author, string $title, string $body, DateTimeImmutable $now): EntityId
    {
        UserId::assert($author);
        $id=EntityId::fromString(bin2hex(random_bytes(16)));
        $now=self::format($now);
        $this->database->transaction(function(TransactionalQueryExecutor $db) use($groupId,$author,$title,$body,$now,$id):void {
            $access=$db->fetchOne(new CompiledQuery("SELECT m.user_id FROM forwext_group_members m INNER JOIN forwext_groups g ON g.group_id=m.group_id WHERE m.group_id=:group_id AND m.user_id=:user_id AND m.state='active' AND g.state='active' FOR UPDATE",['group_id'=>$groupId->value(),'user_id'=>$author->value()]));
            if ($access===null) throw new InvalidArgumentException('Active group membership is required.');
            $db->execute(new CompiledQuery('INSERT INTO forwext_group_discussions (discussion_id,group_id,author_user_id,title,body,is_pinned,created_at_utc,updated_at_utc) VALUES (:id,:group_id,:author,:title,:body,0,:now,:now)',[
                'id'=>$id->value(),'group_id'=>$groupId->value(),'author'=>$author->value(),'title'=>$title,'body'=>$body,'now'=>$now,
            ],true));
        });
        return $id;
    }

    public function reply(EntityId $groupId, EntityId $discussionId, EntityId $author, string $body, DateTimeImmutable $now): void
    {
        UserId::assert($author);
        $this->database->transaction(function(TransactionalQueryExecutor $db) use($groupId,$discussionId,$author,$body,$now):void {
            $access=$db->fetchOne(new CompiledQuery("SELECT d.discussion_id FROM forwext_group_discussions d INNER JOIN forwext_group_members m ON m.group_id=d.group_id AND m.user_id=:user_id AND m.state='active' WHERE d.group_id=:group_id AND d.discussion_id=:discussion_id FOR UPDATE",['user_id'=>$author->value(),'group_id'=>$groupId->value(),'discussion_id'=>$discussionId->value()]));
            if($access===null) throw new InvalidArgumentException('Active membership and an available discussion are required.');
            $db->execute(new CompiledQuery('INSERT INTO forwext_group_discussion_replies (reply_id,discussion_id,author_user_id,body,created_at_utc) VALUES (:id,:discussion,:author,:body,:now)',[
                'id'=>bin2hex(random_bytes(16)),'discussion'=>$discussionId->value(),'author'=>$author->value(),'body'=>$body,'now'=>self::format($now),
            ],true));
            $db->execute(new CompiledQuery('UPDATE forwext_group_discussions SET updated_at_utc=:now WHERE discussion_id=:discussion',['now'=>self::format($now),'discussion'=>$discussionId->value()],true));
        });
    }

    public function setPinned(EntityId $groupId, EntityId $discussionId, bool $pinned, DateTimeImmutable $now): void
    {
        $this->database->transaction(function(TransactionalQueryExecutor $db) use($groupId,$discussionId,$pinned,$now):void {
            $row=$db->fetchOne(new CompiledQuery('SELECT discussion_id FROM forwext_group_discussions WHERE group_id=:group_id AND discussion_id=:discussion_id FOR UPDATE',
                ['group_id'=>$groupId->value(),'discussion_id'=>$discussionId->value()]));
            if($row===null)throw new InvalidArgumentException('Group discussion is unavailable.');
            $db->execute(new CompiledQuery(
                'UPDATE forwext_group_discussions SET is_pinned=:pinned,updated_at_utc=:now WHERE group_id=:group_id AND discussion_id=:discussion_id',
                ['pinned'=>$pinned?1:0,'now'=>self::format($now),'group_id'=>$groupId->value(),'discussion_id'=>$discussionId->value()],true,
            ));
        });
    }

    private static function format(DateTimeImmutable $v):string{return $v->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');}
    private static function parse(string $v):DateTimeImmutable{return new DateTimeImmutable($v,new DateTimeZone('UTC'));}
}
