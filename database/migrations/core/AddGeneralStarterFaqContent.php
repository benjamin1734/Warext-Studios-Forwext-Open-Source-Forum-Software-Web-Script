<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Adds the missing general FAQ category content without overwriting edits. */
final readonly class AddGeneralStarterFaqContent implements Migration
{
    /** @var list<array{string, string, string, int}> */
    private const ARTICLES = [
        [
            'topluluk-nasil-calisir',
            'Forwext topluluğu nasıl çalışır?',
            'Forwext; forumlarda bilgi paylaşabileceğin, üyelerle iletişim kurabileceğin ve topluluk alanlarını keşfedebileceğin bir platformdur. Üst menüden ilgilendiğin bölüme git, içerikleri incele ve katkı sunmak için ilgili sayfadaki yönergeleri izle.',
            10,
        ],
        [
            'yardim-ve-destek',
            'Yardım veya destek gerektiğinde ne yapmalıyım?',
            'Önce Yardım ve SSS sayfasında konunu ara. Yanıt bulamazsan destek formundan yeni bir talep oluşturup yaşadığın durumu ve ilgili sayfayı açıklayabilirsin. Hesap parolanı veya doğrulama kodlarını destek talebine ekleme.',
            20,
        ],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261105180000_add_general_starter_faq_content');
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
        $context->execute(new CompiledQuery(
            'INSERT IGNORE INTO forwext_faq_categories '
            . '(category_key,label,description,language,visibility,sort_order,active,created_at_utc,updated_at_utc) '
            . "VALUES ('general','Genel','Forwext topluluğu ve platformun kullanımı hakkında.',"
            . "'tr','public',5,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))",
        ));

        foreach (self::ARTICLES as [$slug, $question, $answer, $order]) {
            $context->execute(new CompiledQuery(
                'INSERT IGNORE INTO forwext_faq_articles '
                . '(article_id,category_key,slug,question,answer,visibility,language,sort_order,seo_title,seo_description,'
                . 'active,created_at_utc,updated_at_utc) '
                . "VALUES (:article_id,'general',:slug,:question,:answer,'public','tr',:sort_order,:seo_title,:seo_description,"
                . '1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                [
                    'article_id' => md5('forwext-faq:' . $slug),
                    'slug' => $slug,
                    'question' => $question,
                    'answer' => $answer,
                    'sort_order' => $order,
                    'seo_title' => $question,
                    'seo_description' => mb_substr($answer, 0, 300, 'UTF-8'),
                ],
            ));
        }
    }

    public function verify(MigrationContext $context): MigrationVerification
    {
        $categoryCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(*) FROM forwext_faq_categories WHERE category_key='general' AND language='tr'",
        ));
        $articleCount = (int) $context->fetchValue(new CompiledQuery(
            "SELECT COUNT(DISTINCT slug) FROM forwext_faq_articles WHERE category_key='general' AND language='tr' "
            . "AND slug IN ('topluluk-nasil-calisir','yardim-ve-destek')",
        ));

        return $categoryCount === 1 && $articleCount === count(self::ARTICLES)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('General FAQ starter content is incomplete.');
    }
}
