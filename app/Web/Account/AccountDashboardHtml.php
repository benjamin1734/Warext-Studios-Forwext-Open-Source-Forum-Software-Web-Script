<?php

declare(strict_types=1);

namespace Forwext\App\Web\Account;

use DateTimeImmutable;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Auth\Mfa\MfaMethod;
use Forwext\Core\Conversation\DirectConversationSummary;
use Forwext\Core\Notification\Sound\NotificationSoundSettings;
use Forwext\Core\Profile\Activity\ActivityFeedEntry;
use Forwext\Core\Routing\BasePath;

final class AccountDashboardHtml
{
    /**
     * @param list<ActivityFeedEntry> $activity
     * @param list<DirectConversationSummary> $conversations
     * @param list<MfaMethod> $mfaMethods
     * @param array{post_count:int,thread_count:int,follower_count:int,following_count:int,reaction_count:int} $accountSummary
     */
    public static function page(
        BasePath $basePath,
        string $username,
        bool $hasAvatar,
        array $activity,
        array $conversations,
        ?int $unreadNotifications,
        ?NotificationSoundSettings $notificationSound,
        array $mfaMethods,
        array $accountSummary,
    ): string {
        $link = static fn (string $path): string => ProfileHtml::escape($basePath->prepend($path));
        $memberPath = ProfileHtml::escape(ProfileHtml::memberPath($basePath, $username));
        $safeUsername = ProfileHtml::escape($username);
        $avatar = '<img data-member-avatar-image src="'
            . ProfileHtml::escape(ProfileHtml::memberPath($basePath, $username) . '/avatar')
            . '" alt="" loading="lazy" decoding="async"><span class="account-dashboard-avatar-fallback" '
            . 'data-avatar-fallback aria-hidden="true">' . ProfileHtml::initial($username) . '</span>';

        $activityRows = '';
        foreach ($activity as $entry) {
            $activityRows .= '<li class="account-summary-row"><span class="account-summary-icon" aria-hidden="true">'
                . self::activityIcon($entry) . '</span><span class="account-summary-copy"><strong>'
                . ProfileHtml::escape($entry->summary) . '</strong><small>'
                . ProfileHtml::escape(self::dateLabel($entry->occurredAt))
                . '</small></span></li>';
        }
        if ($activityRows === '') {
            $activityRows = '<li class="account-summary-empty">Henüz gösterilecek hesap etkinliği yok.</li>';
        }

        $conversationRows = '';
        foreach ($conversations as $conversation) {
            $otherUsername = ProfileHtml::escape($conversation->otherUsername);
            $otherProfile = ProfileHtml::escape(ProfileHtml::memberPath($basePath, $conversation->otherUsername));
            $excerpt = preg_replace('/\s+/u', ' ', trim($conversation->lastMessageBody)) ?? '';
            if (function_exists('mb_strimwidth')) {
                $excerpt = mb_strimwidth($excerpt, 0, 116, '…', 'UTF-8');
            } elseif (strlen($excerpt) > 116) {
                $excerpt = substr($excerpt, 0, 113) . '…';
            }
            $conversationRows .= '<li class="account-summary-row"><a class="account-summary-avatar account-summary-member-link" href="'
                . $otherProfile . '" aria-label="' . $otherUsername . ' profilini aç"><img data-member-avatar-image src="'
                . ProfileHtml::escape(ProfileHtml::memberPath($basePath, $conversation->otherUsername) . '/avatar')
                . '" alt="" loading="lazy" decoding="async"><span data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($conversation->otherUsername) . '</span></a><span class="account-summary-copy"><strong><a class="account-summary-name" href="'
                . $otherProfile . '">' . $otherUsername . '</a></strong><small>'
                . ProfileHtml::escape($excerpt) . '</small></span><span class="account-summary-meta">'
                . ProfileHtml::escape(self::dateLabel($conversation->updatedAt))
                . ($conversation->unreadCount > 0 ? '<b>' . $conversation->unreadCount . '</b>' : '')
                . '</span></li>';
        }
        if ($conversationRows === '') {
            $conversationRows = '<li class="account-summary-empty">Görüntülenecek özel konuşman yok.</li>';
        }

        $mfaEnabled = in_array(MfaMethod::Totp, $mfaMethods, true)
            || in_array(MfaMethod::Passkey, $mfaMethods, true);
        $recentUnreadMessages = array_sum(array_map(
            static fn (DirectConversationSummary $conversation): int => $conversation->unreadCount,
            $conversations,
        ));
        $securityStatus = $mfaEnabled ? 'Ek doğrulama etkin' : 'Ek doğrulama yöntemi ekle';
        $securityDescription = $mfaEnabled
            ? 'Hesabında ikinci bir doğrulama yöntemi kullanılabilir.'
            : 'İki faktörlü doğrulama veya geçiş anahtarı ekleyerek korumayı artır.';
        $mfaSetupLink = $mfaEnabled
            ? ''
            : '<a href="' . $link('/mfa/enroll') . '">İki faktörlü doğrulama kur <span>→</span></a>';
        $soundStatus = $notificationSound === null
            ? 'Bildirim ayarlarına git'
            : ($notificationSound->muted ? 'Bildirim sesleri kapalı' : 'Bildirim sesleri açık');
        $soundDescription = $notificationSound === null
            ? 'Bu hesapta ses tercihi görüntülenemiyor.'
            : ($notificationSound->muted
                ? 'Görsel bildirimler açık kalır; yalnızca sesler susturulur.'
                : 'Ses seviyesi: %' . $notificationSound->volume . '.');

        $content = '<section class="account-dashboard discovery-page">'
            . '<header class="account-dashboard-head"><div><span class="forum-eyebrow">ÜYE ALANI</span>'
            . '<h1>Hesap Özeti</h1><p>Hesabını, son hareketlerini ve güvenlik tercihlerini tek yerden yönet.</p></div>'
            . '<a class="fx-btn fx-btn--primary" href="' . $link('/account/profile') . '">Profili düzenle <span aria-hidden="true">→</span></a></header>'
            . '<div class="account-dashboard-grid"><aside class="account-dashboard-sidebar surface-panel">'
            . '<div class="account-dashboard-identity"><div class="account-dashboard-avatar"><a class="account-dashboard-avatar-link" href="' . $memberPath
            . '" aria-label="' . $safeUsername . ' profilini aç">' . $avatar . '</a></div>'
            . '<a class="account-dashboard-name" href="' . $memberPath . '">' . $safeUsername . '</a><small>Forwext üyesi</small>'
            . '<a class="account-dashboard-profile-link" href="' . $memberPath . '">Profili görüntüle <span aria-hidden="true">↗</span></a></div>'
            . '<dl class="account-dashboard-stats" aria-label="Topluluk istatistiklerin">'
            . self::statRow('Konu', $accountSummary['thread_count'])
            . self::statRow('Mesaj', $accountSummary['post_count'])
            . self::statRow('Takipçi', $accountSummary['follower_count'])
            . '</dl>'
            . '<nav aria-label="Hesap bölümleri" class="account-dashboard-nav">'
            . self::navLink($link('/account'), 'Hesap Özeti', '⌂', true)
            . self::navLink($link('/account/profile'), 'Profil Bilgileri', '●')
            . self::navLink($link('/account/profile-url'), 'Profil adresi', '↗')
            . self::navLink($link('/account/profile-activity'), 'Profil etkinliği', '▤')
            . self::navLink($link('/account/security'), 'Güvenlik', '◇')
            . self::navLink($link('/account/preferences'), 'Gizlilik', '▣')
            . self::navLink($link('/account/notification-settings'), 'Bildirim Sesi', '⚙')
            . self::navLink($link('/account/notifications'), 'Bildirimlerim', '♧')
            . self::navLink($link('/account/reports'), 'Raporlarım', '⚑')
            . self::navLink($link('/account/discipline'), 'Uyarılarım', '◇')
            . self::navLink($link('/bugs'), 'Hata bildirimlerim', '!')
            . self::navLink($link('/account/conversations'), 'Özel mesajlar', '✉')
            . self::navLink($link('/account/bookmarks'), 'Kaydedilenler', '☆')
            . self::navLink($link('/account/referrals'), 'Davetlerim', '＋')
            . self::navLink($link('/account/upgrades'), 'Yükseltmeler', '↑')
            . self::navLink($link('/account/spellcheck-dictionary'), 'Yazım sözlüğü', 'Aa')
            . self::navLink($link('/account/sessions'), 'Aktif Oturumlar', '▤')
            . self::navLink($link('/account/data-export'), 'Verilerimi indir', '↓')
            . '</nav></aside><div class="account-dashboard-main">'
            . '<section class="account-dashboard-card surface-panel"><header><div><h2>Son Hesap Etkinlikleri</h2>'
            . '<p>Toplulukta gerçekleştirdiğin son hareketler.</p></div><a href="' . $link('/activity') . '">Tümünü gör <span aria-hidden="true">→</span></a></header>'
            . '<ul class="account-dashboard-list">' . $activityRows . '</ul></section>'
            . '<section class="account-dashboard-card surface-panel"><header><div><h2>Güvenlik Durumu</h2>'
            . '<p>Giriş yöntemlerini ve hesabının ek korumasını yönet.</p></div><a href="' . $link('/account/security') . '">Ayarları gör <span aria-hidden="true">→</span></a></header>'
            . '<div class="account-security-status"><span class="account-status-mark ' . ($mfaEnabled ? 'is-enabled' : '') . '" aria-hidden="true">'
            . ($mfaEnabled ? '✓' : '＋') . '</span><div><strong>' . ProfileHtml::escape($securityStatus) . '</strong><p>'
            . ProfileHtml::escape($securityDescription) . '</p></div></div>'
            . '<div class="account-security-links"><a href="' . $link('/account/security') . '">Bağlı giriş yöntemleri <span>→</span></a>'
            . $mfaSetupLink
            . '<a href="' . $link('/account/sessions') . '">Aktif oturumları yönet <span>→</span></a></div></section>'
            . '<section class="account-dashboard-card surface-panel"><header><div><h2>Özel Konuşmalar</h2>'
            . '<p>Son ' . count($conversations) . ' konuşmada ' . $recentUnreadMessages . ' okunmamış mesaj</p></div>'
            . '<a href="' . $link('/account/conversations') . '">Tümünü gör <span aria-hidden="true">→</span></a></header>'
            . '<ul class="account-dashboard-list">' . $conversationRows . '</ul></section>'
            . '<section class="account-dashboard-card surface-panel"><header><div><h2>Bildirim Sesi</h2>'
            . '<p>Ses davranışını ve seviyesini düzenle.</p></div><a href="' . $link('/account/notification-settings') . '">Ses ayarını düzenle <span aria-hidden="true">→</span></a></header>'
            . '<div class="account-notification-summary"><span class="account-summary-icon" aria-hidden="true">♧</span>'
            . '<div><strong>' . ProfileHtml::escape($soundStatus) . '</strong><small>'
            . ProfileHtml::escape($soundDescription) . '</small></div><span class="account-notification-count">'
            . ($unreadNotifications === null ? '—' : $unreadNotifications) . '<small>'
            . ($unreadNotifications === null ? 'bildirim kapalı' : 'okunmamış') . '</small></span></div></section>'
            . '</div></div></section>';

        return ProfileHtml::page('Hesap Özeti', $content, $basePath, authenticated: true);
    }

    private static function navLink(string $href, string $label, string $icon, bool $active = false): string
    {
        return '<a class="account-dashboard-nav-link' . ($active ? ' is-active' : '') . '" href="' . $href . '">'
            . '<span aria-hidden="true">' . ProfileHtml::escape($icon) . '</span>'
            . '<span>' . ProfileHtml::escape($label) . '</span></a>';
    }

    private static function statRow(string $label, int $value): string
    {
        return '<div><dt>' . ProfileHtml::escape($label) . '</dt><dd>'
            . number_format(max(0, $value), 0, ',', '.') . '</dd></div>';
    }

    private static function activityIcon(ActivityFeedEntry $entry): string
    {
        return match ($entry->type->value) {
            'thread_created' => '▤',
            'forum_post_created' => '◌',
            'profile_post_created' => '▣',
            'profile_comment_created' => '↩',
            'profile_reaction' => '♡',
            default => '•',
        };
    }

    private static function dateLabel(DateTimeImmutable $at): string
    {
        return $at->format('d.m.Y · H:i');
    }
}
