<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Discovery\DatabaseForumPublicReader;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeSlug;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\State\DatabaseDiscussionStateRepository;
use Forwext\Core\Forum\Thread\ThreadPermission;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;

final readonly class ForumViewHandler implements RequestHandlerInterface
{
    private const VIEW_PERMISSION = 'forum.view';

    public function __construct(
        private ForumNodeRepository $nodes,
        private DatabaseForumPublicReader $reader,
        private DatabaseDiscussionStateRepository $discussionState,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $slug = $this->slug($request);
        if ($slug === null) {
            return Response::text('Not Found', 404);
        }

        $node = $this->nodes->findBySlug($slug);
        if ($node === null || $node->type() !== ForumNodeType::Forum) {
            return Response::text('Not Found', 404);
        }

        $actor = $this->viewers->resolve($request);
        $csrfToken = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        $hierarchy = new ForumNodeHierarchy($this->nodes->all());
        if (!$this->canView($actor, $hierarchy, $node)) {
            return Response::text($actor === null ? 'Not Found' : 'Forbidden', $actor === null ? 404 : 403)
                ->withHeader('Cache-Control', 'no-store');
        }

        $page = $this->page($request);
        $sort = $request->query()['sort'] ?? 'recent';
        if (!is_string($sort) || !in_array($sort, ['recent', 'created', 'popular', 'unanswered', 'solved'], true)) {
            return Response::text('Bad Request', 400)->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $perPage = $node->forumSettings()?->threadsPerPage() ?? 30;
        $perPage = max(1, min(100, $perPage));
        $threads = $this->reader->threads($node->id(), $page, $perPage, $sort, $actor !== null);
        if ($page > $threads['pages'] && $threads['total'] > 0) {
            return Response::text('Not Found', 404);
        }

        $unread = [];
        if ($actor !== null && $threads['rows'] !== []) {
            $threadIds = [];
            foreach ($threads['rows'] as $threadRow) {
                $threadIds[] = EntityId::fromString($threadRow['thread_id']);
            }
            $unread = array_fill_keys($this->discussionState->unreadThreadIds($actor, $threadIds), true);
        }

        $metrics = $this->reader->forumMetrics($node->id());
        $activeContributors = $this->reader->activeForumContributors($node->id(), viewerAuthenticated: $actor !== null);
        $relatedForums = array_values(array_filter(
            $hierarchy->navigationChildren($node->parentId()),
            fn (ForumNode $forum): bool => !$forum->id()->equals($node->id())
                && $forum->type() === ForumNodeType::Forum
                && $this->canView($actor, $hierarchy, $forum),
        ));
        $relatedSummaries = $this->reader->forumSummaries(array_map(
            static fn (ForumNode $forum): EntityId => $forum->id(),
            array_slice($relatedForums, 0, 4),
        ), $actor !== null);
        $forumSearch = $this->basePath->prepend('/search') . '?forum=' . rawurlencode($node->id()->value());
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            $node->title(),
            $node->description() !== ''
                ? $node->description()
                : 'Toplulukla fikirlerini paylaş, sorular sor ve yeni konuları keşfet.',
            [
                ['label' => 'Konu', 'value' => $metrics['thread_count']],
                ['label' => 'Mesaj', 'value' => $metrics['post_count']],
                ['label' => 'Üye', 'value' => $metrics['member_count']],
            ],
            pageHeading: true,
            slides: [
                [
                    'eyebrow' => 'FORUM · TOPLULUK',
                    'title' => $node->title(),
                    'intro' => $node->description() !== ''
                        ? $node->description()
                        : 'Toplulukla fikirlerini paylaş, sorular sor ve yeni konuları keşfet.',
                    'stats' => [
                        ['label' => 'Konu', 'value' => $metrics['thread_count']],
                        ['label' => 'Mesaj', 'value' => $metrics['post_count']],
                        ['label' => 'Üye', 'value' => $metrics['member_count']],
                    ],
                ],
                [
                    'eyebrow' => 'SOR · PAYLAŞ · TARTIŞ',
                    'title' => 'Fikirlerini toplulukla paylaş.',
                    'intro' => 'Yeni bir konu aç, sorularını sor ve bu forumdaki güncel konuşmalara katıl.',
                    'stats' => [
                        ['label' => 'Açık konu', 'value' => $metrics['thread_count']],
                        ['label' => 'Toplam mesaj', 'value' => $metrics['post_count']],
                        ['label' => 'Katkı sağlayan üye', 'value' => $metrics['member_count']],
                    ],
                ],
                [
                    'eyebrow' => 'KEŞFET · ÖĞREN · KATIL',
                    'title' => 'Sana uygun konuşmayı bul.',
                    'intro' => 'Forum başlıklarını incele, yanıtları takip et ve deneyimini diğer üyelerle paylaş.',
                    'stats' => [
                        ['label' => 'Forum konusu', 'value' => $metrics['thread_count']],
                        ['label' => 'Paylaşılan mesaj', 'value' => $metrics['post_count']],
                        ['label' => 'Topluluk üyesi', 'value' => $metrics['member_count']],
                    ],
                ],
            ],
        );
        $breadcrumbs = $this->breadcrumbs($hierarchy, $node);
        $topicAction = '';
        if ($this->canCreateThread($actor, $node)) {
            $topicAction = '<a class="fx-btn fx-btn--primary forum-topic-create" href="'
                . self::e($this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value()) . '/new-thread'))
                . '"><span aria-hidden="true">＋</span> Yeni konu aç</a>';
        } elseif ($actor === null) {
            $topicAction = '<a class="fx-btn fx-btn--primary forum-topic-create" href="'
                . self::e($this->basePath->prepend('/login'))
                . '"><span aria-hidden="true">＋</span> Giriş yapıp konu aç</a>';
        }
        $body = $hero . '<div class="forum-topic-context">' . $this->breadcrumbMarkup($breadcrumbs)
            . $topicAction . '</div><div class="forum-topic-layout"><div class="forum-topic-main">';
        if ($actor !== null) {
            $body .= '<div class="forum-topic-toolbar" aria-label="Forum işlemleri">';
        }
        if ($actor !== null && is_string($csrfToken) && $csrfToken !== '') {
            $body .= DiscussionWatchHtml::form(
                $this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value()) . '/watch'),
                $csrfToken,
                $this->discussionState->forumWatch($actor, $node->id()),
            );
            $body .= DiscussionWatchHtml::markForumReadForm(
                $this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value()) . '/mark-read'),
                $csrfToken,
            );
        }
        if ($actor !== null) {
            $body .= '</div>';
        }

        if (($request->query()['watch'] ?? null) === 'updated') {
            $body .= '<div class="forum-notice">Forum takip tercihin güncellendi.</div>';
        }
        if (($request->query()['read'] ?? null) === 'marked') {
            $body .= '<div class="forum-notice">Forum okundu olarak işaretlendi.</div>';
        }

        if (($request->query()['submitted'] ?? null) === '1') {
            $body .= '<div class="forum-notice">Konunuz gönderildi ve moderasyon onayı bekliyor.</div>';
        }
        if (($request->query()['attachment_warning'] ?? null) === '1') {
            $body .= '<div class="forum-notice forum-notice--warning">Konu gönderildi ancak bir veya daha fazla dosya mesaja bağlanamadı. Onaydan sonra dosyayı yeniden ekleyebilirsiniz.</div>';
        }

        $children = array_values(array_filter(
            $hierarchy->navigationChildren($node->id()),
            fn (ForumNode $child): bool => $child->type() === ForumNodeType::Forum
                && $this->canView($actor, $hierarchy, $child),
        ));
        if ($children !== []) {
            $body .= '<section class="card forum-subforums"><h2>Alt forumlar</h2><div>';
            foreach ($children as $child) {
                $body .= '<a href="' . self::e($this->basePath->prepend('/forums/' . rawurlencode($child->slug()->value())))
                    . '"><strong>' . self::e($child->title()) . '</strong>'
                    . ($child->description() === '' ? '' : '<span>' . self::e($child->description()) . '</span>')
                    . '</a>';
            }
            $body .= '</div></section>';
        }

        $body .= '<section class="forum-thread-panel"><nav class="forum-thread-tabs" aria-label="Konu görünümü">'
            . $this->sortLink($node, 'recent', 'Tüm konular', $metrics['thread_count'], $sort === 'created' ? 'recent' : $sort)
            . $this->sortLink($node, 'popular', 'En çok yanıtlanan', null, $sort)
            . $this->sortLink($node, 'unanswered', 'Yanıtlanmayanlar', null, $sort)
            . $this->sortLink($node, 'solved', 'Çözülen', null, $sort)
            . ($actor === null ? '' : '<a class="forum-thread-followed-link" href="'
                . self::e($this->basePath->prepend('/account/watched/threads'))
                . '">Takip ettiklerim</a>')
            . '<a class="forum-thread-filter-link" href="' . self::e($forumSearch) . '">Gelişmiş arama</a>'
            . $this->sortForm($node, $sort) . '</nav>';

        if ($threads['rows'] === []) {
            $emptyTitle = match ($sort) {
                'unanswered' => 'Yanıt bekleyen konu yok',
                'solved' => 'Çözülen konu yok',
                default => 'Henüz konu yok',
            };
            $emptyDescription = match ($sort) {
                'unanswered' => 'Şu anda yanıtsız konu bulunmuyor. Tüm konular görünümüne dönerek diğer tartışmaları inceleyebilirsin.',
                'solved' => 'Bu forumda henüz çözüm olarak işaretlenmiş bir yanıt yok.',
                default => 'Bu forumdaki ilk konu oluşturulduğunda burada listelenecek.',
            };
            $body .= '<div class="card forum-empty-state"><div class="forum-node-icon" aria-hidden="true">◇</div>'
                . '<h3>' . self::e($emptyTitle) . '</h3><p class="muted">' . self::e($emptyDescription) . '</p></div>';
        } else {
            $pagination = $this->pagination($node, $threads['page'], $threads['pages'], $sort);
            if ($pagination !== '') {
                $body .= '<div class="forum-thread-pagination forum-thread-pagination--top">' . $pagination . '</div>';
            }
            $body .= '<div class="forum-thread-list"><div class="forum-thread-list-head" aria-hidden="true">'
                . '<span></span><span>Konu</span><span>Yanıt</span><span>Son mesaj</span></div>';
            foreach ($threads['rows'] as $thread) {
                $body .= $this->renderThread($thread, isset($unread[$thread['thread_id']]));
            }
            $body .= '</div>';
            if ($pagination !== '') {
                $body .= '<div class="forum-thread-pagination forum-thread-pagination--bottom">' . $pagination . '</div>';
            }
        }
        $body .= '</section></div><aside class="forum-topic-sidebar" aria-label="Forum bilgileri">'
            . '<section class="card forum-topic-about"><h2>Forum hakkında</h2>'
            . '<p>' . self::e($node->description() !== ''
                ? $node->description()
                : 'Bu forumdaki topluluk konuşmalarını ve yeni paylaşımları takip et.') . '</p>'
            . '<div class="forum-topic-about-stats"><div><strong>' . number_format($metrics['thread_count'], 0, ',', '.')
            . '</strong><span>Konu</span></div><div><strong>' . number_format($metrics['post_count'], 0, ',', '.')
            . '</strong><span>Mesaj</span></div><div><strong>' . number_format($metrics['member_count'], 0, ',', '.')
            . '</strong><span>Üye</span></div></div></section>'
            . $this->renderTopicContributors($activeContributors)
            . $this->renderRelatedForums($relatedForums, $relatedSummaries)
            . '</aside></div>';

        return Response::html(ProfileHtml::page(
            $node->title(),
            $body,
            $this->basePath,
            breadcrumbs: new BreadcrumbTrail([]),
            authenticated: $actor !== null,
            viewerId: $actor?->value(),
            staffAuthorizer: $this->authorizer,
        ))->withHeader('Cache-Control', $actor === null ? 'public, max-age=30' : 'private, no-store');
    }

    private function canCreateThread(?EntityId $actor, ForumNode $node): bool
    {
        $settings = $node->forumSettings();
        return $actor !== null
            && $settings !== null
            && $settings->allowNewThreads()
            && $this->authorizer->allows($actor, ThreadPermission::Create->key(), $node->id());
    }

    private function canView(?EntityId $actor, ForumNodeHierarchy $hierarchy, ForumNode $node): bool
    {
        if (!$hierarchy->isResolvable($node->id())) {
            return false;
        }
        if ($actor === null) {
            return $hierarchy->isDiscoverable($node->id());
        }

        return $this->authorizer->allows(
            $actor,
            PermissionKey::fromString(self::VIEW_PERMISSION),
            $node->id(),
        );
    }

    /** @param list<array{username:string,post_count:int,activity_at:string,has_avatar:bool}> $contributors */
    private function renderTopicContributors(array $contributors): string
    {
        $html = '<section class="card forum-topic-contributors"><h2>En aktif katılımcılar</h2>';
        if ($contributors === []) {
            return $html . '<p class="forum-topic-sidebar-empty">Henüz görünür bir katkı yok.</p></section>';
        }

        foreach ($contributors as $index => $contributor) {
            $username = $contributor['username'];
            $activityAt = $contributor['activity_at'];
            $html .= '<a class="forum-topic-contributor" href="'
                . self::e(ProfileHtml::memberPath($this->basePath, $username)) . '">'
                . '<span class="forum-topic-contributor-rank" aria-hidden="true">' . ($index + 1) . '</span>'
                . '<span class="forum-topic-contributor-avatar" aria-hidden="true"><span class="forum-avatar-initial" data-avatar-fallback>'
                . ProfileHtml::initial($username) . '</span>'
                . '<img src="' . self::e(ProfileHtml::memberPath($this->basePath, $username) . '/avatar')
                . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></span>'
                . '<span><strong>' . self::e($username) . '</strong><time datetime="' . self::e($activityAt) . '">'
                . number_format($contributor['post_count'], 0, ',', '.') . ' mesaj · ' . self::e(self::date($activityAt))
                . '</time></span></a>';
        }

        return $html . '</section>';
    }

    /**
     * @param list<ForumNode> $forums
     * @param array<string,array{thread_count:int,post_count:int,latest_thread_id:?string,latest_thread_title:?string,latest_username:?string,latest_has_avatar:bool,latest_at:?string}> $summaries
     */
    private function renderRelatedForums(array $forums, array $summaries): string
    {
        $html = '<section class="card forum-topic-related"><h2>İlgili forumlar</h2>';
        if ($forums === []) {
            return $html . '<p class="forum-topic-sidebar-empty">Bu kategoride başka forum bulunmuyor.</p></section>';
        }

        foreach (array_slice($forums, 0, 4) as $forum) {
            $summary = $summaries[$forum->id()->value()] ?? null;
            $html .= '<a class="forum-topic-related-link" href="'
                . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()))) . '">'
                . '<span class="forum-topic-related-icon" aria-hidden="true">◇</span><span><strong>'
                . self::e($forum->title()) . '</strong><small>'
                . number_format($summary['thread_count'] ?? 0, 0, ',', '.') . ' konu'
                . ($forum->description() === '' ? '' : ' · ' . self::e($forum->description()))
                . '</small></span><span class="forum-topic-related-arrow" aria-hidden="true">→</span></a>';
        }

        return $html . '</section>';
    }

    /** @param array{thread_id:string,title:string,sticky:bool,featured:bool,locked:bool,created_at:string,author_username:?string,post_count:int,is_solved:bool,last_post_at:?string,last_post_username:?string} $thread */
    private function renderThread(array $thread, bool $unread): string
    {
        $url = $this->basePath->prepend('/threads/' . rawurlencode($thread['thread_id']));
        $badges = '';
        if ($thread['sticky']) {
            $badges .= '<span class="thread-badge">Sabit</span>';
        }
        if ($thread['featured']) {
            $badges .= '<span class="thread-badge thread-badge--accent">Öne çıkan</span>';
        }
        if ($thread['locked']) {
            $badges .= '<span class="thread-badge">Kilitli</span>';
        }
        if ($thread['is_solved']) {
            $badges .= '<span class="thread-badge thread-badge--solved">Çözüldü</span>';
        }
        if ($unread) {
            $badges .= '<span class="thread-badge thread-badge--unread">Okunmamış</span>';
        }

        $authorUsername = $thread['author_username'];
        $author = $authorUsername === null
            ? '<strong class="forum-thread-author">Silinmiş üye</strong>'
            : '<a class="forum-thread-author" data-member-hovercard-trigger data-member-username="' . self::e($authorUsername) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $authorUsername))
                . '">' . self::e($authorUsername) . '</a>';
        $rowClass = 'forum-thread-row'
            . ($thread['sticky'] ? ' is-sticky' : '')
            . ($thread['featured'] ? ' is-featured' : '')
            . ($thread['locked'] ? ' is-locked' : '')
            . ($unread ? ' is-unread' : '');
        $lastUsername = $thread['last_post_username'] ?? $thread['author_username'];
        $lastUser = $lastUsername ?? 'Silinmiş üye';
        $lastAt = $thread['last_post_at'] ?? $thread['created_at'];
        $replyCount = max(0, $thread['post_count'] - 1);
        $lastAvatar = $lastUsername === null
            ? '<span class="forum-last-avatar" aria-hidden="true">?</span>'
            : '<a class="forum-last-avatar" data-member-hovercard-trigger data-member-username="' . self::e($lastUsername) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $lastUsername))
                . '" aria-label="' . self::e($lastUsername) . ' profili"><span class="forum-avatar-initial" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($lastUsername) . '</span>'
                . '<img src="' . self::e(ProfileHtml::memberPath($this->basePath, $lastUsername) . '/avatar')
                . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></a>';
        $lastUserHtml = $lastUsername === null
            ? '<strong>' . self::e($lastUser) . '</strong>'
            : '<a class="forum-last-user" data-member-hovercard-trigger data-member-username="' . self::e($lastUsername) . '" href="' . self::e(ProfileHtml::memberPath($this->basePath, $lastUsername))
                . '">' . self::e($lastUser) . '</a>';

        return '<article class="' . $rowClass . '"><div class="thread-status-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 5h14v10H9l-4 4V5Zm2 2v7.2L8.2 13H17V7H7Z"/></svg></div>'
            . '<div class="forum-thread-main">' . ($badges === '' ? '' : '<div class="thread-badges">' . $badges . '</div>')
            . '<h3><a href="' . self::e($url) . '">' . self::e($thread['title']) . '</a></h3>'
            . '<p>' . $author . '<span aria-hidden="true"> · </span>'
            . '<time datetime="' . self::e($thread['created_at']) . '">' . self::e(self::date($thread['created_at'])) . '</time></p></div>'
            . '<div class="forum-thread-count"><strong>' . number_format($replyCount, 0, ',', '.')
            . '</strong><span>Yanıt</span></div>'
            . '<div class="forum-thread-last">' . $lastAvatar . '<div>' . $lastUserHtml . '<span>'
            . self::e(self::date($lastAt)) . '</span></div></div></article>';
    }

    private function pagination(ForumNode $node, int $page, int $pages, string $sort): string
    {
        if ($pages <= 1) {
            return '';
        }

        $path = $this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value()));
        $url = static function (int $target) use ($path, $sort): string {
            $query = [];
            if ($target > 1) $query['page'] = $target;
            if ($sort !== 'recent') $query['sort'] = $sort;
            return $query === [] ? $path : $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        };
        $html = '<nav class="pagination forum-directory-pagination" aria-label="Konu sayfaları">';
        if ($page > 2) {
            $html .= '<a class="pagination-edge" href="' . self::e($url(1)) . '">İlk</a>';
        }
        if ($page > 1) {
            $html .= '<a class="pagination-edge" href="' . self::e($url($page - 1))
                . '" rel="prev">← Önceki</a>';
        }

        $start = max(1, $page - 2);
        $end = min($pages, $page + 2);
        if ($start > 1) {
            $html .= '<span class="pagination-gap" aria-hidden="true">…</span>';
        }
        for ($current = $start; $current <= $end; $current++) {
            $html .= '<a href="' . self::e($url($current)) . '"'
                . ($current === $page ? ' aria-current="page"' : '') . '>'
                . $current . '</a>';
        }
        if ($end < $pages) {
            $html .= '<span class="pagination-gap" aria-hidden="true">…</span>';
        }
        if ($page < $pages) {
            $html .= '<a class="pagination-edge" href="' . self::e($url($page + 1))
                . '" rel="next">Sonraki →</a>';
        }
        if ($page < $pages - 1) {
            $html .= '<a class="pagination-edge" href="' . self::e($url($pages)) . '">Son</a>';
        }

        return $html . '</nav>';
    }

    private function sortLink(ForumNode $node, string $sort, string $label, ?int $count, string $current): string
    {
        $path = $this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value()));
        $href = $sort === 'recent' ? $path : $path . '?sort=' . rawurlencode($sort);
        return '<a href="' . self::e($href) . '"'
            . ($current === $sort ? ' aria-current="page"' : '') . '>'
            . self::e($label) . ($count === null ? '' : '<span>' . number_format($count, 0, ',', '.') . '</span>') . '</a>';
    }

    private function sortForm(ForumNode $node, string $current): string
    {
        $action = self::e($this->basePath->prepend('/forums/' . rawurlencode($node->slug()->value())));
        $options = [
            'recent' => 'En son hareket',
            'created' => 'En yeni konu',
            'popular' => 'En çok yanıt',
            'solved' => 'Çözülen konular',
        ];
        $html = '<form class="forum-thread-sort" method="get" action="' . $action . '">'
            . '<label><span class="visually-hidden">Konu sıralaması</span><select name="sort">';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . self::e($value) . '"'
                . ($current === $value ? ' selected' : '') . '>' . self::e($label) . '</option>';
        }
        return $html . '</select></label><button class="fx-btn" type="submit">Uygula</button></form>';
    }

    private function breadcrumbMarkup(BreadcrumbTrail $trail): string
    {
        $parts = [];
        foreach ($trail->items as $index => $item) {
            if ($item->path !== null && $index < count($trail->items) - 1) {
                $parts[] = '<a href="' . self::e($this->basePath->prepend($item->path)) . '">'
                    . self::e($item->label) . '</a>';
            } else {
                $parts[] = '<span' . ($index === count($trail->items) - 1 ? ' aria-current="page"' : '') . '>'
                    . self::e($item->label) . '</span>';
            }
        }
        return '<nav class="breadcrumbs" aria-label="Breadcrumb">'
            . implode('<span class="sep" aria-hidden="true">/</span>', $parts) . '</nav>';
    }

    private function breadcrumbs(ForumNodeHierarchy $hierarchy, ForumNode $node): BreadcrumbTrail
    {
        $items = [
            new BreadcrumbItem('Ana Sayfa', '/'),
            new BreadcrumbItem('Forumlar', '/forums'),
        ];
        foreach ($hierarchy->breadcrumb($node->id()) as $part) {
            if ($part->id()->equals($node->id())) {
                $items[] = new BreadcrumbItem($part->title());
                continue;
            }
            if ($part->type() === ForumNodeType::Forum) {
                $items[] = new BreadcrumbItem(
                    $part->title(),
                    '/forums/' . $part->slug()->value(),
                );
            } else {
                $items[] = new BreadcrumbItem($part->title());
            }
        }

        return new BreadcrumbTrail($items);
    }

    private function slug(Request $request): ?ForumNodeSlug
    {
        $params = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($params) ? ($params['slug'] ?? null) : null;
        if (!is_string($value)) {
            return null;
        }
        try {
            return ForumNodeSlug::fromString($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function page(Request $request): int
    {
        $value = $request->query()['page'] ?? 1;
        if (is_int($value)) {
            return max(1, min(1_000_000, $value));
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,6}$/D', $value) !== 1) {
            return 1;
        }

        return max(1, min(1_000_000, (int) $value));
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
