<?php

declare(strict_types=1);

namespace Forwext\App\Web\Faq;

use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\Core\Faq\FaqArticle;
use Forwext\Core\Faq\FaqArticleView;
use Forwext\Core\Faq\FaqCategory;
use Forwext\Core\Faq\FaqVisibility;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Routing\BasePath;

final class FaqHtml
{
    /**
     * @param list<FaqCategory> $categories
     * @param array<string,list<FaqArticle>> $articles
     */
    public static function index(
        array $categories,
        array $articles,
        BasePath $basePath,
        ?string $language,
        bool $authenticated,
        ?string $query = null,
        string $indexPath = '/faq',
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $query = $query === null ? null : trim($query);
        if ($query !== null && $query !== '') {
            foreach ($categories as $category) {
                $articles[$category->key] = array_values(array_filter(
                    $articles[$category->key] ?? [],
                    static function (FaqArticle $article) use ($query, $category): bool {
                        $haystack = mb_strtolower($article->question . ' ' . $article->answer . ' ' . $category->label . ' ' . implode(' ', $article->tags));
                        return mb_strpos($haystack, mb_strtolower($query)) !== false;
                    },
                ));
            }
            $categories = array_values(array_filter(
                $categories,
                static fn (FaqCategory $category): bool => ($articles[$category->key] ?? []) !== [],
            ));
        }
        $articleCount = 0;
        $languages = [];
        foreach ($categories as $category) {
            $languages[$category->language] = true;
            $articleCount += count($articles[$category->key] ?? []);
        }

        $queryString = $query === null || $query === '' ? '' : '&q=' . rawurlencode($query);
        $tabs = '<nav class="faq-tabs" aria-label="SSS dilleri">';
        $allClass = $language === null ? 'faq-tab is-active' : 'faq-tab';
        $allCurrent = $language === null ? ' aria-current="page"' : '';
        $tabs .= '<a class="' . $allClass . '" href="' . self::e($basePath->prepend($indexPath . ($queryString === '' ? '' : '?' . substr($queryString, 1)))) . '"'
            . $allCurrent . '>Tümü</a>';
        foreach (array_keys($languages) as $lang) {
            $active = $language === $lang;
            $tabs .= '<a class="faq-tab' . ($active ? ' is-active' : '') . '" href="'
                . self::e($basePath->prepend($indexPath . '?lang=' . rawurlencode($lang) . $queryString)) . '"'
                . ($active ? ' aria-current="page"' : '') . '>' . self::e($lang) . '</a>';
        }
        $tabs .= '</nav>';
        $searchForm = '<form class="faq-help-search" action="' . self::e($basePath->prepend($indexPath)) . '" method="get">'
            . '<label><span class="sr-only">Yardım makalelerinde ara</span><input type="search" name="q" maxlength="120" value="'
            . self::e($query ?? '') . '" placeholder="Örn. hesabımı nasıl doğrularım?" aria-label="Yardım makalelerinde ara"></label>'
            . ($language === null ? '' : '<input type="hidden" name="lang" value="' . self::e($language) . '">')
            . '<button class="fx-btn fx-btn--primary" type="submit">Ara</button></form>';
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend($authenticated ? '/support/new' : '/help/contact')) . '">Destekle iletişime geç</a>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/help/contact')) . '">İletişim bilgileri</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Nasıl yardımcı olabiliriz?',
            'Hesabın, forumlar, pazar yeri, sunucular ve topluluk özellikleriyle ilgili yanıtları burada bul.',
            [
                ['label' => 'Yardım makalesi', 'value' => $articleCount],
                ['label' => 'Kategori', 'value' => count($categories)],
                ['label' => 'Dil', 'value' => count($languages)],
            ],
            true,
            $heroActions,
            [
                ['eyebrow' => 'YARDIM MERKEZİ', 'title' => 'Nasıl yardımcı olabiliriz?', 'intro' => 'Hesabın, forumlar, pazar yeri, sunucular ve topluluk özellikleriyle ilgili yanıtları burada bul.', 'stats' => [
                    ['label' => 'Yardım makalesi', 'value' => $articleCount], ['label' => 'Kategori', 'value' => count($categories)], ['label' => 'Dil', 'value' => count($languages)],
                ]],
                ['eyebrow' => 'ARA · ÖĞREN · ÇÖZ', 'title' => 'Yanıtları hızlıca bul.', 'intro' => 'Yardım makalelerinde ara ve sorunun için adım adım açıklanan çözümü incele.', 'stats' => [
                    ['label' => 'Eşleşen makale', 'value' => $articleCount], ['label' => 'Konu başlığı', 'value' => count($categories)], ['label' => 'Kullanılabilir dil', 'value' => count($languages)],
                ]],
                ['eyebrow' => 'TOPLULUK · DESTEK · BİLGİ', 'title' => 'Doğru desteğe kolayca ulaş.', 'intro' => 'Genel yanıtları keşfet; kişisel yardım gerekiyorsa destek ekibine ulaş.', 'stats' => [
                    ['label' => 'Bilgi kaynağı', 'value' => $articleCount], ['label' => 'Yardım alanı', 'value' => count($categories)], ['label' => 'Dil seçeneği', 'value' => count($languages)],
                ]],
            ],
        );
        $body = '<section class="faq-index discovery-page faq-help-center">'
            . $hero
            . '<nav class="breadcrumb" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/')) . '">Ana Sayfa</a><span aria-hidden="true">›</span><span>Yardım Merkezi</span></nav>'
            . '<div class="surface-panel faq-search-panel">' . $searchForm . '</div>'
            . '<section class="faq-help-categories" aria-label="Yardım kategorileri">';
        if ($categories !== []) {
            foreach ($categories as $category) {
                $body .= '<a class="faq-help-category" href="#faq-' . self::e($category->key) . '"><span class="faq-help-icon" aria-hidden="true">'
                    . self::e(self::initial($category->label)) . '</span><span><strong>' . self::e($category->label) . '</strong>'
                    . '<small>' . self::e($category->description !== '' ? $category->description : 'Bu konuda yayımlanan yardım içeriklerini incele.') . '</small>'
                    . '<em>' . self::e(SiteLanguage::countLabel('faq.articles', count($articles[$category->key] ?? []))) . '</em></span><b aria-hidden="true">›</b></a>';
            }
        }
        $body .= '</section><div class="faq-help-layout"><div class="faq-help-main"><section class="surface-panel faq-overview">'
            . '<header><div><h2>' . ($query === null || $query === '' ? 'Yardım makaleleri' : 'Arama sonuçları') . '</h2><p>'
            . ($query === null || $query === '' ? 'Sorununa göre açıklamaları ve çözümleri bul.' : '“' . self::e($query) . '” aramasına uyan makaleler.')
            . '</p></div><span>' . self::e(SiteLanguage::countLabel('faq.articles', $articleCount)) . '</span></header>' . $tabs . '</section>';
        if ($categories === []) {
            $body .= '<section class="surface-panel"><div class="surface-empty"><strong>'
                . ($query === null || $query === '' ? 'Yayımlanmış yardım makalesi yok.' : 'Bu aramayla eşleşen makale bulunamadı.')
                . '</strong><span>Arama ifadesini değiştir veya destek ekibiyle iletişime geç.</span></div></section>';
        }
        foreach ($categories as $category) {
            $items = $articles[$category->key] ?? [];
            $body .= '<section id="faq-' . self::e($category->key) . '" class="surface-panel faq-category"><header class="faq-category-head"><div>'
                . '<h2>' . self::e($category->label) . '</h2>'
                . ($category->description === '' ? '' : '<p>' . self::e($category->description) . '</p>')
                . '</div><span>' . self::e(SiteLanguage::countLabel('faq.questions', count($items))) . '</span></header>';
            foreach ($items as $article) {
                $href = $basePath->prepend('/faq/' . rawurlencode($article->language) . '/' . rawurlencode($article->slug));
                $body .= '<details class="faq-help-question"><summary>' . self::e($article->question) . '</summary><div>'
                    . '<p>' . nl2br(self::e($article->answer), false) . '</p><a href="' . self::e($href) . '">Makaleyi aç ve değerlendir →</a></div></details>';
            }
            $body .= '</section>';
        }
        $body .= '</div><aside class="faq-help-aside"><section class="surface-panel"><h2>Yanıt bulamadın mı?</h2>'
            . '<p>Destek ekibine ulaş; talebini konu ve ilgili sayfayla birlikte ilet.</p><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend($authenticated ? '/support/new' : '/login')) . '">Destekle iletişime geç</a>'
            . '<a href="' . self::e($basePath->prepend('/help/contact')) . '">İletişim bilgileri →</a></section>'
            . '<section class="surface-panel"><h2>Diğer yardım kaynakları</h2><a href="' . self::e($basePath->prepend('/help/terms'))
            . '">Kullanım koşulları →</a><a href="' . self::e($basePath->prepend('/help/privacy')) . '">Gizlilik politikası →</a>'
            . '<a href="' . self::e($basePath->prepend('/help/bb-codes')) . '">Editör biçimlendirmesi →</a></section></aside></div></section>';

        return ProfileHtml::page(
            'Yardım Merkezi',
            $body,
            $basePath,
            authenticated:$authenticated,
            viewerId:$viewerId,
            staffAuthorizer:$staffAuthorizer,
        );
    }

    public static function article(
        FaqArticleView $view,
        BasePath $basePath,
        ?string $csrfToken,
        bool $authenticated,
        bool $voted = false,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $article = $view->article;
        $ratio = $view->helpful->ratio();
        $analytics = $view->helpful->total() === 0
            ? 'Henüz değerlendirme yok.'
            : sprintf(
                '%d değerlendirme · %% %.0f faydalı',
                $view->helpful->total(),
                ($ratio ?? 0.0) * 100,
            );

        $body = '<article class="faq-article discovery-page"><header class="surface-head faq-article-head"><div>'
            . '<span class="forum-eyebrow">' . self::e($view->category->label) . ' · ' . self::e($article->language)
            . '</span><h1>' . self::e($article->question) . '</h1></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/faq')) . '">SSS’ye dön</a></header>'
            . '<div class="faq-article-grid"><section class="surface-panel faq-answer"><div class="about">'
            . nl2br(self::e($article->answer), false) . '</div>';

        if ($article->tags !== []) {
            $body .= '<div class="faq-article-tags" aria-label="Etiketler">';
            foreach ($article->tags as $tag) {
                $body .= '<span>#' . self::e($tag) . '</span>';
            }
            $body .= '</div>';
        }
        $body .= '</section><aside class="surface-panel faq-feedback-panel"><div class="faq-feedback-summary">'
            . '<span>Bu içerik yardımcı oldu mu?</span><strong>' . self::e($analytics) . '</strong></div>';

        if ($voted) {
            $body .= '<div class="notification-settings-notice" role="status">Değerlendirmeniz kaydedildi.</div>';
        }

        if ($authenticated && $csrfToken !== null) {
            $action = $basePath->prepend(
                '/faq/' . rawurlencode($article->language) . '/' . rawurlencode($article->slug),
            );
            $body .= '<form method="post" action="' . self::e($action) . '" class="faq-feedback-actions">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrfToken) . '">'
                . '<button class="fx-btn fx-btn--primary" type="submit" name="helpful" value="1">Evet, faydalı</button>'
                . '<button class="fx-btn" type="submit" name="helpful" value="0">Hayır</button></form>';
        } else {
            $body .= '<p class="muted faq-feedback-login">Değerlendirme yapmak için oturum açın.</p>';
        }

        $body .= '</aside></div></article>';

        return ProfileHtml::page(
            $article->seoTitle ?? $article->question,
            $body,
            $basePath,
            authenticated:$authenticated,
            viewerId:$viewerId,
            staffAuthorizer:$staffAuthorizer,
        );
    }

    /**
     * @param list<FaqCategory> $categories
     * @param list<FaqArticle> $articles
     * @param array<string,\Forwext\Core\Faq\FaqHelpfulSummary> $helpful
     */
    public static function manage(
        array $categories,
        array $articles,
        array $helpful,
        BasePath $basePath,
        string $csrfToken,
        bool $updated,
        ?string $error = null,
        ?string $viewerId = null,
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $action = self::e($basePath->prepend('/faq/manage'));
        $notice = $updated
            ? '<div class="notification-settings-notice" role="status">SSS içeriği güncellendi.</div>'
            : '';
        if ($error !== null) {
            $notice .= '<div class="auth-entry-error" role="alert">' . self::e($error) . '</div>';
        }

        $categoryOptions = '';
        foreach ($categories as $category) {
            $categoryOptions .= '<option value="' . self::e($category->key) . '">'
                . self::e($category->label . ' (' . $category->language . ')') . '</option>';
        }

        $visibility = '';
        foreach (FaqVisibility::cases() as $case) {
            $visibility .= '<option value="' . self::e($case->value) . '">' . self::e($case->value) . '</option>';
        }

        $body = '<section class="module-manage-page discovery-page"><header class="surface-head module-manage-head"><div>'
            . '<span class="forum-eyebrow">SSS YÖNETİMİ</span><h1>SSS Yönetimi</h1>'
            . '<p>Kategori, içerik, görünürlük, dil, sıralama, SEO ve import/export işlemlerini yönet.</p></div>'
            . '<div class="module-manage-head-actions">'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/faq/manage?export=1')) . '">JSON dışa aktar</a>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/faq/manage/support-drafts')) . '">Destek taslakları</a>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/faq')) . '">SSS’ye dön</a>'
            . '</div></header>' . $notice

            . '<details class="surface-panel module-manage-details" open><summary><strong>Kategori kaydet</strong>'
            . '<span>Yeni kategori oluştur veya mevcut yapılandırmayı güncelle.</span></summary>'
            . '<form method="post" action="' . $action . '" class="search-form">'
            . self::csrf($csrfToken) . '<input type="hidden" name="action" value="category_save">'
            . '<label><span>Anahtar</span><input name="key" maxlength="64" required></label>'
            . '<label><span>Başlık</span><input name="label" maxlength="120" required></label>'
            . '<label class="search-wide"><span>Açıklama</span><textarea name="description" maxlength="500"></textarea></label>'
            . '<label><span>Dil</span><input name="language" value="tr" maxlength="32" required></label>'
            . '<label><span>Görünürlük</span><select name="visibility">' . $visibility . '</select></label>'
            . '<label><span>Sıra</span><input type="number" name="sort_order" min="0" max="65535" value="100"></label>'
            . '<label><input type="checkbox" name="active" value="1" checked> Aktif</label>'
            . '<div class="search-actions"><button type="submit">Kategoriyi kaydet</button></div></form></details>'

            . '<details class="surface-panel module-manage-details"><summary><strong>Makale kaydet</strong>'
            . '<span>SSS makalesi oluştur veya ID ile düzenle.</span></summary>'
            . '<form method="post" action="' . $action . '" class="search-form">'
            . self::csrf($csrfToken) . '<input type="hidden" name="action" value="article_save">'
            . '<label><span>Makale ID (düzenleme için; boşsa yeni)</span><input name="article_id" maxlength="32"></label>'
            . '<label><span>Kategori</span><select name="category" required>' . $categoryOptions . '</select></label>'
            . '<label><span>Slug</span><input name="slug" maxlength="160" required></label>'
            . '<label class="search-wide"><span>Soru</span><input name="question" maxlength="300" required></label>'
            . '<label class="search-wide"><span>Cevap</span><textarea name="answer" maxlength="50000" rows="10" required></textarea></label>'
            . '<label><span>Etiketler</span><input name="tags" maxlength="1000" placeholder="virgülle"></label>'
            . '<label><span>Dil</span><input name="language" value="tr" maxlength="32" required></label>'
            . '<label><span>Görünürlük</span><select name="visibility">' . $visibility . '</select></label>'
            . '<label><span>Sıra</span><input type="number" name="sort_order" min="0" max="65535" value="100"></label>'
            . '<label><span>SEO başlık</span><input name="seo_title" maxlength="200"></label>'
            . '<label class="search-wide"><span>SEO açıklama</span><textarea name="seo_description" maxlength="320"></textarea></label>'
            . '<label><input type="checkbox" name="active" value="1" checked> Aktif</label>'
            . '<div class="search-actions"><button type="submit">Makaleyi kaydet</button></div></form></details>'

            . '<details class="surface-panel module-manage-details"><summary><strong>JSON içe aktar</strong>'
            . '<span>Forwext FAQ JSON içeriğini içe aktar.</span></summary>'
            . '<form method="post" action="' . $action . '" class="search-form">'
            . self::csrf($csrfToken) . '<input type="hidden" name="action" value="import">'
            . '<label class="search-wide"><span>Forwext FAQ JSON</span><textarea name="json" maxlength="5000000" rows="12" required></textarea></label>'
            . '<div class="search-actions"><button type="submit">İçe aktar</button></div></form></details>'

            . '<section class="surface-panel module-manage-section"><header><div><h2>Mevcut içerik</h2><p>'
            . count($categories) . ' kategori · ' . count($articles) . ' makale</p></div>'
            . '<span>' . count($articles) . '</span></header><div class="faq-manage-list">';

        if ($articles === []) {
            $body .= '<div class="surface-empty"><strong>Makale bulunmuyor.</strong>'
                . '<span>Yeni SSS makaleleri burada listelenecek.</span></div>';
        } else {
            foreach ($articles as $article) {
                $summary = $helpful[$article->articleId->value()] ?? null;
                $metric = $summary === null || $summary->total() === 0
                    ? '0 değerlendirme'
                    : $summary->total() . ' değerlendirme / %'
                        . number_format(($summary->ratio() ?? 0.0) * 100, 0) . ' faydalı';

                $body .= '<article class="faq-manage-row"><div><span>'
                    . self::e($article->language . ' · ' . $article->visibility->value) . '</span><strong>'
                    . self::e($article->question) . '</strong><small>' . self::e($metric)
                    . ' · ID ' . self::e($article->articleId->value()) . '</small></div></article>';
            }
        }

        $body .= '</div></section></section>';

        return ProfileHtml::page(
            'SSS Yönetimi',
            $body,
            $basePath,
            authenticated:true,
            viewerId:$viewerId,
            staffAuthorizer:$staffAuthorizer,
            breadcrumbs: AdminAssetsHtml::breadcrumbTrail('SSS Yönetimi', 'Forumlar ve İçerik'),
            headAssets: AdminAssetsHtml::headAssets($basePath),
        );
    }

    private static function initial(string $value): string
    {
        $value = trim($value);
        return $value === '' ? '?' : mb_strtoupper(mb_substr($value, 0, 1));
    }

    private static function csrf(string $token): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($token) . '">';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
