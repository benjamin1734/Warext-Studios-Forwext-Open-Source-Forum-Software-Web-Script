<?php

declare(strict_types=1);

namespace Forwext\App\Web\Search;

use DateTimeZone;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Search\Discovery\DiscoveryMode;
use Forwext\Core\Search\Discovery\DiscoveryThread;
use Forwext\Core\Forum\Stats\ForumStats;
use Forwext\Core\Profile\Activity\ActivityFeedEntry;
use Forwext\Core\Profile\Activity\ActivityFeedType;

final class ThreadDiscoveryHtml
{
    /** @param list<DiscoveryThread> $threads @param list<ActivityFeedEntry> $activities */
    public static function page(
        array $threads,
        DiscoveryMode $mode,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        DateTimeZone $timezone,
        ForumStats $stats,
        array $topMembers,
        int $onlineCount,
        array $activities = [],
        ?ActivityFeedType $selectedType = null,
        string $range = 'all',
    ): string {
        [$title, $description] = self::copy($mode);
        $hero = \Forwext\App\Web\Forum\ForumCommunityHeroHtml::render(
            $basePath,
            $title,
            $description,
            [
                ['label' => 'Topluluk üyesi', 'value' => $stats->activeMembers],
                ['label' => 'Aktif konu', 'value' => $stats->threads],
                ['label' => 'Toplam mesaj', 'value' => $stats->posts],
            ],
            true,
            '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
                . self::e($basePath->prepend('/search?tab=forum')) . '">İçerik ara</a></div>',
            [
                [
                    'eyebrow' => 'FORUM · KEŞİF · TOPLULUK',
                    'title' => $title,
                    'intro' => $description,
                    'stats' => [
                        ['label' => 'Topluluk üyesi', 'value' => $stats->activeMembers],
                        ['label' => 'Aktif konu', 'value' => $stats->threads],
                        ['label' => 'Toplam mesaj', 'value' => $stats->posts],
                    ],
                ],
                [
                    'eyebrow' => 'GÜNCEL · İLGİLİ · AÇIK',
                    'title' => 'Topluluğun gündemini takip et.',
                    'intro' => 'Yeni konuları ve son hareketleri görüntüleme iznin olan forumlarda incele.',
                    'stats' => [
                        ['label' => 'Görüntülenebilir üye', 'value' => $stats->activeMembers],
                        ['label' => 'Forum konusu', 'value' => $stats->threads],
                        ['label' => 'Paylaşılan mesaj', 'value' => $stats->posts],
                    ],
                ],
                [
                    'eyebrow' => 'ARA · OKU · KATIL',
                    'title' => 'Sıradaki konuşmayı keşfet.',
                    'intro' => 'İlgini çeken tartışmaya geç, yanıtları oku ve topluluğa katkıda bulun.',
                    'stats' => [
                        ['label' => 'Üye', 'value' => $stats->activeMembers],
                        ['label' => 'Açık konu', 'value' => $stats->threads],
                        ['label' => 'Toplam katkı', 'value' => $stats->posts],
                    ],
                ],
            ],
        );
        $body = '<section class="thread-discovery discovery-page">'
            . '<div class="thread-discovery-layout"><div class="thread-discovery-main">'
            . ($mode === DiscoveryMode::RecentActivity ? self::activityTypeFilters($selectedType, $range, $basePath) : '')
            . '<section class="surface-panel thread-discovery-panel" aria-label="Topluluk etkinlikleri">'
            . '<div class="thread-discovery-list">' . ($mode === DiscoveryMode::RecentActivity
                ? self::activityRows($activities, $basePath, $timezone)
                : self::rows($threads, $basePath, $timezone, $mode)) . '</div>'
            . self::pagination($mode, $page, $hasMore, $basePath, $selectedType, $range)
            . '</section></div><aside class="thread-discovery-sidebar" aria-label="Etkinlik araçları">'
            . ($mode === DiscoveryMode::RecentActivity ? self::activityRangeFilter($selectedType, $range, $basePath) : '')
            . self::filterPanel($mode, $basePath) . self::statsPanel($stats, $onlineCount)
            . self::topMembersPanel($topMembers, $basePath)
            . '</aside></div></section>';

        $body = $hero . $body;

        return ProfileHtml::page(
            $title,
            $body,
            $basePath,
            authenticated: true,
        );
    }

    /** @param list<ActivityFeedEntry> $activities */
    private static function activityRows(array $activities, BasePath $basePath, DateTimeZone $timezone): string
    {
        if ($activities === []) {
            return '<div class="surface-empty"><strong>Bu zaman aralığında etkinlik yok.</strong>'
                . '<span>Filtreyi genişletebilir veya daha sonra yeniden göz atabilirsin.</span></div>';
        }
        $html = '';
        foreach ($activities as $entry) {
            $actor = $entry->actorUsername;
            $actorLink = $actor === null
                ? '<span class="thread-discovery-author-fallback">Bir topluluk üyesi</span>'
                : '<a class="thread-discovery-author" data-member-hovercard-trigger data-member-username="'
                    . self::e($actor) . '" href="' . self::e(ProfileHtml::memberPath($basePath, $actor)) . '">'
                    . self::e($actor) . '</a>';
            $avatar = $actor === null
                ? '<span class="thread-discovery-avatar" aria-hidden="true">✦</span>'
                : '<a class="thread-discovery-avatar-link" data-member-hovercard-trigger data-member-username="'
                    . self::e($actor) . '" href="' . self::e(ProfileHtml::memberPath($basePath, $actor))
                    . '" aria-label="' . self::e($actor) . ' profili">'
                    . self::memberAvatar($actor, $basePath) . '</a>';
            [$event, $target, $preview] = self::activityCopy($entry, $basePath);
            $time = $entry->occurredAt->setTimezone($timezone);
            $targetHtml = $target === null
                ? '<span class="thread-activity-target">' . self::e($event) . '</span>'
                : '<a class="thread-activity-target" href="' . self::e($target) . '">' . self::e($event) . ' →</a>';
            $html .= '<article class="thread-discovery-row thread-activity-row">'
                . '<div class="thread-discovery-avatar-wrap">' . $avatar . '</div>'
                . '<div class="thread-discovery-main"><div class="thread-discovery-event-line">' . $actorLink . ' '
                . '<span>' . self::e($event) . '</span></div>'
                . ($preview === '' ? '' : '<p class="thread-activity-preview">' . self::e($preview) . '</p>')
                . '<div class="thread-discovery-meta"><time datetime="' . self::e($entry->occurredAt->format(DATE_ATOM)) . '">'
                . self::e($time->format('d.m.Y H:i')) . '</time>' . $targetHtml . '</div></div></article>';
        }
        return $html;
    }

    /** @return array{0:string,1:?string,2:string} */
    private static function activityCopy(ActivityFeedEntry $entry, BasePath $basePath): array
    {
        $thread = $entry->threadId?->value();
        $post = $entry->subjectId->value();
        $owner = $entry->profileOwnerUsername;
        $profile = $owner === null ? null : ProfileHtml::memberPath($basePath, $owner) . '#activity';
        return match ($entry->type) {
            ActivityFeedType::ThreadCreated => ['yeni bir konu açtı', $basePath->prepend('/threads/' . rawurlencode($post)), $entry->summary],
            ActivityFeedType::ForumPostCreated => ['bir konuya yanıt verdi', $thread === null ? null : $basePath->prepend('/threads/' . rawurlencode($thread) . '#post-' . rawurlencode($post)), $entry->summary],
            ActivityFeedType::ForumPostReaction => [self::reactionCopy($entry->summary) . ' tepkisi bıraktı', $thread === null ? null : $basePath->prepend('/threads/' . rawurlencode($thread) . '#post-' . rawurlencode($post)), ''],
            ActivityFeedType::ProfilePostCreated => ['bir profil gönderisi paylaştı', $profile === null ? null : ProfileHtml::memberPath($basePath, $owner) . '#profile-post-' . rawurlencode($entry->subjectId->value()), $entry->summary],
            ActivityFeedType::ProfileCommentCreated => ['bir profil gönderisine yorum yaptı', $profile === null ? null : ProfileHtml::memberPath($basePath, $owner) . '#profile-post-' . rawurlencode($entry->profilePostId?->value() ?? ''), $entry->summary],
            ActivityFeedType::ProfileReaction => [self::reactionCopy($entry->summary) . ' tepkisi bıraktı', $profile === null ? null : ProfileHtml::memberPath($basePath, $owner) . '#profile-post-' . rawurlencode($entry->subjectId->value()), ''],
            ActivityFeedType::UserJoined => ['topluluğa katıldı', $profile, ''],
            ActivityFeedType::MarketplaceListingCreated => ['kaynak yayımladı', $basePath->prepend('/marketplace/listings/' . rawurlencode($entry->subjectId->value())), $entry->summary],
        };
    }

    private static function reactionCopy(string $label): string
    {
        return match (mb_strtolower(trim($label), 'UTF-8')) {
            'like', 'beğen', 'beğen' => 'Beğeni',
            'love', 'sevgi' => 'Sevgi',
            'haha' => 'Haha',
            'wow', 'vay' => 'Şaşkınlık',
            'sad', 'üzgün' => 'Üzüntü',
            'angry', 'kızgın' => 'Kızgınlık',
            default => $label === '' ? 'Bir' : $label,
        };
    }

    private static function activityTypeFilters(?ActivityFeedType $selectedType, string $range, BasePath $basePath): string
    {
        $filters = [[null, 'Tüm hareketler'], [ActivityFeedType::ThreadCreated, 'Konular'], [ActivityFeedType::ForumPostCreated, 'Yanıtlar'],
            [ActivityFeedType::ForumPostReaction, 'Mesaj tepkileri'], [ActivityFeedType::ProfilePostCreated, 'Profil gönderileri'],
            [ActivityFeedType::ProfileCommentCreated, 'Yorumlar'], [ActivityFeedType::ProfileReaction, 'Profil tepkileri'],
            [ActivityFeedType::UserJoined, 'Yeni üyeler'], [ActivityFeedType::MarketplaceListingCreated, 'Yeni kaynaklar']];
        $html = '<nav class="thread-activity-types" aria-label="İçerik türü filtresi">';
        foreach ($filters as [$type, $label]) {
            $query = ['range' => $range];
            if ($type !== null) $query['type'] = $type->value;
            $current = $selectedType === $type;
            $html .= '<a' . ($current ? ' aria-current="true" class="is-current"' : '') . ' href="'
                . self::e($basePath->prepend('/whats-new' . ($query === ['range' => 'all'] ? '' : '?' . http_build_query($query))))
                . '">' . self::e($label) . '</a>';
        }
        return $html . '</nav>';
    }

    private static function activityRangeFilter(?ActivityFeedType $selectedType, string $range, BasePath $basePath): string
    {
        $typeOptions = '<option value="">Tüm hareket türleri</option>';
        foreach (ActivityFeedType::cases() as $type) {
            $typeOptions .= '<option value="' . self::e($type->value) . '"' . ($selectedType === $type ? ' selected' : '') . '>'
                . self::e(self::activityTypeLabel($type)) . '</option>';
        }
        $rangeOptions = '';
        foreach (['all' => 'Her zaman', '24h' => 'Son 24 saat', '7d' => 'Son 7 gün', '30d' => 'Son 30 gün'] as $value => $label) {
            $rangeOptions .= '<option value="' . $value . '"' . ($range === $value ? ' selected' : '') . '>' . $label . '</option>';
        }
        return '<section class="surface-panel thread-discovery-side-card thread-activity-range"><header><h2>Akışı filtrele</h2></header>'
            . '<form method="get" action="' . self::e($basePath->prepend('/whats-new')) . '">'
            . '<label for="activity-type">İçerik türü</label><select id="activity-type" name="type">' . $typeOptions . '</select>'
            . '<label for="activity-range">Zaman aralığı</label><select id="activity-range" name="range">' . $rangeOptions . '</select>'
            . '<button class="fx-btn fx-btn--primary" type="submit">Filtreleri uygula</button></form></section>';
    }

    private static function activityTypeLabel(ActivityFeedType $type): string
    {
        return match ($type) {
            ActivityFeedType::ThreadCreated => 'Yeni konular',
            ActivityFeedType::ForumPostCreated => 'Forum yanıtları',
            ActivityFeedType::ForumPostReaction => 'Mesaj tepkileri',
            ActivityFeedType::ProfilePostCreated => 'Profil gönderileri',
            ActivityFeedType::ProfileCommentCreated => 'Profil yorumları',
            ActivityFeedType::ProfileReaction => 'Profil tepkileri',
            ActivityFeedType::UserJoined => 'Yeni üyeler',
            ActivityFeedType::MarketplaceListingCreated => 'Marketplace kaynakları',
        };
    }

    public static function authenticationRequired(BasePath $basePath): string
    {
        $body = '<section class="thread-discovery discovery-page"><div class="surface-panel surface-empty">'
            . '<h1>Oturum gerekli</h1><p>Yeni ve kişisel içerik akışlarını görmek için giriş yapmalısın.</p>'
            . '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login')) . '">Giriş yap</a>'
            . '</div></section>';
        $body = \Forwext\App\Web\Forum\ForumCommunityHeroHtml::render($basePath, 'Yeni konuları keşfet.', 'Topluluğun güncel paylaşımlarına katıl.') . $body;

        return ProfileHtml::page('Neler yeni?', $body, $basePath);
    }

    public static function permissionDenied(BasePath $basePath): string
    {
        $body = '<section class="thread-discovery discovery-page"><div class="surface-panel surface-empty">'
            . '<h1>Bu akışa erişilemiyor</h1><p>Hesabının içerik keşfi izni bu görünüm için yeterli değil.</p>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/activity')) . '">Son hareketliliğe dön</a>'
            . '</div></section>';
        $body = \Forwext\App\Web\Forum\ForumCommunityHeroHtml::render($basePath, 'Yeni konuları keşfet.', 'Topluluğun güncel paylaşımlarına katıl.') . $body;

        return ProfileHtml::page('Neler yeni?', $body, $basePath, authenticated: true);
    }

    /** @param list<DiscoveryThread> $threads */
    private static function rows(array $threads, BasePath $basePath, DateTimeZone $timezone, DiscoveryMode $mode): string
    {
        if ($threads === []) {
            return '<div class="surface-empty"><strong>Bu akışta içerik yok.</strong>'
                . '<span>Erişebildiğin forumlarda uygun bir konu oluştuğunda burada görünecek.</span></div>';
        }

        $html = '';
        foreach ($threads as $thread) {
            $href = $basePath->prepend('/threads/' . rawurlencode($thread->threadId->value()));
            $created = $thread->createdAt->setTimezone($timezone);
            $activity = $thread->activityAt->setTimezone($timezone);
            $badges = '';
            if ($thread->unread) {
                $badges .= '<span class="thread-discovery-badge is-unread">Okunmamış</span>';
            }
            if ($thread->featured) {
                $badges .= '<span class="thread-discovery-badge">Öne çıkan</span>';
            }

            $author = $thread->authorUsername === null
                ? '<span class="thread-discovery-author-fallback">Bir topluluk üyesi</span>'
                : '<a class="thread-discovery-author" data-member-hovercard-trigger data-member-username="'
                    . self::e($thread->authorUsername) . '" href="' . self::e(ProfileHtml::memberPath($basePath, $thread->authorUsername))
                    . '">' . self::e($thread->authorUsername) . '</a>';
            $avatar = $thread->authorUsername === null
                ? '<span class="thread-discovery-avatar" aria-hidden="true">✦</span>'
                : '<a class="thread-discovery-avatar-link" data-member-hovercard-trigger data-member-username="'
                    . self::e($thread->authorUsername) . '" href="' . self::e(ProfileHtml::memberPath($basePath, $thread->authorUsername))
                    . '" aria-label="' . self::e($thread->authorUsername) . ' profili">'
                    . self::memberAvatar($thread->authorUsername, $basePath) . '</a>';
            $eventText = $mode === DiscoveryMode::New ? 'yeni bir konu başlattı' : 'başlattığı konuda yeni etkinlik var';
            $forum = $thread->forumTitle === '' ? '' : '<span class="thread-discovery-forum">' . self::e($thread->forumTitle) . '</span>';

            $html .= '<article class="thread-discovery-row' . ($thread->unread ? ' is-unread' : '') . '">'
                . '<div class="thread-discovery-avatar-wrap">' . $avatar . '</div>'
                . '<div class="thread-discovery-main"><div class="thread-discovery-event-line">' . $author . ' '
                . '<span>' . self::e($eventText) . '</span></div>'
                . '<div class="thread-discovery-badges">' . $badges . '</div>'
                . '<h2><a href="' . self::e($href) . '">' . self::e($thread->title) . '</a></h2>'
                . '<div class="thread-discovery-meta">' . $forum . '<span>Oluşturuldu '
                . '<time datetime="' . self::e($thread->createdAt->format(DATE_ATOM)) . '">'
                . self::e($created->format('d.m.Y H:i')) . '</time></span>'
                . '<span>Son hareket <time datetime="' . self::e($thread->activityAt->format(DATE_ATOM)) . '">'
                . self::e($activity->format('d.m.Y H:i')) . '</time></span></div></div>'
                . '<div class="thread-discovery-stats"><div><strong>' . $thread->replyCount()
                . '</strong><span>Yanıt</span></div><div><strong>' . $thread->recentPostCount
                . '</strong><span>7 gün</span></div></div></article>';
        }

        return $html;
    }

    private static function filterPanel(DiscoveryMode $mode, BasePath $basePath): string
    {
        $items = [
            ['Tüm etkinlikler', DiscoveryMode::RecentActivity, '/whats-new'],
            ['Yeni konular', DiscoveryMode::New, '/whats-new/new'],
            ['Okunmamış', DiscoveryMode::Unread, '/whats-new/unread'],
            ['Gündem', DiscoveryMode::Trending, '/whats-new/trending'],
            ['Öne çıkanlar', DiscoveryMode::Featured, '/whats-new/featured'],
            ['Yanıtsız', DiscoveryMode::NoReplies, '/whats-new/no-replies'],
            ['Konularım', DiscoveryMode::StartedByViewer, '/whats-new/mine'],
            ['Katıldıklarım', DiscoveryMode::ParticipatedByViewer, '/whats-new/participated'],
        ];
        $links = '';
        foreach ($items as [$label, $itemMode, $path]) {
            $current = $mode === $itemMode;
            $links .= '<a class="thread-discovery-filter-link' . ($current ? ' is-current' : '') . '"'
                . ($current ? ' aria-current="page"' : '') . ' href="' . self::e($basePath->prepend($path)) . '">'
                . '<span>' . self::e($label) . '</span><span aria-hidden="true">→</span></a>';
        }
        return '<section class="surface-panel thread-discovery-side-card"><header><h2>Etkinlik filtreleri</h2>'
            . '<span aria-hidden="true">✳</span></header><div class="thread-discovery-filter-list">' . $links . '</div></section>';
    }

    private static function statsPanel(ForumStats $stats, int $onlineCount): string
    {
        $rows = [
            ['Toplam konular', $stats->threads],
            ['Toplam mesajlar', $stats->posts],
            ['Toplam üyeler', $stats->activeMembers],
            ['Şu anda çevrimiçi', $onlineCount],
        ];
        $html = '';
        foreach ($rows as [$label, $value]) {
            $html .= '<div><dt>' . self::e($label) . '</dt><dd>' . number_format($value, 0, ',', '.') . '</dd></div>';
        }
        return '<section class="surface-panel thread-discovery-side-card"><header><h2>Topluluk istatistikleri</h2>'
            . '<span aria-hidden="true">▥</span></header><dl class="thread-discovery-stat-list">' . $html . '</dl></section>';
    }

    /** @param list<array{user_id:string,username:string,post_count:int}> $members */
    private static function topMembersPanel(array $members, BasePath $basePath): string
    {
        $rows = '';
        foreach ($members as $index => $member) {
            $path = ProfileHtml::memberPath($basePath, $member['username']);
            $rows .= '<li><span class="thread-discovery-rank">' . ($index + 1) . '</span>'
                . '<a data-member-hovercard-trigger data-member-username="' . self::e($member['username'])
                . '" href="' . self::e($path) . '">' . self::memberAvatar($member['username'], $basePath)
                . '<span><strong>' . self::e($member['username'])
                . '</strong><small>' . number_format($member['post_count'], 0, ',', '.') . ' mesaj</small></span></a></li>';
        }
        if ($rows === '') {
            $rows = '<li class="thread-discovery-empty-member">Henüz görünür mesaj hareketi yok.</li>';
        }
        return '<section class="surface-panel thread-discovery-side-card"><header><h2>En aktif üyeler</h2><a href="'
            . self::e($basePath->prepend('/members')) . '">Tümü →</a></header><ol class="thread-discovery-member-list">'
            . $rows . '</ol></section>';
    }

    private static function memberAvatar(string $username, BasePath $basePath): string
    {
        $src = self::e(ProfileHtml::memberPath($basePath, $username) . '/avatar');
        return '<span class="thread-discovery-avatar thread-discovery-avatar--member" aria-hidden="true">'
            . '<span class="thread-discovery-avatar-fallback" data-avatar-fallback>' . ProfileHtml::initial($username) . '</span>'
            . '<img data-member-avatar-image src="' . $src . '" alt="" loading="lazy" decoding="async"></span>';
    }

    private static function pagination(
        DiscoveryMode $mode,
        int $page,
        bool $hasMore,
        BasePath $basePath,
        ?ActivityFeedType $selectedType = null,
        string $range = 'all',
    ): string {
        if ($page === 1 && !$hasMore) {
            return '';
        }

        $modePath = match ($mode) {
            DiscoveryMode::New => 'new',
            DiscoveryMode::Unread => 'unread',
            DiscoveryMode::Trending => 'trending',
            DiscoveryMode::Featured => 'featured',
            DiscoveryMode::NoReplies => 'no-replies',
            DiscoveryMode::StartedByViewer => 'mine',
            DiscoveryMode::ParticipatedByViewer => 'participated',
            DiscoveryMode::RecentActivity => 'recent',
        };
        $base = $basePath->prepend('/whats-new/' . $modePath);
        $query = [];
        if ($selectedType !== null) $query['type'] = $selectedType->value;
        if ($range !== 'all') $query['range'] = $range;
        $suffix = $query === [] ? '' : '&' . http_build_query($query);
        $html = '<nav class="surface-pagination" aria-label="Konu keşif sayfaları">';
        if ($page > 1) {
            $html .= '<a class="fx-btn" href="' . self::e($base . '?page=' . ($page - 1) . $suffix) . '">Önceki</a>';
        }
        $html .= '<span aria-current="page">Sayfa ' . $page . '</span>';
        if ($hasMore) {
            $html .= '<a class="fx-btn fx-btn--primary" href="' . self::e($base . '?page=' . ($page + 1) . $suffix)
                . '">Sonraki</a>';
        }

        return $html . '</nav>';
    }

    /** @return array{0:string,1:string} */
    private static function copy(DiscoveryMode $mode): array
    {
        return match ($mode) {
            DiscoveryMode::New => ['Yeni konular', 'Erişebildiğin forumlarda en son açılan konular.'],
            DiscoveryMode::Unread => ['Okunmamış konular', 'Okuma durumuna göre henüz görmediğin veya yeni yanıt alan konular.'],
            DiscoveryMode::Trending => ['Gündemdeki konular', 'Son yedi gündeki görünür mesaj hareketine göre öne çıkan konular.'],
            DiscoveryMode::Featured => ['Öne çıkan konular', 'Forum yönetiminin öne çıkardığı görünür konular.'],
            DiscoveryMode::NoReplies => ['Yanıtsız konular', 'Henüz yanıt almamış görünür konular.'],
            DiscoveryMode::StartedByViewer => ['Başlattığım konular', 'Senin açtığın ve hâlâ erişebildiğin konular.'],
            DiscoveryMode::ParticipatedByViewer => ['Katıldığım konular', 'Açtığın veya görünür bir mesaj yazdığın konular.'],
            DiscoveryMode::RecentActivity => ['Son hareketlilik', 'Forum ve profil alanlarında erişebildiğin yeni topluluk hareketleri.'],
        };
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
