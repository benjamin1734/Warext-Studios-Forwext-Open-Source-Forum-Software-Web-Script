<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\App\Web\AssetUrl;
use Forwext\Core\Profile\ProfileVisibility;
use Forwext\Core\Profile\UserProfile;
use Forwext\Core\Routing\BasePath;

final class ProfileSettingsHtml
{
    public static function page(
        UserProfile $profile,
        string $username,
        string $csrf,
        BasePath $basePath,
        bool $updated = false,
        bool $error = false,
        bool $avatarAvailable = false,
        bool $bannerAvailable = false,
    ): string {
        $profileUrl = $basePath->prepend('/members/' . rawurlencode($username));
        $avatarUrl = $profileUrl . '/avatar';
        $bannerUrl = $profileUrl . '/banner';

        $content = '<section class="profile-settings-page discovery-page">'
            . '<header class="surface-head"><div><span class="surface-eyebrow">PROFİL</span>'
            . '<h1>Profil ve gizlilik</h1><p>Profil içeriğini, görünürlük sınırlarını ve profil görsellerini yönet.</p></div>'
            . '<a class="fx-btn" href="' . self::e($profileUrl) . '">Profilimi görüntüle</a></header>'
            . ($updated ? '<div class="forum-notice">Profil ayarların kaydedildi.</div>' : '')
            . ($error ? '<div class="forum-compose-error">Ayarlar kaydedilemedi. Alanları veya yüklediğin görseli kontrol edip tekrar dene.</div>' : '')
            . '<div class="profile-settings-layout">';

        $content .= '<form class="surface-panel profile-settings-form" method="post" action="'
            . self::e($basePath->prepend('/account/profile')) . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="save_profile">'
            . '<header><div><h2>Profil bilgileri</h2><p>Hakkımda metni ve profil bölümlerinin kimler tarafından görülebileceğini belirle.</p></div></header>'
            . '<label class="profile-settings-wide"><span>Hakkımda</span>'
            . '<textarea name="about" rows="8" maxlength="5000">' . self::e($profile->about) . '</textarea>'
            . '<small>En fazla 5000 karakter.</small></label>'
            . '<label><span>Konum</span><input name="location" maxlength="120" value="' . self::e($profile->location)
            . '" placeholder="Örn. İstanbul, Türkiye"><small>Profilinde paylaşmak istersen ekleyebilirsin.</small></label>'
            . '<label><span>İlgi alanları</span><input name="interests" maxlength="240" value="' . self::e($profile->interests)
            . '" placeholder="Örn. Oyun geliştirme, tasarım"><small>Virgülle ayırarak en fazla 240 karakter.</small></label>'
            . self::visibilityField('location_visibility', 'Konum görünürlüğü', $profile->locationVisibility, 'Konumunu kimlerin göreceğini belirle.')
            . self::visibilityField('interests_visibility', 'İlgi alanları görünürlüğü', $profile->interestsVisibility, 'İlgi alanlarını kimlerin göreceğini belirle.')
            . '<label class="profile-settings-wide"><span>İmza</span>'
            . '<textarea name="signature" rows="4" maxlength="1000" placeholder="Gönderilerinin altında görünecek kısa imzan...">'
            . self::e($profile->signature) . '</textarea>'
            . '<small>En fazla 1000 karakter. Düz metin olarak gösterilir.</small></label>'
            . self::visibilityField('profile_visibility', 'Profil görünürlüğü', $profile->profileVisibility, 'Profil sayfasının tamamına erişimi sınırlar.')
            . self::visibilityField('about_visibility', 'Hakkımda görünürlüğü', $profile->aboutVisibility, 'Hakkımda bölümünün görünürlüğünü belirler.')
            . self::visibilityField('social_visibility', 'Sosyal bağlantı görünürlüğü', $profile->socialVisibility, 'Sosyal bağlantıların kimlere gösterileceğini belirler.')
            . self::visibilityField('media_visibility', 'Profil bannerı görünürlüğü', $profile->mediaVisibility, 'Bu ayar profil bannerını sınırlar. Profil fotoğrafı forum kimliği olarak herkese görünür.')
            . '<div class="profile-settings-actions"><button class="fx-btn fx-btn--primary" type="submit">Ayarları kaydet</button></div>'
            . '</form>';

        $content .= '<section class="surface-panel profile-media-settings"><header><div><h2>Profil görselleri</h2>'
            . '<p>JPEG, PNG veya WebP avatar ve banner kullanabilirsin.</p></div></header>'
            . '<div class="profile-media-setting-grid">'
            . self::mediaCard(
                'Avatar',
                'Kare görseller önerilir. En fazla 8 MB.',
                'avatar',
                $profile->avatarPath !== null,
                $avatarAvailable,
                $avatarUrl,
                $csrf,
                $basePath,
            )
            . self::mediaCard(
                'Banner',
                'Geniş yatay görseller önerilir. En fazla 16 MB.',
                'banner',
                $profile->bannerPath !== null,
                $bannerAvailable,
                $bannerUrl,
                $csrf,
                $basePath,
            )
            . '</div></section>';

        $content .= '</div></section>';

        return ProfileHtml::page(
            'Profil ve gizlilik',
            $content,
            $basePath,
            authenticated: true,
            headAssets: '<script src="' . self::e(AssetUrl::versioned($basePath, 'assets/profile-media-preview.js'))
                . '" data-profile-media-preview defer></script>',
        );
    }

    private static function visibilityField(
        string $name,
        string $label,
        ProfileVisibility $selected,
        string $description,
    ): string {
        $options = '';
        foreach ([
            [ProfileVisibility::Public, 'Herkes'],
            [ProfileVisibility::Members, 'Yalnızca üyeler'],
            [ProfileVisibility::Private, 'Yalnızca ben'],
        ] as [$visibility, $caption]) {
            $options .= '<option value="' . self::e($visibility->value) . '"'
                . ($visibility === $selected ? ' selected' : '') . '>' . self::e($caption) . '</option>';
        }

        return '<label><span>' . self::e($label) . '</span><select name="' . self::e($name) . '">'
            . $options . '</select><small>' . self::e($description) . '</small></label>';
    }

    private static function mediaCard(
        string $title,
        string $description,
        string $kind,
        bool $hasStoredReference,
        bool $available,
        string $previewUrl,
        string $csrf,
        BasePath $basePath,
    ): string {
        $action = self::e($basePath->prepend('/account/profile'));
        $preview = $available
            ? '<img data-profile-media-preview-image src="' . self::e($previewUrl) . '" alt="' . self::e($title) . ' önizlemesi">'
            : '<span class="profile-media-preview-empty"><svg class="profile-media-preview-empty-icon" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="16" r="8"></circle><path d="M8 42c1.5-9 7-14 16-14s14.5 5 16 14"></path></svg><span>Fotoğraf seçerek önizle</span></span>';
        $unavailableNotice = $hasStoredReference && !$available
            ? '<p class="profile-media-missing-notice" role="status">Kayıtlı ' . self::e(mb_strtolower($title, 'UTF-8'))
                . ' dosyasına ulaşılamıyor. Profilinde görünmesi için yeni bir görsel yükle.</p>'
            : '';

        $maxBytes = $kind === 'avatar' ? '8388608' : '16777216';
        return '<article class="profile-media-setting-card" data-profile-media-card="' . self::e($kind) . '"><div class="profile-media-setting-preview profile-media-setting-preview--'
            . self::e($kind) . '" data-profile-media-preview-area>' . $preview . '</div><div class="profile-media-setting-copy"><h3>'
            . self::e($title) . '</h3><p>' . self::e($description) . '</p></div>'
            . $unavailableNotice
            . '<form method="post" action="' . $action . '" enctype="multipart/form-data" class="profile-media-upload-form" data-profile-media-upload-form>'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="upload_' . self::e($kind) . '">'
            . '<label class="fx-btn profile-media-picker">Yeni görsel seç<input type="file" name="media" accept="image/jpeg,image/png,image/webp" data-profile-media-input data-max-bytes="'
            . $maxBytes . '" required></label>'
            . '<p class="profile-media-preview-status" data-profile-media-status aria-live="polite">JPEG, PNG veya WebP seç.</p>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Yükle</button></form>'
            . ($hasStoredReference
                ? '<form method="post" action="' . $action . '"><input type="hidden" name="_csrf" value="' . self::e($csrf)
                    . '"><input type="hidden" name="action" value="remove_' . self::e($kind)
                    . '"><button class="fx-btn" type="submit">Görseli kaldır</button></form>'
                : '')
            . '</article>';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
