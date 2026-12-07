<?php

declare(strict_types=1);

namespace Forwext\App\Web\Appearance;

use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Appearance\SiteBackgroundRepository;

final class SiteBackgroundManageHtml
{
    /**
     * @param array{image_url:?string,visibility:int,animate:bool} $state
     * @param array{mark_type:string,mark_value:?string} $brand
     */
    public static function page(
        array $state,
        array $brand,
        BasePath $basePath,
        string $csrf,
        bool $saved,
        ?string $error = null,
    ): string {
        $escape = static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $backgroundUrl = $state['image_url'] ?? '';
        $backgroundUrl = is_string($backgroundUrl) ? $backgroundUrl : '';
        $uploadedBackground = SiteBackgroundRepository::uploadedImageFilename($backgroundUrl) !== null;
        $backgroundUrlField = $uploadedBackground ? '' : $backgroundUrl;
        $clearBackground = $uploadedBackground
            ? '<label class="sb-check sb-clear-background"><input type="checkbox" name="clear_image" value="1" data-site-background-clear>'
                . '<span>Yüklenmiş arka plan görselini kaldır</span></label>'
            : '';
        $backgroundPreview = $backgroundUrl !== ''
            ? '<img data-site-background-preview-image src="' . $escape($backgroundUrl)
                . '" alt="Site arka planı önizlemesi"><span data-site-background-preview-empty hidden>'
                . 'Arka plan önizlemesi</span>'
            : '<img data-site-background-preview-image alt="Site arka planı önizlemesi" hidden>'
                . '<span data-site-background-preview-empty>Görsel seçildiğinde önizleme burada görünür.</span>';

        $brandType = in_array($brand['mark_type'], ['emoji', 'upload'], true)
            ? $brand['mark_type']
            : 'image';
        $brandValue = is_string($brand['mark_value'] ?? null) ? $brand['mark_value'] : '';
        $uploadedLogo = $brandType === 'upload' ? $brandValue : '';
        $brandImageUrl = $brandType === 'image' || $brandType === 'upload'
            ? ($brandValue !== '' ? $brandValue : $basePath->prepend('/assets/forwext-brand.svg'))
            : $basePath->prepend('/assets/forwext-brand.svg');
        $brandPreview = '<img class="sb-brand-image" data-site-brand-preview-image src="'
            . $escape($brandImageUrl) . '" data-current-src="' . $escape($brandImageUrl)
            . '" data-default-logo="' . $escape($basePath->prepend('/assets/forwext-brand.svg'))
            . '" alt="Logo önizlemesi"'
            . ($brandType === 'emoji' ? ' hidden' : '') . '>'
            . '<span class="sb-brand-emoji" data-site-brand-preview-emoji'
            . ($brandType === 'emoji' ? '' : ' hidden') . ' aria-hidden="true">'
            . ($brandType === 'emoji' ? $escape($brandValue) : '') . '</span>';
        $logoValue = $brandType === 'upload' ? '' : $brandValue;

        return '<section class="site-background-admin">'
            . '<header class="sb-hero"><div><p class="sb-kicker">GÖRÜNÜM YÖNETİMİ</p>'
            . '<h1>Site markası ve arka planı</h1>'
            . '<p>Ortak logoyu ve tüm sayfalarda kullanılan arka planı tek yerden düzenle.</p></div>'
            . '<span class="sb-hero-mark" aria-hidden="true">✦</span></header>'
            . ($saved ? '<p class="sb-saved" role="status">Site görünümü ayarları kaydedildi.</p>' : '')
            . ($error !== null ? '<p class="sb-error" role="alert">' . $escape($error) . '</p>' : '')
            . '<form class="sb-card" method="post" enctype="multipart/form-data" action="'
            . $escape($basePath->prepend('/admin/appearance/background')) . '" data-site-appearance-preview>'
            . '<input type="hidden" name="_csrf" value="' . $escape($csrf) . '">'
            . '<div class="sb-grid">'
            . '<section class="sb-section sb-brand-settings" aria-labelledby="sb-brand-title">'
            . '<div class="sb-section-heading"><div><p class="sb-kicker">MARKA</p>'
            . '<h2 id="sb-brand-title">Site logosu</h2>'
            . '<p>Header ve footer aynı logoyu kullanır.</p></div>'
            . '<div class="sb-brand-preview" data-site-brand-preview aria-label="Logo önizlemesi">'
            . $brandPreview . '</div></div>'
            . '<fieldset class="sb-brand-type"><legend>Logo kaynağı</legend>'
            . self::brandTypeOption('image', 'HTTPS adresi', $brandType)
            . self::brandTypeOption('upload', 'Görsel yükle', $brandType)
            . self::brandTypeOption('emoji', 'Emoji veya simge', $brandType)
            . '</fieldset>'
            . '<label class="sb-field" for="site-brand-value"><span>Logo adresi veya emoji</span>'
            . '<input id="site-brand-value" name="brand_value" type="text" maxlength="2048" value="'
            . $escape($logoValue) . '" placeholder="https://ornek.com/logo.png veya ✦" autocomplete="off"'
            . ' data-site-brand-value data-default-logo="'
            . $escape($basePath->prepend('/assets/forwext-brand.svg')) . '"></label>'
            . '<label class="sb-field" for="site-brand-file"><span>Logo görseli yükle</span>'
            . '<input id="site-brand-file" name="brand_file" type="file" accept="image/jpeg,image/png,image/webp"'
            . ' data-site-brand-file></label>'
            . '<p class="sb-help">JPEG, PNG veya WebP; en fazla 2 MB. Yükleme modunda yeni dosya seçmezsen mevcut logo korunur.</p>'
            . '<p class="sb-preview-status" data-site-brand-status role="status" aria-live="polite">'
            . ($uploadedLogo !== '' ? 'Mevcut yüklenmiş logo kullanılıyor.' : 'Seçimini kaydetmeden önce görebilirsin.')
            . '</p></section>'
            . '<section class="sb-section sb-background-source" aria-labelledby="sb-background-title">'
            . '<div class="sb-section-heading"><div><p class="sb-kicker">ARKA PLAN</p>'
            . '<h2 id="sb-background-title">Ortak görsel</h2>'
            . '<p>Görsel bütün sayfalarda aynı görünür.</p></div></div>'
            . '<label class="sb-field" for="site-bg-url"><span>HTTPS görsel adresi</span>'
            . '<input id="site-bg-url" name="image_url" type="url" inputmode="url" maxlength="2048"'
            . ' placeholder="https://ornek.com/topluluk-arkaplan.webp" value="'
            . $escape($backgroundUrlField) . '" data-site-background-url></label>'
            . '<label class="sb-field" for="site-bg-file"><span>Bilgisayardan görsel yükle</span>'
            . '<input id="site-bg-file" name="image_file" type="file" accept="image/jpeg,image/png,image/webp"'
            . ' data-site-background-file></label>'
            . '<p class="sb-help">JPEG, PNG veya WebP; en fazla 12 MB ve 100 MP. Geniş görsel önerilir.'
            . ' Dosya seçersen adres alanına göre öncelik kazanır.</p>'
            . ($uploadedBackground
                ? '<p class="sb-upload-status" role="status">Yüklenmiş arka plan etkin. Yeni dosya seçmezsen korunur.</p>'
                : '')
            . $clearBackground
            . '<div class="sb-preview" data-site-background-preview data-current-url="'
            . $escape($backgroundUrl) . '" role="img" aria-label="Site genelinde arka plan önizlemesi">'
            . $backgroundPreview . '<span class="sb-preview-caption">Site genelinde önizleme</span></div>'
            . '<label class="sb-field sb-range-field" for="site-bg-visibility"><span>Görsel belirginliği'
            . '<output data-site-background-visibility-output>' . (int) $state['visibility'] . '%</output></span>'
            . '<input id="site-bg-visibility" name="visibility" type="range" min="5" max="30" step="1" value="'
            . (int) $state['visibility'] . '" data-site-background-visibility></label>'
            . '<label class="sb-check"><input type="checkbox" name="animate" value="1"'
            . ($state['animate'] ? ' checked' : '') . '><span>Yavaş arka plan hareketini etkinleştir</span></label>'
            . '<p class="sb-help">Hareketi azalt tercihi olan ziyaretçilerde animasyon otomatik kapanır.'
            . ' Ana sayfadaki tanıtım içeriği ayrıca kendi duraklatma denetimini sunar.</p>'
            . '<p class="sb-preview-status" data-site-background-status role="status" aria-live="polite">'
            . 'Yeni görseli yüklemeden önce önizleyebilirsin.</p>'
            . '</section></div>'
            . '<footer class="sb-actions"><button type="submit">Ayarları kaydet</button>'
            . '<a href="' . $escape($basePath->prepend('/admin/appearance')) . '">Görünüm yönetimine dön</a>'
            . '</footer></form></section>';
    }

    private static function brandTypeOption(string $value, string $label, string $selected): string
    {
        return '<label><input type="radio" name="brand_type" value="' . $value . '"'
            . ($selected === $value ? ' checked' : '') . ' data-site-brand-type><span>' . $label . '</span></label>';
    }
}
