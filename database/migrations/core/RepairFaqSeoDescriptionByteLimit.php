<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;
use RuntimeException;

/** Repairs FAQ descriptions that exceed the domain model's byte limit. */
final readonly class RepairFaqSeoDescriptionByteLimit implements Migration
{
    public function id(): MigrationId
    {
        return MigrationId::fromString('20261103181000_repair_faq_seo_description_byte_limit');
    }

    public function owner(): MigrationOwner
    {
        return MigrationOwner::core();
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function isTransactional(): bool
    {
        return true;
    }

    public function up(MigrationContext $context): void
    {
        $rows = $context->fetchAll(new CompiledQuery(
            'SELECT article_id,seo_description FROM forwext_faq_articles '
            . 'WHERE seo_description IS NOT NULL AND OCTET_LENGTH(seo_description)>320',
        ));

        foreach ($rows as $row) {
            $articleId = $row['article_id'] ?? null;
            $description = $row['seo_description'] ?? null;
            if (!is_string($articleId) || !is_string($description)) {
                throw new RuntimeException('FAQ SEO description repair encountered an invalid row.');
            }

            $repaired = mb_strcut($description, 0, 320, 'UTF-8');
            if ($repaired === '' || strlen($repaired) > 320) {
                throw new RuntimeException('FAQ SEO description could not be repaired safely.');
            }

            $context->execute(new CompiledQuery(
                'UPDATE forwext_faq_articles SET seo_description=:seo_description '
                . 'WHERE article_id=:article_id AND seo_description=:previous_description',
                [
                    'seo_description' => $repaired,
                    'article_id' => $articleId,
                    'previous_description' => $description,
                ],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $remaining = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM forwext_faq_articles '
            . 'WHERE seo_description IS NOT NULL AND OCTET_LENGTH(seo_description)>320',
        ));

        return $remaining === 0
            ? MigrationVerification::passed()
            : MigrationVerification::failed('FAQ SEO descriptions still exceed the 320-byte domain limit.');
    }
}
