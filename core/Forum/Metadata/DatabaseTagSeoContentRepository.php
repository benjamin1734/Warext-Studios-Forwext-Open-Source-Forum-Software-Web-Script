<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Metadata;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserId;
use InvalidArgumentException;

final readonly class DatabaseTagSeoContentRepository
{
    public function __construct(private TransactionalQueryExecutor $database)
    {
    }

    /** @return list<array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string}> */
    public function all(string $search = '', int $limit = 500): array
    {
        if (strlen($search) > 80 || $limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Tag manager search or limit is invalid.');
        }
        $sql = 'SELECT t.`tag_id`,t.`name`,(SELECT COUNT(*) FROM `forwext_thread_tags` tc '
            . 'WHERE tc.`tag_id`=t.`tag_id`) AS thread_count,'
            . 'COALESCE(s.`seo_title`, \'\') AS seo_title,COALESCE(s.`seo_description`, \'\') AS seo_description,'
            . 'COALESCE(s.`intro_text`, \'\') AS intro_text,COALESCE(s.`indexable`,0) AS indexable,s.`updated_at_utc` '
            . 'FROM `forwext_tags` t LEFT JOIN `forwext_tag_seo_content` s ON s.`tag_id`=t.`tag_id` ';
        $parameters = [];
        $search = trim($search);
        if ($search !== '') {
            $sql .= 'WHERE t.`name` LIKE :search '; 
            $parameters['search'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        }
        $sql .= 'ORDER BY t.`name`,t.`tag_id` LIMIT ' . $limit;

        return array_map(self::hydrate(...), $this->database->fetchAll(new CompiledQuery($sql, $parameters)));
    }

    /** @return array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string}|null */
    public function findById(string $tagId): ?array
    {
        self::assertId($tagId);
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT t.`tag_id`,t.`name`,(SELECT COUNT(*) FROM `forwext_thread_tags` tt '
            . 'WHERE tt.`tag_id`=t.`tag_id`) AS thread_count,COALESCE(s.`seo_title`, \'\') AS seo_title,'
            . 'COALESCE(s.`seo_description`, \'\') AS seo_description,COALESCE(s.`intro_text`, \'\') AS intro_text,'
            . 'COALESCE(s.`indexable`,0) AS indexable,s.`updated_at_utc` '
            . 'FROM `forwext_tags` t LEFT JOIN `forwext_tag_seo_content` s ON s.`tag_id`=t.`tag_id` '
            . 'WHERE t.`tag_id`=:tag_id LIMIT 1',
            ['tag_id' => $tagId],
        ));

        return $row === null ? null : self::hydrate($row);
    }

    /** @return array{tag_id:string,name:string,seo_title:string,seo_description:string,intro_text:string,indexable:bool}|null */
    public function seoForName(TagName $tag): ?array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT t.`tag_id`,t.`name`,s.`seo_title`,s.`seo_description`,s.`intro_text`,s.`indexable` '
            . 'FROM `forwext_tags` t INNER JOIN `forwext_tag_seo_content` s ON s.`tag_id`=t.`tag_id` '
            . 'WHERE t.`name`=:name LIMIT 1',
            ['name' => $tag->value()],
        ));
        if ($row === null) {
            return null;
        }
        return [
            'tag_id' => (string) $row['tag_id'],
            'name' => (string) $row['name'],
            'seo_title' => (string) $row['seo_title'],
            'seo_description' => (string) $row['seo_description'],
            'intro_text' => (string) $row['intro_text'],
            'indexable' => TagSeoIndexabilityPolicy::allowsIndexing(
                (bool) $row['indexable'],
                (string) $row['seo_title'],
                (string) $row['seo_description'],
                (string) $row['intro_text'],
            ),
        ];
    }

    public function nameExists(TagName $tag): bool
    {
        return (int) $this->database->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM `forwext_tags` WHERE `name`=:name',
            ['name' => $tag->value()],
        )) > 0;
    }

    public function create(TagName $tag, EntityId $id): string
    {
        MetadataId::assert($id);
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_tags` (`tag_id`,`name`,`created_at_utc`) VALUES (:tag_id,:name,UTC_TIMESTAMP(6))',
            ['tag_id' => $id->value(), 'name' => $tag->value()],
        ));
        return $id->value();
    }

    public function saveContent(string $tagId, string $title, string $description, string $intro, bool $indexable, EntityId $actor): void
    {
        self::assertId($tagId);
        UserId::assert($actor);
        $this->database->execute(new CompiledQuery(
            'INSERT INTO `forwext_tag_seo_content` '
            . '(`tag_id`,`seo_title`,`seo_description`,`intro_text`,`indexable`,`updated_by_user_id`,`updated_at_utc`) '
            . 'VALUES (:tag_id,:title,:description,:intro,:indexable,:actor,UTC_TIMESTAMP(6)) '
            . 'ON DUPLICATE KEY UPDATE `seo_title`=VALUES(`seo_title`),`seo_description`=VALUES(`seo_description`),'
            . '`intro_text`=VALUES(`intro_text`),`indexable`=VALUES(`indexable`),'
            . '`updated_by_user_id`=VALUES(`updated_by_user_id`),`updated_at_utc`=VALUES(`updated_at_utc`)',
            [
                'tag_id' => $tagId,
                'title' => $title,
                'description' => $description,
                'intro' => $intro,
                'indexable' => $indexable,
                'actor' => $actor->value(),
            ],
        ));
    }

    /** @return array{name:string,thread_count:int}|null */
    public function delete(string $tagId): ?array
    {
        self::assertId($tagId);
        $delete = function (TransactionalQueryExecutor $database) use ($tagId): ?array {
            $row = $database->fetchOne(new CompiledQuery(
                'SELECT t.`name`,(SELECT COUNT(*) FROM `forwext_thread_tags` tt '
                . 'WHERE tt.`tag_id`=t.`tag_id`) AS thread_count FROM `forwext_tags` t '
                . 'WHERE t.`tag_id`=:tag_id LIMIT 1 FOR UPDATE',
                ['tag_id' => $tagId],
                true,
            ));
            if ($row === null) {
                return null;
            }
            $database->execute(new CompiledQuery('DELETE FROM `forwext_thread_tags` WHERE `tag_id`=:tag_id', ['tag_id' => $tagId], true));
            $database->execute(new CompiledQuery('DELETE FROM `forwext_tag_seo_content` WHERE `tag_id`=:tag_id', ['tag_id' => $tagId], true));
            $database->execute(new CompiledQuery('DELETE FROM `forwext_tags` WHERE `tag_id`=:tag_id', ['tag_id' => $tagId], true));
            return ['name' => (string) $row['name'], 'thread_count' => max(0, (int) $row['thread_count'])];
        };
        return $this->database->inTransaction() ? $delete($this->database) : $this->database->transaction($delete);
    }

    /** @param array<string,mixed> $row
     * @return array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string}
     */
    private static function hydrate(array $row): array
    {
        return [
            'tag_id' => (string) $row['tag_id'],
            'name' => (string) $row['name'],
            'thread_count' => max(0, (int) ($row['thread_count'] ?? 0)),
            'seo_title' => (string) ($row['seo_title'] ?? ''),
            'seo_description' => (string) ($row['seo_description'] ?? ''),
            'intro_text' => (string) ($row['intro_text'] ?? ''),
            'indexable' => TagSeoIndexabilityPolicy::allowsIndexing(
                (bool) ($row['indexable'] ?? false),
                (string) ($row['seo_title'] ?? ''),
                (string) ($row['seo_description'] ?? ''),
                (string) ($row['intro_text'] ?? ''),
            ),
            'updated_at_utc' => is_string($row['updated_at_utc'] ?? null) ? $row['updated_at_utc'] : null,
        ];
    }

    private static function assertId(string $tagId): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $tagId) !== 1) {
            throw new InvalidArgumentException('Tag identifier is invalid.');
        }
    }

}
