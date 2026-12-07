<?php

declare(strict_types=1);

namespace Forwext\App\Web\Notification;

use DateTimeZone;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Notification\Notification;
use Forwext\Core\Routing\BasePath;

final class NotificationInboxHtml
{
    /**
     * @param list<Notification> $notifications
     */
    public static function page(
        array $notifications,
        int $unreadCount,
        int $page,
        bool $hasMore,
        string $csrf,
        BasePath $basePath,
        DateTimeZone $timezone,
    ): string {
        $items = '';
        foreach ($notifications as $notification) {
            $unread = $notification->readAt === null;
            $actionPath = self::safeActionPath($notification->actionPath);
            $action = $actionPath === null
                ? ''
                : '<a class="fx-btn notification-open" href="' . self::e($basePath->prepend($actionPath)) . '">Aç</a>';
            $occurrences = $notification->occurrences > 1
                ? '<span class="notification-count">×' . $notification->occurrences . '</span>'
                : '';
            $readForm = $unread
                ? '<form method="post" action="' . self::e($basePath->prepend('/account/notifications')) . '">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="action" value="mark_read">'
                    . '<input type="hidden" name="notification_id" value="' . self::e($notification->id->value()) . '">'
                    . '<input type="hidden" name="page" value="' . $page . '">'
                    . '<button class="fx-btn" type="submit">Okundu işaretle</button></form>'
                : '<span class="notification-read-state">Okundu</span>';

            $updated = $notification->updatedAt->setTimezone($timezone);
            $categoryIcon = self::categoryIcon($notification->categoryKey);
            $items .= '<article class="notification-item' . ($unread ? ' is-unread' : '') . '">'
                . '<span class="notification-kind" aria-hidden="true">' . $categoryIcon . '</span>'
                . '<div class="notification-main"><div class="notification-meta"><span class="notification-category">'
                . self::e(self::categoryLabel($notification->categoryKey)) . '</span><time datetime="'
                . self::e($notification->updatedAt->format(DATE_ATOM)) . '">'
                . self::e($updated->format('d.m.Y H:i')) . '</time>' . $occurrences
                . '<span class="notification-state">' . ($unread ? 'Yeni' : 'Okundu') . '</span></div>'
                . '<h2>' . self::e($notification->title) . '</h2><p>' . self::e($notification->body) . '</p></div>'
                . '<div class="notification-actions">' . $action . $readForm . '</div></article>';
        }

        if ($items === '') {
            $items = '<div class="surface-empty notification-empty"><strong>Bildirim bulunmuyor.</strong>'
                . '<span>Yeni bildirimler geldiğinde burada listelenecek.</span></div>';
        }

        $pagination = '<nav class="surface-pagination notification-pagination" aria-label="Bildirim sayfaları">';
        if ($page > 1) {
            $pagination .= '<a class="fx-btn" href="' . self::e($basePath->prepend('/account/notifications?page=' . ($page - 1)))
                . '">Önceki</a>';
        }
        if ($hasMore) {
            $pagination .= '<a class="fx-btn" href="' . self::e($basePath->prepend('/account/notifications?page=' . ($page + 1)))
                . '">Sonraki</a>';
        }
        $pagination .= '</nav>';

        $bulkRead = $unreadCount > 0
            ? '<form class="notification-bulk-read" method="post" action="'
                . self::e($basePath->prepend('/account/notifications')) . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="action" value="mark_all_read">'
                . '<input type="hidden" name="page" value="' . $page . '">'
                . '<button class="fx-btn" type="submit">Tümünü okundu işaretle</button></form>'
            : '';

        $content = '<section class="notification-center discovery-page"><header class="surface-head notification-head">'
            . '<div><span class="forum-eyebrow">HESAP</span><h1>Bildirimler</h1>'
            . '<p>Forum, destek, Marketplace, moderasyon ve diğer sistem bildirimlerini takip et.</p></div>'
            . '<div class="notification-head-actions"><div class="notification-unread"><strong>' . $unreadCount
            . '</strong><span>okunmamış</span></div>' . $bulkRead . '<a class="fx-btn" href="'
            . self::e($basePath->prepend('/account/notification-settings')) . '">Ayarlar</a></div></header>'
            . '<section class="surface-panel notification-panel"><div class="notification-list">' . $items
            . '</div>' . $pagination . '</section></section>';

        return ProfileHtml::page(
            'Bildirimler',
            $content,
            $basePath,
            authenticated: true,
        );
    }

    private static function safeActionPath(?string $path): ?string
    {
        if ($path === null || $path === '' || strlen($path) > 1000
            || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            return null;
        }

        return $path;
    }

    private static function categoryIcon(string $category): string
    {
        $paths = match (strtolower($category)) {
            'bug' => '<path d="M9 3h6l1 2h3v2h-2a7 7 0 0 1 1 3h2v2h-2a7 7 0 0 1-1 3h2v2h-3l-1 2H9l-1-2H5v-2h2a7 7 0 0 1-1-3H4v-2h2a7 7 0 0 1 1-3H5V5h3l1-2Zm1 5v3h4V8h-4Zm0 5v3h4v-3h-4Z"/>',
            'discipline' => '<path d="m12 2 8 3v6c0 5-3.4 9-8 11-4.6-2-8-6-8-11V5l8-3Zm0 2.2L6 6.4V11c0 3.7 2.3 6.8 6 8.7 3.7-1.9 6-5 6-8.7V6.4l-6-2.2Zm-1 3.3h2v5h-2v-5Zm0 6.2h2v2h-2v-2Z"/>',
            'reports' => '<path d="M6 3h9l4 4v14H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm8 2v3h3l-3-3ZM7 11h10V9H7v2Zm0 4h10v-2H7v2Zm0 4h7v-2H7v2Z"/>',
            'support' => '<path d="M12 3a8 8 0 0 0-8 8v2a3 3 0 0 0 3 3h2v-6H6a6 6 0 0 1 12 0h-3v6h2a3 3 0 0 0 3-3v-2a8 8 0 0 0-8-8Zm-2 15h4v2h-4v-2Z"/>',
            'marketplace' => '<path d="M4 5h16l1 5a3 3 0 0 1-2 2.8V20H5v-7.2A3 3 0 0 1 3 10l1-5Zm2 2-.6 3a1 1 0 0 0 2 0V7H6Zm4 0v3a1 1 0 0 0 2 0V7h-2Zm4 0v3a1 1 0 0 0 2 0V7h-2Zm4 0v3a1 1 0 0 0 2 0l-.6-3H18ZM8 14v4h8v-4H8Z"/>',
            'giveaway' => '<path d="M12 3a3 3 0 0 0-3 3v1H5a2 2 0 0 0-2 2v2h18V9a2 2 0 0 0-2-2h-4V6a3 3 0 0 0-3-3Zm1 4h-2V6a1 1 0 0 1 2 0v1ZM3 13h8v8H5a2 2 0 0 1-2-2v-6Zm10 0h8v6a2 2 0 0 1-2 2h-6v-8Z"/>',
            'trophy' => '<path d="M7 3h10v3h4v3a5 5 0 0 1-5 5h-.5a5 5 0 0 1-2.5 2v3h4v2H7v-2h4v-3a5 5 0 0 1-2.5-2H8a5 5 0 0 1-5-5V6h4V3Zm0 5H5v1a3 3 0 0 0 3 3h.2A7 7 0 0 1 7 8Zm12 0h-2a7 7 0 0 1-1.2 4H16a3 3 0 0 0 3-3V8Z"/>',
            'referral' => '<path d="M16 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3ZM8 12a3 3 0 1 0-3-3 3 3 0 0 0 3 3Zm0 2c-2.7 0-6 1.4-6 3v2h10v-2c0-1.6-1.3-2.5-3-3Zm8 0c-.5 0-1 .1-1.5.2 1.5.8 2.5 2 2.5 3.8v1h5v-2c0-1.6-3.3-3-6-3Z"/>',
            'thread_freshness' => '<path d="M12 2a10 10 0 1 0 10 10h-2a8 8 0 1 1-2.35-5.65L15 9h7V2l-2.93 2.93A9.96 9.96 0 0 0 12 2Zm-1 5h2v5.2l3.3 2-.9 1.5L11 13V7Z"/>',
            default => '<path d="M12 2a2 2 0 0 1 2 2v.3a7 7 0 0 1 4.7 9.8l1.8 1.8a1 1 0 0 1-1.4 1.4l-1.6-1.6A7 7 0 0 1 13 17.9V20h3v2H8v-2h3v-2.1a7 7 0 0 1-4.5-2.2l-1.6 1.6a1 1 0 0 1-1.4-1.4l1.8-1.8A7 7 0 0 1 10 4.3V4a2 2 0 0 1 2-2Zm0 4a5 5 0 1 0 0 10 5 5 0 0 0 0-10Z"/>',
        };

        return '<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">' . $paths . '</svg>';
    }

    public static function categoryLabel(string $category): string
    {
        return match (strtolower($category)) {
            'bug' => 'Hata bildirimi',
            'discipline' => 'Hesap işlemi',
            'giveaway' => 'Çekiliş',
            'marketplace' => 'Marketplace',
            'referral' => 'Davetler',
            'reports' => 'Raporlar',
            'support' => 'Destek',
            'thread_freshness' => 'Konu hatırlatması',
            'trophy' => 'Başarımlar',
            default => self::humanizeCategory($category),
        };
    }

    private static function humanizeCategory(string $category): string
    {
        $label = preg_replace('/[_\.]+/', ' ', trim($category));
        if (!is_string($label) || $label === '') {
            return 'Bildirim';
        }

        return function_exists('mb_convert_case')
            ? mb_convert_case($label, MB_CASE_TITLE, 'UTF-8')
            : ucfirst($label);
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
