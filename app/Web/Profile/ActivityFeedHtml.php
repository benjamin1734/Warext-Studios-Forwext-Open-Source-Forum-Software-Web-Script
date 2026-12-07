<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeZone;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\Profile\Activity\ActivityFeedEntry;
use Forwext\Core\Profile\Activity\ActivityFeedType;
use Forwext\Core\Routing\BasePath;

final class ActivityFeedHtml
{
    /** @param list<ActivityFeedEntry> $items */
    public static function page(
        array $items,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        DateTimeZone $timezone,
        string $title = 'Neler yeni?',
        string $description = 'Erişebildiğin forum ve profil hareketlerini kronolojik olarak takip et.',
        string $routePath = '/activity',
        ?ActivityFeedType $selectedType = null,
    ): string {
        $rows = '';
        foreach ($items as $entry) {
            $label = self::label($entry->type);
            $time = $entry->occurredAt->setTimezone($timezone);
            $action = self::action($entry, $basePath);

            $rows .= '<article class="activity-feed-item"><div class="activity-feed-icon" aria-hidden="true">•</div>'
                . '<div class="activity-feed-main"><div class="activity-feed-meta"><span>' . self::e($label)
                . '</span><time datetime="' . self::e($entry->occurredAt->format(DATE_ATOM)) . '">'
                . self::e($time->format('d.m.Y H:i')) . '</time></div>'
                . '<p>' . self::e($entry->summary) . '</p></div>'
                . ($action === null ? '' : '<a class="fx-btn" href="' . self::e($action) . '">Aç</a>')
                . '</article>';
        }

        if ($rows === '') {
            $rows = '<div class="surface-empty"><strong>Görüntülenebilir etkinlik yok.</strong>'
                . '<span>Takip ettiğin ve erişebildiğin içerik hareketleri burada görünecek.</span></div>';
        }

        $filterQuery = $selectedType === null ? '' : '&type=' . rawurlencode($selectedType->value);
        $pager = '<nav class="surface-pagination activity-pagination" aria-label="Etkinlik sayfaları">';
        if ($page > 1) {
            $pager .= '<a class="fx-btn" href="' . self::e($basePath->prepend($routePath . '?page=' . ($page - 1) . $filterQuery))
                . '">Önceki</a>';
        }
        if ($hasMore) {
            $pager .= '<a class="fx-btn" href="' . self::e($basePath->prepend($routePath . '?page=' . ($page + 1) . $filterQuery))
                . '">Sonraki</a>';
        }
        $pager .= '</nav>';

        $filters = [[null, 'Tümü'], [ActivityFeedType::ThreadCreated, 'Yeni konular'], [ActivityFeedType::ForumPostCreated, 'Forum mesajları'], [ActivityFeedType::ForumPostReaction, 'Mesaj tepkileri'], [ActivityFeedType::ProfilePostCreated, 'Profil gönderileri'], [ActivityFeedType::ProfileCommentCreated, 'Yorumlar'], [ActivityFeedType::ProfileReaction, 'Profil tepkileri'], [ActivityFeedType::UserJoined, 'Yeni üyeler'], [ActivityFeedType::MarketplaceListingCreated, 'Marketplace kaynakları']];
        $tabs = '<nav class="surface-tabs activity-feed-tabs" aria-label="Etkinlik türü">';
        foreach ($filters as [$type, $label]) {
            $href = $basePath->prepend($routePath . ($type === null ? '' : '?type=' . rawurlencode($type->value)));
            $current = $selectedType === $type;
            $tabs .= '<a href="' . self::e($href) . '"' . ($current ? ' aria-current="page"' : '') . '>' . self::e($label) . '</a>';
        }
        $tabs .= '</nav>';
        $topicCount = count(array_filter($items, static fn(ActivityFeedEntry $entry): bool => $entry->type === ActivityFeedType::ThreadCreated));
        $messageCount = count(array_filter($items, static fn(ActivityFeedEntry $entry): bool => $entry->type === ActivityFeedType::ForumPostCreated));
        $profileCount = count($items) - $topicCount - $messageCount;
        $activityStats = [
            ['label' => 'Yeni konular', 'value' => $topicCount],
            ['label' => 'Forum mesajları', 'value' => $messageCount],
            ['label' => 'Profil hareketleri', 'value' => $profileCount],
        ];
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend('/forums')) . '">Forumları keşfet →</a>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/account/profile-activity'))
            . '">Akış ayarları</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            $title,
            $description,
            $activityStats,
            true,
            $heroActions,
            [
                ['eyebrow' => 'TOPLULUK · GÜNCEL AKIŞ', 'title' => $title, 'intro' => $description, 'stats' => $activityStats],
                ['eyebrow' => 'YENİ KONULAR · YENİ FİKİRLER', 'title' => 'Toplulukta neler konuşuluyor?', 'intro' => 'Yeni tartışmaları ve katıldığın forumlardaki son gelişmeleri tek akışta izle.', 'stats' => $activityStats],
                ['eyebrow' => 'ÜYELER · PAYLAŞIM · ETKİLEŞİM', 'title' => 'Topluluğun hareketini takip et.', 'intro' => 'Üyelerin paylaşımlarını, yorumlarını ve forum mesajlarını güncel sırayla keşfet.', 'stats' => $activityStats],
            ],
        );
        $content = '<section class="activity-feed discovery-page">'
            . $hero
            . '<div class="activity-feed-layout"><div class="activity-feed-main-column">' . $tabs
            . '<section class="surface-panel activity-feed-panel"><div class="activity-feed-list">' . $rows . '</div>' . $pager . '</section></div>'
            . '<aside class="activity-feed-sidebar" aria-label="Akış bilgileri">'
            . '<section class="surface-panel activity-sidebar-card"><h2>Bu akışta</h2><p>Görüntüleyebildiğin yeni hareketler tek yerde.</p><dl><div><dt>Yeni konular</dt><dd>' . $topicCount . '</dd></div><div><dt>Forum mesajları</dt><dd>' . $messageCount . '</dd></div><div><dt>Profil hareketleri</dt><dd>' . $profileCount . '</dd></div></dl></section>'
            . '<section class="surface-panel activity-sidebar-card"><h2>Keşfet</h2><a href="' . self::e($basePath->prepend('/forums')) . '">Forumları keşfet <span aria-hidden="true">→</span></a><a href="' . self::e($basePath->prepend('/members')) . '">Üyeleri keşfet <span aria-hidden="true">→</span></a><a href="' . self::e($basePath->prepend('/search')) . '">Toplulukta ara <span aria-hidden="true">→</span></a></section>'
            . '<section class="surface-panel activity-sidebar-card activity-sidebar-note"><strong>Akışın sana göre</strong><p>Gizlilik ve görmezden gelme ayarların akışta gösterilen içerikleri belirler.</p><a href="' . self::e($basePath->prepend('/account/profile-activity')) . '">Tercihleri düzenle →</a></section>'
            . '</aside></div></section>';

        return ProfileHtml::page($title, $content, $basePath, authenticated: true);
    }

    public static function authenticationRequired(BasePath $basePath, string $title = 'Neler yeni?'): string
    {
        $body = '<section class="activity-feed discovery-page"><div class="surface-panel surface-empty">'
            . '<h1>Oturum gerekli</h1><p>Topluluk hareketlerini görmek için giriş yapmalısın.</p>'
            . '<div class="surface-empty-actions"><a class="fx-btn fx-btn--primary" href="'
            . self::e($basePath->prepend('/login')) . '">Giriş yap</a><a class="fx-btn" href="'
            . self::e($basePath->prepend('/register')) . '">Kayıt ol</a></div></div></section>';

        return ProfileHtml::page($title, $body, $basePath);
    }

    private static function label(ActivityFeedType $type): string
    {
        return match ($type) {
            ActivityFeedType::ThreadCreated => 'Yeni konu',
            ActivityFeedType::ForumPostCreated => 'Forum mesajı',
            ActivityFeedType::ForumPostReaction => 'Forum mesajı tepkisi',
            ActivityFeedType::ProfilePostCreated => 'Profil gönderisi',
            ActivityFeedType::ProfileCommentCreated => 'Profil yorumu',
            ActivityFeedType::ProfileReaction => 'Profil tepkisi',
            ActivityFeedType::UserJoined => 'Yeni üye',
            ActivityFeedType::MarketplaceListingCreated => 'Yeni marketplace kaynağı',
        };
    }

    private static function action(ActivityFeedEntry $entry, BasePath $basePath): ?string
    {
        return match ($entry->type) {
            ActivityFeedType::ThreadCreated => $basePath->prepend('/threads/' . rawurlencode($entry->subjectId->value())),
            ActivityFeedType::ForumPostCreated, ActivityFeedType::ForumPostReaction => $entry->threadId === null
                ? null
                : $basePath->prepend('/threads/' . rawurlencode($entry->threadId->value()) . '#post-' . rawurlencode($entry->subjectId->value())),
            ActivityFeedType::ProfilePostCreated, ActivityFeedType::ProfileReaction => $entry->profileOwnerUsername === null
                ? null
                : ProfileHtml::memberPath($basePath, $entry->profileOwnerUsername) . '#profile-post-' . rawurlencode($entry->subjectId->value()),
            ActivityFeedType::ProfileCommentCreated => $entry->profileOwnerUsername === null
                ? null
                : ProfileHtml::memberPath($basePath, $entry->profileOwnerUsername) . '#profile-post-' . rawurlencode($entry->profilePostId?->value() ?? ''),
            ActivityFeedType::UserJoined => $entry->profileOwnerUsername === null
                ? null
                : ProfileHtml::memberPath($basePath, $entry->profileOwnerUsername),
            ActivityFeedType::MarketplaceListingCreated => $basePath->prepend('/marketplace/listings/' . rawurlencode($entry->subjectId->value())),
        };
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
