<?php

declare(strict_types=1);

namespace Forwext\Database\Migrations\Core;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Migration\Migration;
use Forwext\Core\Migration\MigrationContext;
use Forwext\Core\Migration\MigrationId;
use Forwext\Core\Migration\MigrationOwner;
use Forwext\Core\Migration\MigrationVerification;

/** Restores missing built-in Turkish FAQ records without replacing edited content. */
final readonly class RepairStarterFaqContent implements Migration
{
    /** @var list<array{string, string, string, string, int}> */
    private const ARTICLES = [
        ['account', 'hesap-olusturma-ve-giris', 'Nasıl hesap oluşturur ve giriş yaparım?', 'Kayıt ol sayfasındaki formu doldurup hesabını oluştur. E-posta doğrulaması istenirse gelen bağlantıyı kullan. Daha sonra Giriş yap sayfasında kullanıcı adın veya e-posta adresinle oturum açabilirsin. Parolanı unuttuysan giriş ekranındaki parola yenileme bağlantısını izle.', 10],
        ['account', 'profil-bilgilerini-duzenleme', 'Profil bilgilerimi ve görünürlüğümü nereden düzenlerim?', 'Oturum açtıktan sonra hesap menüsünden Hesap merkezi ve profil ayarlarına git. Burada profil bilgilerini, avatarını ve diğer kişisel alanları güncelleyebilirsin. Görünürlük seçenekleri, her alanın kimler tarafından görülebileceğini belirler; kaydetmeden önce seçimini kontrol et.', 20],
        ['forums', 'yeni-konu-acma', 'Forumda nasıl yeni konu açarım?', 'Önce konunun uygun olduğu forumu aç. Yetkin varsa Yeni konu veya Konu oluştur düğmesiyle başlık ve mesajını yazıp gönder. Uygun forumu seçmek, doğru üyelerin konunu bulmasına yardımcı olur. Düğme görünmüyorsa o forumda konu açma iznin olmayabilir.', 10],
        ['forums', 'konuya-yanit-verme-ve-arama', 'Bir konuya nasıl yanıt verir veya içerik ararım?', 'Konu sayfasındaki Yanıtla alanını kullanarak mesajını gönder. İçerik bulmak için üst menüdeki Ara bağlantısını aç; arama sonuçlarında konu, üye ve diğer içerik türlerini filtreleyebilirsin. Mesaj göndermeden önce seçili forum ve konu başlığını kontrol et.', 20],
        ['marketplace', 'marketplace-ilani-verme', 'Marketplace’te nasıl ilan oluştururum?', 'Oturum açıp Marketplace sayfasındaki İlan ver seçeneğini kullan. Kategori, başlık, açıklama ve fiyat alanlarını eksiksiz doldur; varsa teslimat ve iade koşullarını açıkça belirt. İlanı yayımlamadan önce bilgileri gözden geçir. İlan oluşturma seçeneği görünmüyorsa hesabının gerekli izni olmayabilir.', 10],
        ['marketplace', 'alisveris-oncesi-kontrol', 'Bir ilanla ilgilenirken nelere dikkat etmeliyim?', 'İlan açıklamasını, satıcı profilini ve varsa değerlendirmeleri dikkatle incele. Ödeme veya teslimat adımında gösterilen koşulları okuyup yalnızca platformun sunduğu resmi akışları kullan. Bir sorunla karşılaşırsan konuşma veya destek ekranından durumu bildir; parola ve doğrulama kodlarını kimseyle paylaşma.', 20],
        ['servers', 'minecraft-sunucusu-ekleme', 'Minecraft sunucumu nasıl dizine eklerim?', 'Sunucular sayfasında sunucu ekleme akışını açıp adres, oyun sürümü, açıklama ve ilgili etiketleri gir. Adresin doğru ve sunucunun erişilebilir olduğundan emin ol. İnceleme veya onay gerekiyorsa durumunu sunucu yönetim alanından takip edebilirsin.', 10],
        ['safety', 'icerik-ve-uye-raporlama', 'Kurallara aykırı bir içeriği nasıl bildiririm?', 'İlgili konu veya mesajdaki Raporla seçeneğini kullanıp kısa ve somut bir açıklama ekle. Bildirimi herkese açık bir konuda tartışmak yerine moderasyon ekibine ilet. Acil olmayan konularda yanıtı beklerken aynı içeriği tekrar tekrar raporlamana gerek yok.', 10],
    ];

    public function id(): MigrationId
    {
        return MigrationId::fromString('20261105120000_repair_starter_faq_content');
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
        $categories = [
            ['account', 'Hesap ve profil', 'Üyelik, giriş ve profil ayarları.', 10],
            ['forums', 'Forum kullanımı', 'Konu açma, yanıtlama ve içerik keşfi.', 20],
            ['marketplace', 'Marketplace', 'İlan oluşturma ve güvenli alışveriş.', 30],
            ['servers', 'Minecraft sunucuları', 'Sunucu keşfetme ve sunucu ekleme.', 40],
            ['safety', 'Güvenlik ve topluluk', 'Raporlama, gizlilik ve topluluk kuralları.', 50],
        ];

        foreach ($categories as [$key, $label, $description, $order]) {
            $context->execute(new CompiledQuery(
                'INSERT IGNORE INTO forwext_faq_categories '
                . '(category_key,label,description,language,visibility,sort_order,active,created_at_utc,updated_at_utc) '
                . "VALUES (:key,:label,:description,'tr','public',:sort_order,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))",
                ['key' => $key, 'label' => $label, 'description' => $description, 'sort_order' => $order],
            ));
        }

        foreach (self::ARTICLES as [$category, $slug, $question, $answer, $order]) {
            $context->execute(new CompiledQuery(
                'INSERT IGNORE INTO forwext_faq_articles '
                . '(article_id,category_key,slug,question,answer,visibility,language,sort_order,seo_title,seo_description,'
                . 'active,created_at_utc,updated_at_utc) '
                . "VALUES (:article_id,:category_key,:slug,:question,:answer,'public','tr',:sort_order,:seo_title,:seo_description,"
                . '1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                [
                    'article_id' => md5('forwext-faq:' . $slug),
                    'category_key' => $category,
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
        $tableCount = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
            . "AND TABLE_NAME='forwext_faq_articles'",
        ));
        if ($tableCount !== 1) {
            return MigrationVerification::failed('FAQ article storage is unavailable.');
        }

        $expectedSlugs = array_map(static fn (array $article): string => $article[1], self::ARTICLES);
        $parameters = ['language' => 'tr'];
        $placeholders = [];
        foreach ($expectedSlugs as $index => $slug) {
            $parameter = 'slug_' . $index;
            $placeholders[] = ':' . $parameter;
            $parameters[$parameter] = $slug;
        }
        $count = (int) $context->fetchValue(new CompiledQuery(
            'SELECT COUNT(DISTINCT slug) FROM forwext_faq_articles WHERE language=:language AND slug IN ('
            . implode(',', $placeholders) . ')',
            $parameters,
        ));

        return $count === count(self::ARTICLES)
            ? MigrationVerification::passed()
            : MigrationVerification::failed('One or more built-in Turkish FAQ articles are missing.');
    }
}
