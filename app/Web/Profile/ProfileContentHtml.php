<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeZone;
use DateTimeImmutable;
use Forwext\Core\Profile\Content\UserForumContentItem;
use Forwext\Core\Profile\Content\UserForumContentType;
use Forwext\Core\Routing\BasePath;

final class ProfileContentHtml
{
    /**
     * @param list<UserForumContentItem> $items
     */
    public static function page(
        string $displayName,
        array $items,
        UserForumContentType $type,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        DateTimeZone $timezone,
        DateTimeImmutable $joinedAt,
        array $summary,
        ?string $about,
        ?string $location,
        ?string $interests,
        bool $hasAvatar,
    ): string {
        $memberPath = ProfileHtml::memberPath($basePath, $displayName);
        $threadsPath = $memberPath . '/content/threads';
        $postsPath = $memberPath . '/content/posts';
        $title = $type === UserForumContentType::Thread
            ? $displayName . ' · Konular'
            : $displayName . ' · Mesajlar';

        $tabs = '<nav class="tabs surface-tabs profile-content-tabs" aria-label="Üye forum içeriği">'
            . '<a' . ($type === UserForumContentType::Thread ? ' aria-current="page"' : '')
            . ' href="' . ProfileHtml::escape($threadsPath) . '">Konular</a>'
            . '<a' . ($type === UserForumContentType::Post ? ' aria-current="page"' : '')
            . ' href="' . ProfileHtml::escape($postsPath) . '">Mesajlar</a></nav>';

        $rows = '';
        foreach ($items as $item) {
            $href = $basePath->prepend('/threads/' . rawurlencode($item->threadId->value()));
            if ($item->type === UserForumContentType::Post) {
                $href .= '#post-' . rawurlencode($item->contentId->value());
            }

            $rows .= '<article class="profile-forum-content-row"><div class="profile-forum-content-main">'
                . '<div class="profile-forum-content-kicker">' . ProfileHtml::escape($item->forumTitle)
                . ($item->position === null ? '' : ' · #' . number_format($item->position, 0, ',', '.'))
                . '</div><h2><a href="' . ProfileHtml::escape($href) . '">'
                . ProfileHtml::escape($item->threadTitle) . '</a></h2>'
                . ($item->excerpt === '' ? '' : '<p>' . ProfileHtml::escape($item->excerpt) . '</p>')
                . '</div><time datetime="' . ProfileHtml::escape($item->updatedAt->format(DATE_ATOM)) . '">'
                . ProfileHtml::escape($item->updatedAt->setTimezone($timezone)->format('d.m.Y H:i'))
                . '</time></article>';
        }

        if ($rows === '') {
            $rows = '<div class="surface-empty"><strong>Görüntülenebilir içerik yok.</strong>'
                . '<span>Bu üyenin erişebildiğin forumlarda görünür '
                . ($type === UserForumContentType::Thread ? 'konusu' : 'mesajı') . ' bulunmuyor.</span></div>';
        }

        $pager = self::pager(
            $type === UserForumContentType::Thread ? $threadsPath : $postsPath,
            $page,
            $hasMore,
        );

        $avatar = '<img data-member-avatar-image src="' . ProfileHtml::escape($memberPath . '/avatar')
            . '" alt="" loading="lazy" decoding="async"><span class="profile-content-avatar-fallback" '
            . 'data-avatar-fallback aria-hidden="true">' . ProfileHtml::initial($displayName) . '</span>';
        $aboutText = $about === null
            ? 'Bu bilgi gizlilik ayarları nedeniyle görüntülenemiyor.'
            : ($about === '' ? 'Henüz bir hakkımda metni eklenmemiş.' : $about);
        $details = '';
        if ($location !== null && $location !== '') {
            $details .= '<span>⌖ ' . ProfileHtml::escape($location) . '</span>';
        }
        if ($interests !== null && $interests !== '') {
            $details .= '<span>✦ ' . ProfileHtml::escape($interests) . '</span>';
        }
        $joined = $joinedAt->setTimezone($timezone);
        $joinedLabel = $joined->format('d.m.Y');
        $content = '<section class="profile-content-discovery discovery-page"><nav class="profile-content-breadcrumb" aria-label="Sayfa yolu">'
            . '<a href="' . ProfileHtml::escape($basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . ProfileHtml::escape($basePath->prepend('/members')) . '">Üyeler</a><span aria-hidden="true">›</span>'
            . '<a href="' . ProfileHtml::escape($memberPath) . '">' . ProfileHtml::escape($displayName) . '</a>'
            . '<span aria-hidden="true">›</span><span aria-current="page">İçerikler</span></nav>'
            . '<header class="profile-content-hero"><div class="profile-content-identity">'
            . '<a class="profile-content-avatar" href="' . ProfileHtml::escape($memberPath) . '" aria-label="'
            . ProfileHtml::escape($displayName) . ' profiline dön">' . $avatar . '</a>'
            . '<div class="profile-content-identity-copy"><span class="forum-eyebrow">ÜYE İÇERİĞİ</span><h1>' . ProfileHtml::escape($displayName) . '</h1>'
            . '<p>Bu üyenin erişebildiğin forumlardaki konuları ve mesajları.</p><div class="profile-content-details">'
            . '<span>Katılım · ' . ProfileHtml::escape($joinedLabel) . '</span>' . $details . '</div></div></div>'
            . '<div class="profile-content-hero-stats" aria-label="Üye istatistikleri">'
            . '<div><strong>' . number_format($summary['thread_count'], 0, ',', '.') . '</strong><span>Konu</span></div>'
            . '<div><strong>' . number_format($summary['post_count'], 0, ',', '.') . '</strong><span>Mesaj</span></div>'
            . '<div><strong>' . number_format($summary['follower_count'], 0, ',', '.') . '</strong><span>Takipçi</span></div>'
            . '<a class="fx-btn profile-content-back" href="' . ProfileHtml::escape($memberPath) . '">Profile dön</a></div></header>'
            . '<div class="profile-content-layout">'
            . '<div class="profile-content-primary">' . $tabs
            . '<section class="surface-panel profile-forum-content-panel"><header class="profile-forum-content-panel-head">'
            . '<div><h2>' . ($type === UserForumContentType::Thread ? 'Açtığı konular' : 'Yazdığı mesajlar') . '</h2>'
            . '<p>En son güncellenen içerikler üstte gösterilir.</p></div><span class="profile-content-kind">'
            . ($type === UserForumContentType::Thread ? 'Konular' : 'Mesajlar') . '</span></header><div class="profile-forum-content-list">'
            . $rows . '</div>' . $pager . '</section></div>'
            . '<aside class="profile-content-sidebar" aria-label="Üye özeti">'
            . '<section class="profile-content-side-card"><header><h2>Hakkında</h2><a href="'
            . ProfileHtml::escape($memberPath . '#about') . '">Profili gör</a></header><div class="profile-content-about">'
            . ProfileHtml::escape($aboutText) . '</div>'
            . ($details === '' ? '' : '<div class="profile-content-side-details">' . $details . '</div>') . '</section>'
            . '<section class="profile-content-side-card"><header><h2>İstatistikler</h2></header><dl>'
            . '<div><dt>Katılım tarihi</dt><dd>' . ProfileHtml::escape($joinedLabel) . '</dd></div>'
            . '<div><dt>Konu</dt><dd>' . number_format($summary['thread_count'], 0, ',', '.') . '</dd></div>'
            . '<div><dt>Mesaj</dt><dd>' . number_format($summary['post_count'], 0, ',', '.') . '</dd></div>'
            . '<div><dt>Takipçi</dt><dd>' . number_format($summary['follower_count'], 0, ',', '.') . '</dd></div>'
            . '</dl></section></aside></div></section>';

        return ProfileHtml::page(
            $title,
            $content,
            $basePath,
            authenticated: true,
        );
    }

    public static function authenticationRequired(BasePath $basePath): string
    {
        return ProfileHtml::page(
            'Üye içeriği',
            '<section class="profile-content-discovery discovery-page"><div class="surface-panel surface-empty">'
            . '<h1>Oturum gerekli</h1><p>Üye içerik listelerini görmek için giriş yapmalısın.</p>'
            . '<a class="fx-btn fx-btn--primary" href="' . ProfileHtml::escape($basePath->prepend('/login'))
            . '">Giriş yap</a></div></section>',
            $basePath,
        );
    }

    private static function pager(string $path, int $page, bool $hasMore): string
    {
        if ($page <= 1 && !$hasMore) {
            return '';
        }

        $html = '<nav class="surface-pager" aria-label="Sayfalama">';
        if ($page > 1) {
            $html .= '<a class="fx-btn" href="' . ProfileHtml::escape($path . '?page=' . ($page - 1))
                . '">← Önceki</a>';
        } else {
            $html .= '<span></span>';
        }
        $html .= '<span>Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a class="fx-btn" href="' . ProfileHtml::escape($path . '?page=' . ($page + 1))
                . '">Sonraki →</a>';
        } else {
            $html .= '<span></span>';
        }

        return $html . '</nav>';
    }
}
