<?php

declare(strict_types=1);

namespace Forwext\App\Web\Bug;

use Forwext\App\Web\AssetUrl;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\App\Web\Forum\ForumWorkflowBreadcrumbs;
use Forwext\Core\Bug\Report\BugReportCategory;
use Forwext\Core\Routing\BasePath;

final class BugReportFormHtml
{
    /**
     * @param list<BugReportCategory> $categories
     */
    public static function page(
        array $categories,
        string $csrfToken,
        BasePath $basePath,
        ?string $sourcePath = null,
        ?string $createdReportId = null,
        bool $error = false,
        bool $panel = false,
        string $theme = 'system',
    ): string {
        $notice = '';
        if ($createdReportId !== null) {
            $notice = '<div class="notification-settings-notice" role="status">Hata bildirimin alındı. Kayıt kimliği: <code>'
                . self::e($createdReportId) . '</code></div>';
        } elseif ($error) {
            $notice = '<div class="auth-entry-error" role="alert">Hata bildirimi oluşturulamadı. Alanları ve ek dosyaları kontrol edip tekrar dene.</div>';
        }

        if ($categories === []) {
            $body = $panel
                ? '<main class="bug-form-page bug-report-panel-page"><div class="notification-settings-notice" role="status">Şu anda kullanılabilir hata kategorisi bulunmuyor.</div></main>'
                : '<section class="bug-form-page discovery-page"><header class="surface-head bug-form-head"><div>'
                    . '<span class="forum-eyebrow">HATA BİLDİRİMİ</span><h1>Hata bildir</h1>'
                    . '<p>Şu anda kullanılabilir hata kategorisi bulunmuyor.</p></div>'
                    . '<a class="fx-btn" href="' . self::e($basePath->prepend('/bugs')) . '">Kayıtlarıma dön</a></header></section>';
            return $panel
                ? self::panelDocument($body, $basePath, theme: $theme)
                : ProfileHtml::page(
                    'Hata bildir',
                    $body,
                    $basePath,
                    breadcrumbs: ForumWorkflowBreadcrumbs::trail('Yardım Merkezi', '/help', 'Hata bildir'),
                    authenticated: true,
                );
        }

        $options = '';
        foreach ($categories as $category) {
            $options .= '<option value="' . self::e($category->key) . '">' . self::e($category->label) . '</option>';
        }

        $source = $sourcePath === null
            ? '<span class="muted">Kaynak sayfa otomatik belirlenemedi.</span>'
            : '<code>' . self::e($sourcePath) . '</code>';

        $body = $panel
            ? '<main class="bug-form-page bug-report-panel-page"><p class="bug-report-panel-intro">Sorunu adım adım anlat; teknik bağlam güvenli biçimde ayrıca toplanır.</p>'
            : '<section class="bug-form-page discovery-page"><header class="surface-head bug-form-head"><div>'
            . '<span class="forum-eyebrow">HATA BİLDİRİMİ</span><h1>Hata bildir</h1>'
            . '<p>Sorunu tekrar üretilebilir şekilde anlat; teknik bağlam güvenli biçimde ayrıca toplanır.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/bugs')) . '">Kayıtlarıma dön</a></header>'
            ;
        $body .= $notice
            . '<div class="bug-form-grid' . ($panel ? ' bug-form-grid--panel' : '') . '"><section class="' . ($panel ? 'bug-form-panel bug-form-panel--embedded' : 'surface-panel bug-form-panel') . '"><form method="post" enctype="multipart/form-data" action="'
            . self::e($basePath->prepend('/bugs/report' . ($panel ? '?panel=1&theme=' . rawurlencode($theme) : ''))) . '" class="support-intake-form">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrfToken) . '">'
            . '<input type="hidden" name="source_path" value="' . self::e($sourcePath ?? '') . '">'
            . '<label><span>Kategori</span><select name="category" required>' . $options . '</select></label>'
            . '<label><span>Başlık</span><input name="title" maxlength="200" required></label>'
            . '<label><span>Kısa özet</span><textarea name="summary" maxlength="5000" rows="4" required></textarea></label>'
            . '<label><span>Tekrar üretme adımları</span><textarea name="reproduction_steps" maxlength="10000" rows="7" required '
            . 'placeholder="1. ...&#10;2. ...&#10;3. ..."></textarea></label>'
            . '<label><span>Beklenen sonuç</span><textarea name="expected_result" maxlength="10000" rows="5" required></textarea></label>'
            . '<label><span>Gerçekleşen sonuç</span><textarea name="actual_result" maxlength="10000" rows="5" required></textarea></label>'
            . '<label class="bug-report-attachments"><span>Ekran görüntüsü / dosya</span>'
            . '<span class="bug-report-file-picker"><input class="bug-report-file-input" type="file" name="attachments[]" multiple '
            . 'accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,application/zip,text/plain" data-bug-file-input '
            . 'aria-label="Dosyaları seç">'
            . '<span class="bug-report-file-picker-button" aria-hidden="true">Dosyaları seç</span>'
            . '<span class="bug-report-file-picker-status" data-bug-file-status aria-live="polite">Dosya seçilmedi</span></span></label>'
            . '<small class="bug-report-file-help">En fazla 5 dosya; dosya başına en fazla 2 MiB. JPEG, PNG, GIF, WebP, PDF, ZIP veya düz metin.</small>'
            . '<div class="support-intake-actions"><button class="fx-btn fx-btn--primary" type="submit">Hata bildirimini gönder</button></div>'
            . '</form></section>' . ($panel
                ? '<details class="bug-form-guidance bug-form-guidance--panel"><summary>Gönderim ve gizlilik bilgileri</summary><div class="bug-form-guidance-body"><h2>Gönderim bilgileri</h2>'
                : '<aside class="surface-panel bug-form-guidance"><div><span class="forum-eyebrow">BAĞLAM</span><h2>Gönderim bilgileri</h2></div>')
            . '<dl><div><dt>Kaynak sayfa</dt><dd>' . $source . '</dd></div>'
            . '<div><dt>Ek sınırı</dt><dd>En fazla 5 dosya · dosya başına 2 MiB</dd></div>'
            . '<div><dt>Gizlilik</dt><dd>Teknik bağlam güvenli biçimde toplanır; görsel metadata temizlenebilir.</dd></div></dl>'
            . '<div class="bug-form-checklist"><strong>Daha hızlı inceleme için</strong><span>Tekrar üretme adımlarını sırayla yaz.</span>'
            . '<span>Beklenen ve gerçekleşen sonucu ayrı anlat.</span><span>Gerekliyse ekran görüntüsü veya log ekle.</span></div>'
            . ($panel ? '</details></div></main>' : '</aside></div></section>');

        $filePickerScript = '<script src="' . self::e(AssetUrl::versioned($basePath, 'assets/bug-report-file-picker.js')) . '" defer></script>';
        $body .= $filePickerScript;

        return $panel
            ? self::panelDocument($body, $basePath, $createdReportId, $theme)
            : ProfileHtml::page(
                'Hata bildir',
                $body,
                $basePath,
                breadcrumbs: ForumWorkflowBreadcrumbs::trail('Yardım Merkezi', '/help', 'Hata bildir'),
                authenticated: true,
            );
    }

    private static function panelDocument(
        string $body,
        BasePath $basePath,
        ?string $createdReportId = null,
        string $theme = 'light',
    ): string
    {
        $language = SiteLanguage::currentFromGlobals();
        $styles = '';
        foreach (['site-base.css', 'site-components.css', 'site-pages.css', 'site-modern.css', 'site-dark.css'] as $asset) {
            $styles .= '<link rel="stylesheet" href="' . self::e(AssetUrl::versioned($basePath, 'assets/' . $asset)) . '">';
        }
        $loaderStylesheet = self::e(AssetUrl::versioned($basePath, 'assets/page-loader.css'));
        $loaderScript = self::e(AssetUrl::versioned($basePath, 'assets/page-loader.js'));

        $reportAttributes = $createdReportId !== null && preg_match('/^[a-f0-9]{32}$/D', $createdReportId) === 1
            ? ' data-bug-report-submitted="' . self::e($createdReportId) . '"'
                . ' data-bug-report-href="' . self::e($basePath->prepend('/bugs/' . $createdReportId)) . '"'
                . ' data-bug-report-list-href="' . self::e($basePath->prepend('/bugs')) . '"'
            : '';

        $languageCatalog = $language === 'en'
            ? '<script type="application/json" id="forwext-language-catalog">'
                . (json_encode(SiteLanguage::browserCatalog($language), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}')
                . '</script><script src="' . self::e(AssetUrl::versioned($basePath, 'assets/site-language.js')) . '" defer></script>'
            : '';
        $cookieTheme = $_COOKIE['forwext_theme'] ?? 'system';
        $themePreference = in_array($theme, ['light', 'dark', 'system'], true)
            ? $theme
            : (in_array($cookieTheme, ['light', 'dark', 'system'], true) ? $cookieTheme : 'system');
        $resolvedTheme = $themePreference === 'dark' ? 'dark' : 'light';
        $themeScript = self::e(AssetUrl::versioned($basePath, 'assets/site-theme.js'));
        $html = '<!doctype html><html lang="' . $language . '" class="fx-loader-active" data-forwext-theme="' . $resolvedTheme
            . '" data-forwext-theme-preference="' . $themePreference . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>Hata bildir</title>'
            . '<script src="' . $themeScript . '"></script>'
            . $styles . '<link rel="stylesheet" href="' . $loaderStylesheet . '">'
            . '<noscript><style>.fx-page-loader{display:none!important}html.fx-loader-active,html.fx-loader-active body{overflow:auto!important}</style></noscript>'
            . '</head><body class="bug-report-panel-document"' . $reportAttributes . '>' . ProfileHtml::pageLoaderMarkup() . $body
            . $languageCatalog
            . '<script src="' . $loaderScript . '" defer></script></body></html>';

        return SiteLanguage::translateHtml($html, $language);
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
