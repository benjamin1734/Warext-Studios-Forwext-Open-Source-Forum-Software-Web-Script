<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Discovery\DatabaseForumPublicReader;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\Thread\ThreadPermission;
use Forwext\Core\Presence\OnlineUser;
use Forwext\Core\Presence\PresenceService;
use Forwext\Core\Profile\MemberRankingReader;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final readonly class ForumIndexHandler implements RequestHandlerInterface
{
    private const VIEW_PERMISSION = 'forum.view';

    public function __construct(
        private ForumNodeRepository $nodes,
        private DatabaseForumPublicReader $reader,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private PresenceService $presence,
        private BasePath $basePath,
        private MemberRankingReader $rankings,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        $allNodes = $this->nodes->all();
        $hierarchy = new ForumNodeHierarchy($allNodes);

        $forums = array_values(array_filter(
            $allNodes,
            fn (ForumNode $node): bool => $node->type() === ForumNodeType::Forum
                && $hierarchy->isDiscoverable($node->id())
                && $this->canViewIndexForum($actor, $node),
        ));

        $forumIds = array_map(static fn (ForumNode $node): EntityId => $node->id(), $forums);
        $summaries = $this->reader->forumSummaries($forumIds, $actor !== null);
        $recent = $this->reader->recentThreads($forumIds, 8, $actor !== null);
        $announcementForums = array_values(array_filter(
            $forums,
            static function (ForumNode $forum): bool {
                $identity = strtolower($forum->slug()->value() . ' ' . $forum->title());
                return str_contains($identity, 'duyuru')
                    || str_contains($identity, 'announcement')
                    || str_contains($identity, 'news');
            },
        ));
        $announcementForumIds = array_map(static fn (ForumNode $forum): EntityId => $forum->id(), $announcementForums);
        $announcements = $announcementForumIds === []
            ? []
            : $this->reader->recentThreads($announcementForumIds, 3, $actor !== null);

        $groups = $this->groups($hierarchy, $forums);
        $path = parse_url($request->uri(), PHP_URL_PATH);
        $routePath = is_string($path) && $path !== '' ? $this->basePath->strip($path) : null;
        $home = $routePath === '/';
        $showCommunityHero = $home || $routePath === '/forums';
        $english = SiteLanguage::current($request) === 'en';
        if ($actor !== null) {
            // The forum sidebar is server-rendered before the presence script
            // polls. Touch this same-origin page view so a returning member is
            // visible immediately, including within the 60-second write window.
            try {
                $this->presence->heartbeat($actor);
            } catch (\Throwable $failure) {
                error_log('Forwext forum page presence heartbeat unavailable (' . $failure::class . ').');
            }
        }
        $viewerHidden = false;
        if ($actor !== null) {
            try {
                $viewerHidden = $this->presence->visibility($actor) === \Forwext\Core\Presence\PresenceVisibility::Hidden;
            } catch (\Throwable $failure) {
                error_log('Forwext forum page presence visibility unavailable (' . $failure::class . ').');
            }
        }
        // Presence is filtered by each account's public/member visibility rules.
        // The JSON poll remains read-only so it cannot erase activity details.
        $onlineDirectory = $this->presence->onlineDirectory($actor !== null, 8, $actor);
        $onlineUsers = $onlineDirectory->users;
        $writableForums = $actor === null ? [] : array_values(array_filter(
            $forums,
            fn (ForumNode $forum): bool => $forum->forumSettings()?->allowNewThreads() === true
                && $this->authorizer->allows($actor, ThreadPermission::Create->key(), $forum->id()),
        ));
        $hero = '';
        if ($showCommunityHero) {
            $threads = 0;
            $posts = 0;
            foreach ($summaries as $summary) {
                $threads += $summary['thread_count'];
                $posts += $summary['post_count'];
            }
            $primaryAction = $actor === null
                ? '<a class="fx-btn fx-btn--primary" href="' . self::e($this->basePath->prepend('/register')) . '">' . ($english ? 'Join the community' : 'Topluluğa katıl') . ' <span aria-hidden="true">↗</span></a>'
                : $this->renderCreateMenu($writableForums, $english);
            $secondaryAction = $actor === null
                ? ''
                : '<a class="fx-btn" href="' . self::e($this->basePath->prepend('/activity/threads/new')) . '">' . ($english ? 'New threads' : 'Yeni konular') . ' <span aria-hidden="true">→</span></a>';
            $memberCount = $this->reader->activeMemberCount();
            $slides = [
                [
                    'eyebrow' => $english ? ($home ? 'KNOWLEDGE • COMMUNITY • FUTURE' : 'FORUM • COMMUNITY • CONVERSATION') : ($home ? 'BİLGİ • TOPLULUK • GELECEK' : 'FORUM • TOPLULUK • SOHBET'),
                    'title' => $english ? ($home ? 'A community that learns <span>and grows together.</span>' : 'A professional community <span>where ideas meet.</span>') : ($home ? 'Birlikte öğrenen <span>güçlü bir topluluk.</span>' : 'Fikirlerin buluştuğu <span>profesyonel topluluk.</span>'),
                    'intro' => $home
                        ? ($english ? 'Share knowledge, discover new ideas and build meaningful connections in the Forwext community.' : 'Bilgini paylaş, yeni fikirler keşfet ve Forwext topluluğunda anlamlı bağlantılar kur.')
                        : ($english ? 'Share knowledge, connect with experts and grow together in a modern, trusted community.' : 'Bilgini paylaş, uzmanlarla bağlantı kur ve birlikte geliş. Modern ve güvenilir bir topluluk deneyimi için doğru yerdesin.'),
                    'stats' => [
                        [$english ? 'Community members' : 'Topluluk üyesi', $memberCount],
                        [$english ? 'Active threads' : 'Aktif konu', $threads],
                        [$english ? 'Total posts' : 'Toplam mesaj', $posts],
                    ],
                ],
                [
                    'eyebrow' => $english ? 'DISCOVER • FOLLOW • JOIN' : 'KEŞFET • TAKİP ET • KATIL',
                    'title' => $english ? 'Discover the topics you care about <span>with ease.</span>' : 'İlgini çeken konuları <span>kolayca keşfet.</span>',
                    'intro' => $english ? 'Explore forums, join current discussions and follow new community posts.' : 'Forumları incele, güncel tartışmalara katıl ve topluluğun yeni paylaşımlarını takip et.',
                    'stats' => [
                        [$english ? 'Visible forums' : 'Görünür forum', count($forums)],
                        [$english ? 'Recent threads' : 'Son konu', count($recent)],
                        [$english ? 'Announcements' : 'Duyuru', count($announcements)],
                    ],
                ],
                [
                    'eyebrow' => $english ? 'SHARE • HELP • GROW' : 'PAYLAŞ • YARDIMLAŞ • GELİŞ',
                    'title' => $english ? 'Share your experience, <span>move forward together.</span>' : 'Deneyimini paylaş, <span>birlikte ilerle.</span>',
                    'intro' => $english ? 'Ask questions, share what you know and connect with people who share your interests.' : 'Sorularını sor, bildiklerini aktar ve ortak ilgi alanlarında yeni bağlantılar kur.',
                    'stats' => [
                        [$english ? 'Online now' : 'Şu an çevrimiçi', $onlineDirectory->available ? count($onlineUsers) : '—'],
                        [$english ? 'Community threads' : 'Topluluk konusu', $threads],
                        [$english ? 'Posts shared' : 'Paylaşılan mesaj', $posts],
                    ],
                ],
            ];
            $hero = '<section class="forum-home-hero" data-home-hero-carousel aria-label="' . ($english ? 'Discover the Forwext community' : 'Forwext topluluğu tanıtımı') . '" aria-roledescription="carousel">'
                . '<div class="forum-home-carousel-slides" data-home-carousel-slides aria-live="off">';
            foreach ($slides as $index => $slide) {
                $hero .= '<article class="forum-home-carousel-slide" data-home-carousel-slide role="group" aria-roledescription="slide" aria-label="'
                    . ($index + 1) . ' / ' . count($slides) . '"' . ($index === 0 ? '' : ' hidden') . '>'
                    . '<div class="forum-home-hero-copy"><p class="forum-home-eyebrow">' . self::e($slide['eyebrow']) . '</p>'
                    . '<h1 id="forum-home-title-' . ($index + 1) . '">' . $slide['title'] . '</h1>'
                    . '<p class="forum-home-intro">' . self::e($slide['intro']) . '</p>'
                    . '<div class="forum-home-hero-actions">' . $primaryAction . $secondaryAction
                    . '<a class="fx-btn forum-home-hero-secondary" href="' . self::e($this->basePath->prepend($home ? '/forums' : '/members')) . '">'
                    . ($english ? ($home ? 'Explore forums' : 'Explore members') : ($home ? 'Forumları keşfet' : 'Üyeleri keşfet'))
                    . ' <span aria-hidden="true">→</span></a></div></div>'
                    . '<dl class="forum-home-hero-stats" aria-label="Topluluk özeti">';
                foreach ($slide['stats'] as [$label, $value]) {
                    $hero .= '<div><dt>' . self::e($label) . '</dt><dd>' . number_format($value, 0, ',', '.') . '</dd></div>';
                }
                $hero .= '</dl></article>';
            }
            $hero .= '</div><div class="forum-home-carousel-controls" data-home-carousel-controls role="group" aria-label="' . ($english ? 'Introduction slide controls' : 'Tanıtım slaytı kontrolleri') . '" hidden>'
                . '<button type="button" data-home-carousel-previous aria-label="' . ($english ? 'Previous slide' : 'Önceki slayt') . '">‹</button>'
                . '<div class="forum-home-carousel-dots" data-home-carousel-dots role="group" aria-label="' . ($english ? 'Choose slide' : 'Slayt seç') . '"></div>'
                . '<button type="button" data-home-carousel-next aria-label="' . ($english ? 'Next slide' : 'Sonraki slayt') . '">›</button>'
                . '</div></section>';
        }
        $layoutClass = $home
            ? ' forum-home-layout--homepage' . (count($forums) <= 2 ? ' forum-home-layout--sparse' : '')
            : ' forum-home-layout--forums';
        $forumBreadcrumb = $home
            ? '<div class="forum-home-meta"><nav class="breadcrumbs" aria-label="Breadcrumb"><a href="' . self::e($this->basePath->prepend('/'))
                . '">Ana Sayfa</a><span class="sep" aria-hidden="true">›</span><a href="' . self::e($this->basePath->prepend('/forums'))
                . '">Forumlar</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Genel Bakış</span></nav>'
                . '<div class="forum-home-meta-actions"><span class="forum-home-community-status"><span aria-hidden="true">●</span> Forwext topluluğu</span>'
                . '<div class="forum-home-meta-share" data-forum-share><button type="button" data-forum-share-copy aria-label="Sayfa bağlantısını kopyala">Bağlantıyı kopyala</button>'
                . '<span data-forum-share-feedback role="status" aria-live="polite"></span></div></div></div>'
            : ($routePath === '/forums'
            ? '<div class="forum-home-meta"><nav class="breadcrumbs" aria-label="Breadcrumb"><a href="' . self::e($this->basePath->prepend('/'))
                . '">Ana Sayfa</a><span class="sep" aria-hidden="true">›</span><span aria-current="page">Forumlar</span></nav>'
                . '<div class="forum-home-meta-actions"><span class="forum-home-community-status"><span aria-hidden="true">●</span> Topluluk aktif</span></div></div>'
            : '');
        $moderationResult = $request->query()['moderation'] ?? null;
        $moderationNotice = $moderationResult === 'thread-deleted'
            ? '<div class="forum-notice" role="status">Konu kaldırıldı.</div>'
            : '';
        $body = $moderationNotice . $hero . $forumBreadcrumb
            . '<div class="forum-home-layout' . $layoutClass . '"><div class="forum-home-main">';
        $homeAfterLayout = '';
        if (!$showCommunityHero) {
            $body .= '<section class="forum-hero forum-page-head"><div>'
                . '<h1>Forumlar</h1><p>Topluluk kategorileri, forumlar ve son hareketler.</p></div>'
                . '<div class="forum-hero-actions">'
                . $this->renderCreateMenu($writableForums, $english)
                . ($actor === null ? '' : '<a class="fx-btn" href="' . self::e($this->basePath->prepend('/activity/threads/new')) . '">Yeni konular</a>')
                . '<a class="fx-btn" href="' . self::e($this->basePath->prepend('/search')) . '">Forumlarda ara</a>'
                . '</div></section>';
        }

        if ($groups === []) {
            $body .= '<section class="card forum-empty-state"><div class="forum-node-icon">◇</div>'
                . '<h2>Henüz görüntülenebilir forum yok</h2>'
                . '<p class="muted">Yönetim panelinden kategori ve forumlar oluşturulduğunda burada görünecek.</p></section>';
        } else {
            foreach ($groups as $group) {
                $body .= $this->renderGroup($group['key'], $group['title'], $group['description'], $group['forums'], $hierarchy, $summaries, $english);
            }
        }

        if ($home) {
            $homeAfterLayout = $this->renderFeaturedThreads($recent);
        }

        $monthlyLeaders = [];
        if ($home) {
            try {
                $monthlyLeaders = $this->rankings->topMonthlyMessages(3, 0, $actor !== null);
            } catch (\Throwable $failure) {
                error_log('Forwext homepage monthly member ranking unavailable (' . $failure::class . ').');
            }
        }
        $side = $this->renderAnnouncements($announcements, $announcementForums)
            . $this->renderStats($summaries) . $this->renderOnline($onlineUsers, $onlineDirectory->available, $viewerHidden)
            . ($home && $monthlyLeaders !== [] ? $this->renderMonthlyRanking($monthlyLeaders, $english) : '');
        $body .= '</div><aside class="forum-home-side" aria-label="Forum özeti">'
            . $side . '</aside></div>' . $homeAfterLayout;

        return Response::html(ProfileHtml::page(
            $home ? 'Ana Sayfa' : 'Forumlar',
            $body,
            $this->basePath,
            breadcrumbs: $home ? null : ($routePath === '/forums' ? new BreadcrumbTrail([]) : BreadcrumbTrail::page('Forumlar')),
            authenticated: $actor !== null,
            viewerId: $actor?->value(),
            staffAuthorizer: $this->authorizer,
            headAssets: '<script src="' . self::e($this->basePath->prepend('/assets/forum-categories.js')) . '" defer></script>'
                . '<script src="' . self::e($this->basePath->prepend('/assets/forum-home-share.js')) . '" defer></script>'
                . '<script src="' . self::e($this->basePath->prepend('/assets/forum-home-rotator.js')) . '" defer></script>',
        ))->withHeader('Cache-Control', $actor === null ? 'public, max-age=30' : 'private, no-store');
    }

    /** @param list<ForumNode> $forums */
    private function renderCreateMenu(array $forums, bool $english = false): string
    {
        if ($forums === []) {
            return '';
        }
        if (count($forums) === 1) {
            $forum = $forums[0];
            return '<a class="fx-btn fx-btn--primary" href="'
                . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()) . '/new-thread'))
                . '">' . ($english ? 'Create thread' : 'Konu oluştur') . '</a>';
        }

        $links = '';
        foreach ($forums as $forum) {
            $links .= '<a href="'
                . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()) . '/new-thread'))
                . '">' . self::e($forum->title()) . '</a>';
        }

        return '<details class="forum-create-menu"><summary class="fx-btn fx-btn--primary">'
            . ($english ? 'Create thread' : 'Konu oluştur') . ' <span aria-hidden="true">⌄</span></summary>'
            . '<div class="forum-create-options" aria-label="' . ($english ? 'Choose a forum for your thread' : 'Konu oluşturulacak forumu seçin') . '">' . $links
            . '</div></details>';
    }

    /** @param list<OnlineUser> $onlineUsers */
    private function renderOnline(array $onlineUsers, bool $available, bool $viewerHidden): string
    {
        $refreshUrl = self::e($this->basePath->prepend('/members/online?format=json'));
        $body = '<section class="card forum-side-card forum-side-card--online" data-online-members-widget'
            . ' data-online-members-url="' . $refreshUrl . '" data-online-members-limit="5">'
            . '<h2>Çevrimiçi üyeler</h2>'
            . '<div class="forum-side-online-list" data-online-members-list>';
        if (!$available) {
            $body .= '<p class="forum-side-copy">Çevrimiçi üye bilgisi şu anda alınamıyor. Daha sonra yeniden dene.</p>';
        } else {
            if ($viewerHidden) {
                $settingsUrl = self::e($this->basePath->prepend('/members/online'));
                $body .= '<p class="forum-side-copy forum-side-presence-notice" role="status">'
                    . 'Çevrimiçi görünürlüğün “Gizli”; bu nedenle listede görünmüyorsun. '
                    . '<a href="' . $settingsUrl . '">Görünürlük ayarını aç</a>.</p>';
            }
            if ($onlineUsers === []) {
                $body .= '<p class="forum-side-copy">Şu anda görünür çevrimiçi üye bulunmuyor.</p>';
            } else {
                foreach ($onlineUsers as $online) {
                    $memberPath = ProfileHtml::memberPath($this->basePath, $online->username);
                    // Let the avatar endpoint apply the exact same visibility policy as
                    // the profile page. A stale/missing directory hint should not hide
                    // a real avatar; unavailable or private media falls back to initials.
                    $avatar = '<span class="forum-online-avatar-frame"><img class="forum-recent-avatar" data-member-avatar-image src="'
                        . self::e($memberPath . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                        . '<span class="forum-recent-avatar forum-online-avatar-fallback" data-avatar-fallback aria-hidden="true">'
                        . ProfileHtml::initial($online->username) . '</span></span>';
                    $activity = $online->activityLabel ?? 'Şu anda çevrimiçi';
                    $body .= '<a href="' . self::e($memberPath) . '">' . $avatar
                        . '<span class="forum-online-user-copy"><strong>' . self::e($online->username) . '</strong>'
                        . '<small>' . self::e($activity) . '</small></span></a>';
                }
            }
        }
        $body .= '</div>';

        return $body . '<a href="' . self::e($this->basePath->prepend('/members/online'))
            . '">Tüm görünür çevrimiçi üyeler <span aria-hidden="true">→</span></a></section>';
    }

    /** @param list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> $members */
    private function renderMonthlyRanking(array $members, bool $english): string
    {
        $rankingUrl = self::e($this->basePath->prepend('/members/leaderboard?rank=messages&period=month'));
        $title = $english ? 'TOP POSTERS THIS MONTH' : 'BU AYIN EN ÇOK MESAJ ATANLARI';
        $html = '<section class="forum-monthly-ranking" aria-labelledby="forum-monthly-ranking-title"><header>'
            . '<h2 id="forum-monthly-ranking-title">' . $title . '</h2></header><ol>';
        if ($members === []) {
            $html .= '<li class="forum-monthly-ranking-empty">'
                . ($english ? 'Monthly member rankings will appear here.' : 'Bu ay mesaj gönderen üyeler burada listelenecek.')
                . '</li>';
        } else {
            foreach ($members as $member) {
                $username = $member['username'];
                $memberUrl = self::e(ProfileHtml::memberPath($this->basePath, $username));
                $count = number_format($member['post_count'], 0, ',', '.');
                $html .= '<li><a class="forum-monthly-ranking-avatar" href="' . $memberUrl . '" aria-label="'
                    . self::e($username) . '"><img data-member-avatar-image src="' . $memberUrl
                    . '/avatar" alt="" loading="lazy" decoding="async"><span data-avatar-fallback aria-hidden="true">'
                    . self::e(ProfileHtml::initial($username)) . '</span></a><div class="forum-monthly-ranking-member">'
                    . '<a class="forum-monthly-ranking-name" href="' . $memberUrl . '" data-member-hovercard-trigger data-member-username="'
                    . self::e($username) . '">' . self::e($username) . '</a><small>'
                    . ($english ? 'Posted this month' : 'Bu ay mesaj paylaştı') . '</small></div>'
                    . '<span class="forum-monthly-ranking-count" aria-label="' . $count . ' '
                    . ($english ? 'posts' : 'mesaj') . '">' . $count . '</span></li>';
            }
        }
        return $html . '</ol><a class="forum-monthly-ranking-more" href="' . $rankingUrl . '">'
            . ($english ? 'View full ranking' : 'Sıralamanın tamamını gör') . ' <span aria-hidden="true">→</span></a></section>';
    }

    private function canViewIndexForum(?EntityId $actor, ForumNode $node): bool
    {
        if ($actor === null) {
            return true;
        }

        return $this->authorizer->allows(
            $actor,
            PermissionKey::fromString(self::VIEW_PERMISSION),
            $node->id(),
        );
    }

    /**
     * @param list<ForumNode> $forums
     * @return list<array{key:string,title:string,description:string,forums:list<ForumNode>}>
     */
    private function groups(ForumNodeHierarchy $hierarchy, array $forums): array
    {
        $groups = [];
        foreach ($forums as $forum) {
            $trail = $hierarchy->breadcrumb($forum->id());
            $root = $trail[0] ?? $forum;
            if ($root->type() === ForumNodeType::Category) {
                $key = $root->id()->value();
                $title = $root->title();
                $description = $root->description();
            } else {
                $key = '__root_forums';
                $title = 'Forumlar';
                $description = 'Ana forum alanları';
            }

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'title' => $title,
                    'description' => $description,
                    'forums' => [],
                ];
            }
            $groups[$key]['forums'][] = $forum;
        }

        return array_values($groups);
    }

    /**
     * @param list<ForumNode> $forums
     * @param array<string,array{
     *   thread_count:int,post_count:int,latest_thread_id:?string,latest_thread_title:?string,
     *   latest_username:?string,latest_at:?string
     * }> $summaries
     */
    private function renderGroup(
        string $key,
        string $title,
        string $description,
        array $forums,
        ForumNodeHierarchy $hierarchy,
        array $summaries,
        bool $english,
    ): string {
        // Native <details> keeps category expansion usable with JavaScript
        // disabled; the stable category key only persists this UI preference.
        $html = '<details class="forum-category" data-forum-category-key="' . self::e($key)
            . '" open><summary class="forum-category-head"><div><h2>'
            . self::e($title) . '</h2>';
        if ($description !== '') {
            $html .= '<p>' . self::e($description) . '</p>';
        }
        $html .= '</div><span class="forum-category-count">' . number_format(count($forums), 0, ',', '.') . ' '
            . ($english ? 'forums' : 'forum') . '</span>'
            . '<svg class="forum-category-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="m5 9 7 7 7-7"/></svg></summary><div class="forum-node-list">';

        foreach ($forums as $forum) {
            $summary = $summaries[$forum->id()->value()] ?? [
                'thread_count' => 0,
                'post_count' => 0,
                'latest_thread_id' => null,
                'latest_thread_title' => null,
                'latest_username' => null,
                'latest_has_avatar' => false,
                'latest_at' => null,
            ];
            $forumUrl = $this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()));
            $trail = $hierarchy->breadcrumb($forum->id());
            $parents = array_slice($trail, 1, -1);
            $path = $parents === []
                ? ''
                : implode(' › ', array_map(static fn (ForumNode $node): string => $node->title(), $parents));

            $html .= '<article class="forum-node"><a class="forum-node-icon" href="' . self::e($forumUrl)
                . '" aria-label="' . self::e($forum->title()) . '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"'
                . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'
                . self::forumIconPath($forum->slug()->value()) . '"/></svg></a>'
                . '<div class="forum-node-main"><h3><a href="' . self::e($forumUrl) . '">'
                . self::e($forum->title()) . '</a></h3>';
            if ($forum->description() !== '') {
                $html .= '<p>' . self::e($forum->description()) . '</p>';
            }
            if ($path !== '') {
                $html .= '<div class="forum-node-path">' . self::e($path) . '</div>';
            }
            $html .= '</div><div class="forum-node-counts"><div><strong>'
                . number_format($summary['thread_count'], 0, ',', '.') . '</strong><span>' . ($english ? 'Threads' : 'Konu') . '</span></div><div><strong>'
                . number_format($summary['post_count'], 0, ',', '.') . '</strong><span>' . ($english ? 'Posts' : 'Mesaj') . '</span></div></div>'
                . '<div class="forum-node-last' . ($summary['latest_thread_id'] === null || $summary['latest_thread_title'] === null
                    ? ' forum-node-last--empty' : '') . '">' . $this->renderLatest($summary) . '</div></article>';
        }

        return $html . '</div></details>';
    }

    /**
     * @param array{
     *   latest_thread_id:?string,latest_thread_title:?string,latest_username:?string,latest_has_avatar:bool,latest_at:?string,
     *   thread_count:int,post_count:int
     * } $summary
     */
    private function renderLatest(array $summary): string
    {
        if ($summary['latest_thread_id'] === null || $summary['latest_thread_title'] === null) {
            return '<span class="muted">Henüz konu yok</span>';
        }

        $url = $this->basePath->prepend('/threads/' . rawurlencode($summary['latest_thread_id']));
        $username = $summary['latest_username'];
        $avatar = $username === null
            ? '<span class="forum-last-avatar" aria-hidden="true">?</span>'
            : '<a class="forum-last-avatar" data-member-hovercard-trigger data-member-username="' . self::e($username) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $username))
                . '" aria-label="' . self::e($username) . ' profili"><span class="forum-avatar-initial" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($username) . '</span>'
                . '<img src="' . self::e(ProfileHtml::memberPath($this->basePath, $username) . '/avatar')
                . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></a>';
        $user = $username === null
            ? ''
            : '<a class="forum-last-user" data-member-hovercard-trigger data-member-username="' . self::e($username) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $username))
                . '">' . self::e($username) . '</a>';
        $time = $summary['latest_at'] === null ? '' : self::e(self::date($summary['latest_at']));
        $metaHtml = $user === '' && $time === ''
            ? ''
            : '<span class="forum-last-meta">' . $user
                . ($user !== '' && $time !== '' ? '<span aria-hidden="true"> · </span>' : '')
                . $time . '</span>';

        return '<div class="forum-last-activity">' . $avatar . '<div class="forum-last-content">'
            . '<a class="forum-last-title" href="' . self::e($url) . '">'
            . self::e($summary['latest_thread_title']) . '</a>' . $metaHtml . '</div></div>';
    }

    /**
     * @param array<string,array{thread_count:int,post_count:int,latest_thread_id:?string,latest_thread_title:?string,latest_username:?string,latest_has_avatar:bool,latest_at:?string}> $summaries
     */
    private function renderStats(array $summaries): string
    {
        $threads = 0;
        $posts = 0;
        foreach ($summaries as $summary) {
            $threads += $summary['thread_count'];
            $posts += $summary['post_count'];
        }

        return '<section class="card forum-side-card forum-side-card--stats"><h2>Forum istatistikleri</h2>'
            . '<div class="forum-mini-stats"><div><strong>' . number_format(count($summaries), 0, ',', '.')
            . '</strong><span>Forum</span></div><div><strong>' . number_format($threads, 0, ',', '.')
            . '</strong><span>Konu</span></div><div><strong>' . number_format($posts, 0, ',', '.')
            . '</strong><span>Mesaj</span></div></div></section>';
    }

    /**
     * @param list<array{thread_id:string,forum_node_id:string,title:string,author_username:?string,author_has_avatar:bool,activity_at:string}> $recent
     */
    private function renderRecent(array $recent): string
    {
        $html = '<section class="card forum-side-card"><h2>Gündem</h2>';
        if ($recent === []) {
            return '<section class="card forum-side-card forum-side-card--empty"><h2>Gündem</h2>'
                . '<p class="forum-side-empty">Henüz görünür konu bulunmuyor.</p></section>';
        }

        $html .= '<div class="forum-recent-list">';
        foreach ($recent as $thread) {
            $url = $this->basePath->prepend('/threads/' . rawurlencode($thread['thread_id']));
            $username = $thread['author_username'];
            $avatar = $username === null
                ? '<span class="forum-recent-avatar" aria-hidden="true">?</span>'
                : '<a class="forum-recent-avatar" data-member-hovercard-trigger data-member-username="' . self::e($username) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $username))
                    . '" aria-label="' . self::e($username) . ' profili"><span class="forum-avatar-initial" data-avatar-fallback aria-hidden="true">'
                    . ProfileHtml::initial($username) . '</span>'
                    . '<img src="' . self::e(ProfileHtml::memberPath($this->basePath, $username) . '/avatar')
                    . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></a>';
            $author = $username === null
                ? ''
                : '<a class="forum-recent-user" data-member-hovercard-trigger data-member-username="' . self::e($username) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $username))
                    . '">' . self::e($username) . '</a>';
            $time = '<time datetime="' . self::e($thread['activity_at']) . '">'
                . self::e(self::date($thread['activity_at'])) . '</time>';

            $html .= '<div class="forum-recent-item">' . $avatar . '<div class="forum-recent-content">'
                . '<a class="forum-recent-title" href="' . self::e($url) . '">' . self::e($thread['title']) . '</a>'
                . '<span class="forum-recent-meta">' . $author
                . ($author === '' ? '' : '<span aria-hidden="true"> · </span>') . $time
                . '</span></div></div>';
        }

        return $html . '</div></section>';
    }

    /**
     * @param list<array{thread_id:string,forum_node_id:string,title:string,author_username:?string,author_has_avatar:bool,activity_at:string}> $announcements
     * @param list<ForumNode> $announcementForums
     */
    private function renderAnnouncements(array $announcements, array $announcementForums): string
    {
        $targetForum = $announcementForums[0] ?? null;
        $targetUrl = $targetForum === null
            ? $this->basePath->prepend('/forums')
            : $this->basePath->prepend('/forums/' . rawurlencode($targetForum->slug()->value()));
        $html = '<section class="card forum-side-card forum-side-announcements" aria-labelledby="forum-announcements-title">'
            . '<header class="forum-side-announcements-head"><h2 id="forum-announcements-title">Öne çıkan duyurular</h2>'
            . '<a href="' . self::e($targetUrl) . '">Tümü <span aria-hidden="true">→</span></a></header>';

        if ($announcements === []) {
            $message = $targetForum === null
                ? 'Duyuru forumu henüz oluşturulmamış.'
                : 'Henüz görünür duyuru paylaşılmamış.';
            return $html . '<p class="forum-side-announcements-empty">' . self::e($message) . '</p></section>';
        }

        $html .= '<div class="forum-announcement-list">';
        foreach ($announcements as $announcement) {
            $threadUrl = $this->basePath->prepend('/threads/' . rawurlencode($announcement['thread_id']));
            $author = $announcement['author_username'] === null
                ? 'Topluluk duyurusu'
                : self::e($announcement['author_username']);
            $html .= '<article class="forum-announcement-item"><span class="forum-announcement-icon" aria-hidden="true">✦</span>'
                . '<div><a href="' . self::e($threadUrl) . '">' . self::e($announcement['title']) . '</a>'
                . '<p>' . $author . ' <span aria-hidden="true">·</span> '
                . self::e(self::date($announcement['activity_at'])) . '</p></div></article>';
        }

        return $html . '</div></section>';
    }

    /** @param list<array{thread_id:string,forum_node_id:string,title:string,author_username:?string,author_has_avatar:bool,activity_at:string}> $recent */
    private function renderFeaturedThreads(array $recent): string
    {
        $html = '<section class="forum-home-featured" aria-labelledby="forum-home-featured-title">'
            . '<header><div><p class="forum-home-featured-eyebrow">TOPLULUKTAN</p>'
            . '<h2 id="forum-home-featured-title">Öne çıkan konular</h2>'
            . '<p>Toplulukta konuşulan güncel başlıklara göz at.</p></div>'
            . '<a href="' . self::e($this->basePath->prepend('/members/leaderboard?rank=messages&period=month')) . '">'
            . (SiteLanguage::currentFromGlobals() === 'en' ? 'Most posts this month' : 'Ayın en çok mesaj atanları')
            . ' <span aria-hidden="true">→</span></a></header>'
            . '<div class="forum-home-featured-grid">';
        foreach (array_slice($recent, 0, 3) as $thread) {
            $title = trim($thread['title']);
            $username = $thread['author_username'];
            $html .= '<article class="forum-home-featured-card"><span class="forum-home-featured-icon" aria-hidden="true">✳</span>'
                . '<div><a href="' . self::e($this->basePath->prepend('/threads/' . rawurlencode($thread['thread_id']))) . '">'
                . self::e($title) . '</a><p>' . ($username === null ? 'Topluluk üyesi' : self::e($username))
                . ' · ' . self::e(self::date($thread['activity_at'])) . '</p></div></article>';
        }
        if ($recent === []) {
            $html .= '<div class="forum-home-featured-empty" role="status"><span class="forum-home-featured-icon" aria-hidden="true">✳</span>'
                . '<div><strong>Henüz öne çıkan konu yok</strong>'
                . '<p>Toplulukta yeni konular paylaşıldıkça burada listelenecek.</p></div>'
                . '<a href="' . self::e($this->basePath->prepend('/forums')) . '">Forumları keşfet <span aria-hidden="true">→</span></a></div>';
        }
        return $html . '</div></section>';
    }

    private static function forumIconPath(string $slug): string
    {
        return match (true) {
            str_contains($slug, 'duyuru'), str_contains($slug, 'announcement') =>
                'M3 10v4h3l11 4V6L6 10H3Zm3 4 2 6h3l-2-5m8-6 4-2v8l-4-2',
            str_contains($slug, 'destek'), str_contains($slug, 'support'), str_contains($slug, 'yardim') =>
                'M9.1 9a3 3 0 1 1 5.8 1c-.7 1.5-2.9 2-2.9 4m0 3h.01M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Z',
            str_contains($slug, 'teknoloji'), str_contains($slug, 'yazilim'), str_contains($slug, 'development') =>
                'm8 8-4 4 4 4m8-8 4 4-4 4m-2-11-4 14',
            str_contains($slug, 'kariyer'), str_contains($slug, 'career') =>
                'M4 19v-5m5 5V9m5 10v-8m5 8V4M2 20h20',
            str_contains($slug, 'fikir'), str_contains($slug, 'proje'), str_contains($slug, 'idea'), str_contains($slug, 'project') =>
                'M9 18h6m-5 4h4m-2-20a7 7 0 0 0-4 12.7c.6.4 1 1.1 1 1.8h6c0-.7.4-1.4 1-1.8A7 7 0 0 0 12 2Z',
            str_contains($slug, 'market'), str_contains($slug, 'alisveris'), str_contains($slug, 'shop') =>
                'M3 4h2l2.2 11h11.2l2-7H6m3 12a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm8 0a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z',
            str_contains($slug, 'showcase'), str_contains($slug, 'tasarim'), str_contains($slug, 'yaratici') =>
                'M12 3a9 9 0 1 0 0 18h1.5a2.5 2.5 0 0 0 1.8-4.2 1.5 1.5 0 0 1 1.1-2.6H19a2 2 0 0 0 2-2A9 9 0 0 0 12 3ZM7.5 11h.01M10 7.5h.01M15 7.5h.01M17 11h.01',
            default => 'M4 4h16v12H8.6L4 20V4Zm2 2v9.8l1.9-1.8H18V6H6Z',
        };
    }

    private static function date(string $value): string
    {
        $timestamp = strtotime($value . ' UTC');
        return $timestamp === false ? $value : date('d.m.Y H:i', $timestamp);
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
