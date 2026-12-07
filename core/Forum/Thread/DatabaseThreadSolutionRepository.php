<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Thread;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use InvalidArgumentException;

final readonly class DatabaseThreadSolutionRepository implements ThreadSolutionRepository
{
    public function __construct(private TransactionalQueryExecutor $database)
    {
    }

    public function findForThread(EntityId $threadId): ?ThreadSolution
    {
        return $this->hydrate($this->database->fetchOne(new CompiledQuery(
            'SELECT s.thread_id,s.post_id,s.marked_by_user_id,s.marked_at_utc,p.position AS post_position '
            . 'FROM forwext_thread_solutions s '
            . 'INNER JOIN forwext_posts p ON p.post_id=s.post_id AND p.thread_id=s.thread_id '
            . 'WHERE s.thread_id=:thread_id AND p.position>1 AND p.deleted=0 '
            . "AND p.moderation_state='visible'",
            ['thread_id' => $threadId->value()],
        )));
    }

    public function mark(EntityId $threadId, EntityId $postId, EntityId $actorId, DateTimeImmutable $at): ThreadSolution
    {
        $at = $at->setTimezone(new DateTimeZone('UTC'));
        return $this->database->transaction(function (TransactionalQueryExecutor $database) use (
            $threadId,
            $postId,
            $actorId,
            $at,
        ): ThreadSolution {
            $post = $database->fetchOne(new CompiledQuery(
                'SELECT post_id,position FROM forwext_posts WHERE post_id=:post_id AND thread_id=:thread_id '
                . 'AND position>1 AND deleted=0 AND moderation_state=\'visible\' FOR UPDATE',
                ['post_id' => $postId->value(), 'thread_id' => $threadId->value()],
            ));
            if ($post === null) {
                throw new ThreadSolutionException('Only a visible reply in this thread can be marked as its solution.');
            }

            $formatted = $at->format('Y-m-d H:i:s.u');
            $database->execute(new CompiledQuery(
                'INSERT INTO forwext_thread_solutions '
                . '(thread_id,post_id,marked_by_user_id,marked_at_utc,updated_at_utc) '
                . 'VALUES (:thread_id,:post_id,:actor_id,:marked_at,:updated_at) '
                . 'ON DUPLICATE KEY UPDATE post_id=VALUES(post_id),marked_by_user_id=VALUES(marked_by_user_id),'
                . 'marked_at_utc=VALUES(marked_at_utc),updated_at_utc=VALUES(updated_at_utc)',
                [
                    'thread_id' => $threadId->value(),
                    'post_id' => $postId->value(),
                    'actor_id' => $actorId->value(),
                    'marked_at' => $formatted,
                    'updated_at' => $formatted,
                ],
            ));

            return new ThreadSolution($threadId, $postId, $actorId, (int) $post['position'], $at);
        });
    }

    public function remove(EntityId $threadId): void
    {
        $this->database->execute(new CompiledQuery(
            'DELETE FROM forwext_thread_solutions WHERE thread_id=:thread_id',
            ['thread_id' => $threadId->value()],
        ));
    }

    /** @param array<string,mixed>|null $row */
    private function hydrate(?array $row): ?ThreadSolution
    {
        if ($row === null) {
            return null;
        }
        $threadId = $row['thread_id'] ?? null;
        $postId = $row['post_id'] ?? null;
        $actorId = $row['marked_by_user_id'] ?? null;
        $markedAt = $row['marked_at_utc'] ?? null;
        $position = $row['post_position'] ?? null;
        if (!is_string($threadId) || !is_string($postId) || !is_string($actorId)
            || !is_string($markedAt) || !is_numeric($position)) {
            throw new InvalidArgumentException('Thread solution row is incomplete.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $markedAt, new DateTimeZone('UTC'));
        if ($date === false) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $markedAt, new DateTimeZone('UTC'));
        }
        if ($date === false) {
            throw new InvalidArgumentException('Thread solution timestamp is invalid.');
        }
        return new ThreadSolution(
            EntityId::fromString($threadId),
            EntityId::fromString($postId),
            EntityId::fromString($actorId),
            (int) $position,
            $date,
        );
    }
}
