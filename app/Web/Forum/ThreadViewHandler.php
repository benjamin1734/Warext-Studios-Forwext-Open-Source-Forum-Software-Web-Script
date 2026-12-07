<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileRoleBannerHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Editor\RichEditorView;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Attachment\AttachmentPermission;
use Forwext\Core\Forum\Attachment\AttachmentRecord;
use Forwext\Core\Forum\Attachment\DatabaseAttachmentRepository;
use Forwext\Core\Forum\Discovery\DatabaseForumPublicReader;
use Forwext\Core\Forum\Editor\EditorPreviewService;
use Forwext\Core\Forum\Editor\EditorLimits;
use Forwext\Core\Forum\Editor\EditorSurface;
use Forwext\Core\Forum\Metadata\ForumMetadataRepository;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\Post\PostPermission;
use Forwext\Core\Forum\Moderation\ModerationPermission;
use Forwext\Core\Forum\State\DatabaseDiscussionStateRepository;
use Forwext\Core\Forum\State\DiscussionStateException;
use Forwext\Core\Forum\Thread\Thread;
use Forwext\Core\Forum\Thread\ThreadModerationState;
use Forwext\Core\Forum\Thread\ThreadRepository;
use Forwext\Core\Forum\Thread\ThreadPermission;
use Forwext\Core\Forum\Thread\ThreadSolution;
use Forwext\Core\Forum\Thread\ThreadSolutionRepository;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;

final readonly class ThreadViewHandler implements RequestHandlerInterface
{
    private const VIEW_PERMISSION = 'forum.view';

    public function __construct(
        private ThreadRepository $threads,
        private ForumNodeRepository $nodes,
        private DatabaseForumPublicReader $reader,
        private DatabaseDiscussionStateRepository $discussionState,
        private DatabaseAttachmentRepository $attachments,
        private EditorPreviewService $preview,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
        private UserRepository $users,
        private ThreadSolutionRepository $solutions,
        private ForumMetadataRepository $forumMetadata,
        private ProfileDirectoryReader $profileDirectory,
    ) {
    }

    public function handle(Request $request): Response
    {
        $threadId = $this->threadId($request);
        if ($threadId === null) {
            return Response::text('Not Found', 404);
        }

        $thread = $this->threads->find($threadId);
        if ($thread === null || $thread->moderationState() !== ThreadModerationState::Visible) {
            return Response::text('Not Found', 404);
        }
        $forum = $this->nodes->find($thread->forumNodeId());
        if ($forum === null || $forum->type() !== ForumNodeType::Forum) {
            return Response::text('Not Found', 404);
        }

        $actor = $this->viewers->resolve($request);
        $csrfToken = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        $hierarchy = new ForumNodeHierarchy($this->nodes->all());
        if (!$this->canView($actor, $hierarchy, $forum)) {
            return Response::text($actor === null ? 'Not Found' : 'Forbidden', $actor === null ? 404 : 403)
                ->withHeader('Cache-Control', 'no-store');
        }

        $requestPath = parse_url($request->uri(), PHP_URL_PATH);
        if (is_string($requestPath) && str_ends_with(rtrim($requestPath, '/'), '/viewers')) {
            return $this->threadViewersResponse($threadId, $actor !== null);
        }

        $page = $this->page($request);
        $posts = $this->reader->posts($threadId, $page, 20, $actor !== null);
        if ($page > $posts['pages'] && $posts['total'] > 0) {
            return Response::text('Not Found', 404);
        }

        $solution = $this->solutions->findForThread($threadId);
        $canManageSolution = $actor !== null && (
            ($thread->authorUserId() !== null && $thread->authorUserId()->equals($actor))
            || $this->authorizer->allows($actor, ThreadPermission::Moderate->key(), $forum->id())
        );

        if ($actor !== null && $posts['rows'] !== []) {
            $lastVisiblePosition = max(array_column($posts['rows'], 'position'));
            try {
                $this->discussionState->markThreadRead(
                    $actor,
                    $threadId,
                    $lastVisiblePosition,
                    new DateTimeImmutable('now', new DateTimeZone('UTC')),
                );
            } catch (DiscussionStateException|InvalidArgumentException) {
                // A concurrent moderation/read-state change must not make an otherwise viewable thread fail.
            }
        }

        $attachmentsByPost = [];
        if (
            $actor !== null
            && $posts['rows'] !== []
            && $this->authorizer->allows($actor, AttachmentPermission::Download->key(), $forum->id())
        ) {
            $postIds = array_map(
                static fn (array $post): EntityId => EntityId::fromString($post['post_id']),
                $posts['rows'],
            );
            foreach ($this->attachments->attachedForPosts($postIds) as $attachment) {
                $postId = $attachment->postId?->value();
                if ($postId !== null) {
                    $attachmentsByPost[$postId][] = $attachment;
                }
            }
        }

        $canonicalThreadUrl = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()));
        $threadMetadata = $this->forumMetadata->threadMetadata($thread->id());
        $metadataBadges = '';
        if ($threadMetadata->prefixId() !== null) {
            $prefix = $this->forumMetadata->findPrefix($threadMetadata->prefixId());
            if ($prefix !== null) {
                $metadataBadges .= '<span class="thread-badge thread-badge--prefix">' . self::e($prefix->name()) . '</span>';
            }
        }
        foreach ($threadMetadata->tags() as $tag) {
            $metadataBadges .= '<a class="thread-badge thread-badge--tag" href="'
                . self::e($this->basePath->prepend('/tags/' . rawurlencode($tag->value()))) . '">'
                . self::e($tag->value()) . '</a>';
        }
        $threadParticipants = $this->reader->threadParticipants($threadId, $actor !== null);
        $threadViewers = $this->reader->threadViewers($threadId, $actor !== null, gmdate('Y-m-d H:i:s', time() - 300));
        $threadAuthor = $thread->authorUserId() === null ? null : $this->users->find($thread->authorUserId());
        $threadCreatedAt = $thread->createdAt()->format(DATE_ATOM);
        $threadMeta = '<div class="thread-view-meta" aria-label="Konu yazarı ve özeti">';
        if ($threadAuthor !== null) {
            $authorName = $threadAuthor->username()->display();
            $authorUrl = ProfileHtml::memberPath($this->basePath, $authorName);
            $authorAvatar = '<span class="thread-avatar-initial" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($authorName) . '</span><img src="' . self::e($authorUrl . '/avatar')
                . '" alt="" loading="lazy" decoding="async" data-member-avatar-image>';
            $threadMeta .= '<a class="thread-view-meta-avatar" data-member-hovercard-trigger data-member-username="'
                . self::e($authorName) . '" aria-haspopup="dialog" aria-expanded="false" href="' . self::e($authorUrl)
                . '" aria-label="' . self::e($authorName) . ' profilini aç">' . $authorAvatar . '</a>'
                . '<span class="thread-view-meta-author"><a data-member-hovercard-trigger data-member-username="'
                . self::e($authorName) . '" aria-haspopup="dialog" aria-expanded="false" href="' . self::e($authorUrl) . '">'
                . self::e($authorName) . '</a><small>Konu sahibi</small></span>';
        }
        $threadMeta .= '<time datetime="' . self::e($threadCreatedAt) . '">'
            . self::e(self::date($thread->createdAt()->format('Y-m-d H:i:s'))) . '</time>'
            . '<span class="thread-view-meta-count"><strong>' . number_format(max(0, $posts['total'] - 1), 0, ',', '.')
            . '</strong> yanıt</span><span class="thread-view-meta-count"><strong>'
            . number_format($posts['total'], 0, ',', '.') . '</strong> mesaj</span></div>';
        $threadTitle = $thread->title()->value();
        $forumHero = ForumCommunityHeroHtml::render(
            $this->basePath,
            'Foruma katıl.',
            'Yanıtları oku, yeni bir fikir ekle ve topluluğa katkıda bulun.',
            [],
            false,
        );
        $body = $forumHero . '<div class="thread-detail-layout"><div class="thread-detail-main">'
            . '<section class="thread-view-head forum-page-head"><div class="thread-view-title">'
            . '<a class="thread-category-tag" href="' . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value())))
            . '">' . self::e($forum->title()) . '</a><div class="thread-badges">' . $metadataBadges
            . ($thread->isSticky() ? '<span class="thread-badge">Sabit</span>' : '')
            . ($thread->isFeatured() ? '<span class="thread-badge thread-badge--accent">Öne çıkan</span>' : '')
            . ($thread->isLocked() ? '<span class="thread-badge">Kilitli</span>' : '')
            . '</div><h1>' . self::e($threadTitle) . '</h1>' . $threadMeta . '</div>'
            . '<div class="thread-view-actions"><div class="thread-view-action-main">';
        $canReply = $this->canReply($actor, $thread, $forum);
        $canLockThread = $actor !== null && $this->authorizer->allows($actor, ThreadPermission::Lock->key(), $forum->id());
        $canStickThread = $actor !== null && $this->authorizer->allows($actor, ThreadPermission::Sticky->key(), $forum->id());
        $canDeleteThread = $actor !== null && $this->authorizer->allows(
            $actor,
            ModerationPermission::DeleteThread->key(),
            $forum->id(),
        );
        $canIssueWarning = $actor !== null && $this->authorizer->allows(
            $actor,
            PermissionKey::fromString('moderation.warning.issue'),
        );
        $canDeleteAnyPost = $actor !== null
            && $this->authorizer->allows($actor, PostPermission::DeleteAny->key(), $forum->id());
        if ($canReply) {
            $body .= '<a class="fx-btn fx-btn--primary" href="#quick-reply">Yanıtla</a>';
        }
        $body .= '<a class="fx-btn" href="' . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value())))
            . '">Foruma dön</a>'
            . '<button type="button" class="fx-btn thread-copy-button" data-thread-copy-url="'
            . self::e($canonicalThreadUrl) . '">Konuyu paylaş</button>'
            . '<span class="thread-copy-status" role="status" aria-live="polite"></span></div>';
        $staffControls = $this->threadModerationControls($thread, $canLockThread, $canStickThread, $canDeleteThread);
        $hasInlineModeration = $staffControls !== '' || $canDeleteAnyPost;
        if ($staffControls !== '') {
            $body .= '<details class="thread-staff-menu"><summary class="fx-btn">Moderatör işlemleri <span aria-hidden="true">⌄</span></summary>'
                . '<div class="thread-staff-controls" aria-label="Konu moderasyon işlemleri">' . $staffControls . '</div></details>';
        }
        if ($actor !== null && is_string($csrfToken) && $csrfToken !== '') {
            $body .= '<div class="thread-view-action-follow">' . DiscussionWatchHtml::form(
                $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()) . '/watch'),
                $csrfToken,
                $this->discussionState->threadWatch($actor, $thread->id()),
            ) . '</div>';
        }
        $body .= '</div></section>';

        if (($request->query()['watch'] ?? null) === 'updated') {
            $body .= '<div class="forum-notice">Konu takip tercihin güncellendi.</div>';
        }

        if (($request->query()['reply_pending'] ?? null) === '1') {
            $body .= '<div class="forum-notice">Yanıtınız gönderildi ve moderasyon onayı bekliyor.</div>';
        }
        if (($request->query()['attachment_warning'] ?? null) === '1') {
            $body .= '<div class="forum-notice forum-notice--warning">Mesajınız gönderildi ancak bir veya daha fazla dosya mesaja bağlanamadı. Dosyayı yeniden ekleyebilirsiniz.</div>';
        }
        $moderationNotice = match ($request->query()['moderation'] ?? null) {
            'locked' => 'Konu kilitlendi.',
            'unlocked' => 'Konu yeniden yanıta açıldı.',
            'stuck' => 'Konu sabitlendi.',
            'unstuck' => 'Konu sabitlerden kaldırıldı.',
            'post-deleted' => 'Mesaj moderasyon işlemiyle kaldırıldı.',
            'denied' => 'İşlem tamamlanamadı. İlgili forum iznini ve isteğin güvenlik doğrulamasını kontrol et.',
            default => null,
        };
        if ($moderationNotice !== null) {
            $body .= '<div class="forum-notice" role="status">' . self::e($moderationNotice) . '</div>';
        }
        if (($request->query()['solution'] ?? null) === 'marked') {
            $body .= '<div class="forum-notice thread-solution-notice" role="status">Yanıt çözüm olarak işaretlendi.</div>';
        } elseif (($request->query()['solution'] ?? null) === 'removed') {
            $body .= '<div class="forum-notice" role="status">Çözüm işareti kaldırıldı.</div>';
        }
        if ($solution !== null) {
            $solutionPage = intdiv($solution->postPosition - 1, 20) + 1;
            $solutionUrl = $canonicalThreadUrl . ($solutionPage > 1 ? '?page=' . $solutionPage : '')
                . '#post-' . rawurlencode($solution->postId->value());
            $body .= '<div class="thread-solution-status" role="status"><span aria-hidden="true">✓</span>'
                . '<strong>Bu konu çözüldü.</strong> <a href="' . self::e($solutionUrl) . '">Çözümü görüntüle →</a></div>';
        }

        $body .= $this->replyStateNotice($actor, $thread, $forum, $canReply);

        if ($posts['rows'] === []) {
            $body .= '<section class="card forum-empty-state"><h2>Görüntülenebilir mesaj yok</h2></section>';
        } else {
            $pagination = $this->pagination($thread, $posts['page'], $posts['pages']);
            if ($pagination !== '') {
                $body .= '<div class="thread-pagination thread-pagination--top">' . $pagination . '</div>';
            }
            $authorIds = [];
            foreach ($posts['rows'] as $postRow) {
                $authorId = $postRow['author_user_id'] ?? null;
                if (is_string($authorId) && $authorId !== '') {
                    try {
                        $authorIds[] = EntityId::fromString($authorId);
                    } catch (InvalidArgumentException) {
                        // Ignore invalid or deleted author references while rendering the thread.
                    }
                }
            }
            $roleBannersByAuthor = $this->profileDirectory->memberPostRoleBannersForUsers($authorIds);
            $body .= '<div class="thread-post-list">';
            foreach ($posts['rows'] as $post) {
                $body .= $this->renderPost(
                    $post,
                    $roleBannersByAuthor[$post['author_user_id'] ?? ''] ?? [],
                    $posts['page'],
                    $thread,
                    $actor,
                    $canReply,
                    $attachmentsByPost[$post['post_id']] ?? [],
                    $solution,
                    $canManageSolution,
                    is_string($csrfToken) ? $csrfToken : null,
                    $actor !== null && (
                        $this->authorizer->allows($actor, PostPermission::EditAny->key(), $forum->id())
                        || (($post['author_user_id'] ?? null) !== null
                            && hash_equals($actor->value(), $post['author_user_id'])
                            && $this->authorizer->allows($actor, PostPermission::EditOwn->key(), $forum->id()))
                    ),
                    $canIssueWarning,
                    $canDeleteAnyPost,
                );
            }
            $body .= '</div>';
            if ($pagination !== '') {
                $body .= '<div class="thread-pagination thread-pagination--bottom">' . $pagination . '</div>';
            }
        }

        if ($canReply && is_string($csrfToken) && $csrfToken !== '') {
            $body .= $this->quickReply($thread, $forum, $csrfToken);
        }

        $body .= '</div><aside class="thread-detail-sidebar" aria-label="Konu bilgileri">'
            . $this->renderThreadSidebar(
                $thread,
                $forum,
                $threadParticipants['rows'],
                $threadParticipants['participant_count'],
                $threadViewers['rows'],
                $threadViewers['viewer_count'],
                $posts['total'],
                $threadParticipants['last_reply_at'],
                $actor,
            )
            . '</aside></div>';

        return Response::html(ProfileHtml::page(
            $thread->title()->value(),
            $body,
            $this->basePath,
            breadcrumbs: $this->breadcrumbs($hierarchy, $forum, $thread),
            authenticated: $actor !== null,
            viewerId: $actor?->value(),
            staffAuthorizer: $this->authorizer,
            headAssets: ($canReply ? RichEditorView::assets($this->basePath) : '')
                . '<script src="' . self::e($this->basePath->prepend('/assets/thread-post-share.js')) . '" defer></script>'
                . ($hasInlineModeration ? '<script src="' . self::e($this->basePath->prepend('/assets/moderation-workspace.js')) . '" defer></script>' : ''),
        ))->withHeader('Cache-Control', $actor === null ? 'public, max-age=30' : 'private, no-store');
    }

    private function canReply(?EntityId $actor, Thread $thread, ForumNode $forum): bool
    {
        $settings = $forum->forumSettings();
        return $actor !== null
            && !$thread->isLocked()
            && $settings !== null
            && $settings->allowReplies()
            && $this->authorizer->allows($actor, PostPermission::Create->key(), $forum->id());
    }

    /** @param list<array{username:string,post_count:int,has_avatar:bool}> $participants */
    private function renderThreadSidebar(
        Thread $thread,
        ForumNode $forum,
        array $participants,
        int $participantCount,
        array $currentViewers,
        int $currentViewerCount,
        int $totalPosts,
        ?string $lastReplyAt,
        ?EntityId $actor,
    ): string
    {
        $html = '<section class="card thread-detail-side-card"><h2>Konu hakkında</h2><dl class="thread-detail-facts">'
            . '<div><dt>Kategori</dt><dd><a href="' . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value())))
            . '">' . self::e($forum->title()) . '</a></dd></div>'
            . '<div><dt>Oluşturulma tarihi</dt><dd><time datetime="' . self::e($thread->createdAt()->format(DATE_ATOM)) . '">'
            . self::e(self::date($thread->createdAt()->format('Y-m-d H:i:s'))) . '</time></dd></div>'
            . '<div><dt>Yanıt</dt><dd>' . number_format(max(0, $totalPosts - 1), 0, ',', '.') . '</dd></div>'
            . '<div><dt>Son yanıt</dt><dd>' . ($lastReplyAt === null
                ? 'Henüz yanıt yok'
                : '<time datetime="' . self::e($lastReplyAt) . '">' . self::e(self::date($lastReplyAt)) . '</time>')
            . '</dd></div></dl></section>';

        $html .= '<section class="card thread-detail-side-card"><div class="thread-detail-side-heading"><h2>Konu katılımcıları</h2>'
            . '<span>' . number_format($participantCount, 0, ',', '.') . '</span></div>';
        if ($participants === []) {
            $html .= '<p class="thread-detail-side-empty">Henüz görünür katılımcı yok.</p>';
        } else {
            foreach ($participants as $participant) {
                $username = $participant['username'];
                $profile = ProfileHtml::memberPath($this->basePath, $username);
                $html .= '<a class="thread-detail-participant" data-member-hovercard-trigger data-member-username="'
                    . self::e($username) . '" aria-haspopup="dialog" aria-expanded="false" href="' . self::e($profile) . '">'
                    . '<span class="thread-detail-participant-avatar" aria-hidden="true">'
                    . '<span class="thread-avatar-initial" data-avatar-fallback aria-hidden="true">'
                    . ProfileHtml::initial($username) . '</span><img src="' . self::e($profile . '/avatar')
                    . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></span>'
                    . '<span><strong>' . self::e($username) . '</strong><small>'
                    . number_format($participant['post_count'], 0, ',', '.') . ' görünür mesaj</small></span></a>';
            }
        }
        $html .= '</section>';

        $html .= '<section class="card thread-detail-side-card thread-current-viewers-card">'
            . '<div class="thread-detail-side-heading"><h2>Şu anda görüntüleyenler</h2>'
            . '<span data-thread-viewer-count role="status" aria-live="polite">'
            . number_format($currentViewerCount, 0, ',', '.') . '</span></div>'
            . '<div class="thread-current-viewers" data-thread-viewers data-viewers-endpoint="'
            . self::e($this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()) . '/viewers')) . '">'
            . $this->renderCurrentViewers($currentViewers)
            . '</div></section>';

        $related = $this->reader->threads($forum->id(), 1, 8, 'popular', $actor !== null)['rows'];
        $related = array_values(array_filter($related, static fn (array $row): bool => $row['thread_id'] !== $thread->id()->value()));
        $html .= '<section class="card thread-detail-side-card"><div class="thread-detail-side-heading"><h2>Benzer konular</h2>'
            . '<a href="' . self::e($this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()))) . '">Tümü</a></div>';
        if ($related === []) {
            $html .= '<p class="thread-detail-side-empty">Bu forumda başka konu bulunmuyor.</p>';
        } else {
            foreach (array_slice($related, 0, 4) as $row) {
                $html .= '<a class="thread-detail-related" href="' . self::e($this->basePath->prepend('/threads/' . rawurlencode($row['thread_id']))) . '">'
                    . '<span class="thread-detail-related-icon" aria-hidden="true">▤</span><span><strong>' . self::e($row['title'])
                    . '</strong><small>' . number_format(max(0, $row['post_count'] - 1), 0, ',', '.') . ' yanıt'
                    . ($row['author_username'] === null ? '' : ' · ' . self::e($row['author_username']))
                    . '</small></span></a>';
            }
        }

        return $html . '</section>';
    }

    /** @param list<array{user_id:string,username:string,has_avatar:bool,last_seen_at:string}> $viewers */
    private function renderCurrentViewers(array $viewers): string
    {
        if ($viewers === []) {
            return '<p class="thread-detail-side-empty">Şu anda bu konuyu görüntüleyen yok.</p>';
        }
        $roleBannersByUser = $this->roleBannersForViewers($viewers);
        $html = '';
        foreach ($viewers as $viewer) {
            $username = $viewer['username'];
            $profile = ProfileHtml::memberPath($this->basePath, $username);
            $html .= '<a class="thread-detail-participant thread-detail-current-viewer" data-member-hovercard-trigger '
                . 'data-member-username="' . self::e($username) . '" aria-haspopup="dialog" aria-expanded="false" href="'
                . self::e($profile) . '"><span class="thread-detail-participant-avatar" aria-hidden="true">'
                . '<span class="thread-avatar-initial" data-avatar-fallback aria-hidden="true">' . ProfileHtml::initial($username) . '</span>'
                . '<img src="' . self::e($profile . '/avatar') . '" alt="" loading="lazy" decoding="async" data-member-avatar-image>'
                . '</span><div class="thread-current-viewer-copy"><strong>' . self::e($username) . '</strong><small>Şu anda bu konuyu görüntülüyor</small>'
                . ProfileRoleBannerHtml::render($roleBannersByUser[$viewer['user_id']] ?? [], $this->basePath)
                . '</div></a>';
        }
        return $html;
    }

    private function threadViewersResponse(EntityId $threadId, bool $viewerAuthenticated): Response
    {
        $viewers = $this->reader->threadViewers($threadId, $viewerAuthenticated, gmdate('Y-m-d H:i:s', time() - 300));
        $roleBannersByUser = $this->roleBannersForViewers($viewers['rows']);
        $rows = array_map(fn (array $viewer): array => [
            'username'=>$viewer['username'],
            'initial'=>ProfileHtml::initial($viewer['username']),
            'profile_url'=>ProfileHtml::memberPath($this->basePath, $viewer['username']),
            'avatar_url'=>ProfileHtml::memberPath($this->basePath, $viewer['username']) . '/avatar',
            'role_banners' => array_map(
                fn (array $banner): array => $banner + [
                    'icon_url' => is_string($banner['icon'] ?? null)
                        && preg_match('#^/uploads/role-icons/[a-f0-9]{32}\.(?:png|jpe?g|webp)$#D', $banner['icon']) === 1
                        ? $this->basePath->prepend($banner['icon'])
                        : null,
                ],
                $roleBannersByUser[$viewer['user_id']] ?? [],
            ),
        ], $viewers['rows']);
        return Response::json(['viewer_count'=>$viewers['viewer_count'],'viewers'=>$rows])
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }

    /** @param list<array{user_id:string}> $viewers
     *  @return array<string,list<array{name:string,kind:string,banner_text:?string,text_color:?string,banner_color:?string,gradient_from:?string,gradient_to:?string,gradient_angle:int,icon:?string,pattern:string,animation:string,show_mobile:bool}>>
     */
    private function roleBannersForViewers(array $viewers): array
    {
        try {
            $ids = [];
            foreach ($viewers as $viewer) {
                if (is_string($viewer['user_id'] ?? null) && $viewer['user_id'] !== '') {
                    $ids[] = EntityId::fromString($viewer['user_id']);
                }
            }
            return $this->profileDirectory->memberProfileRoleBannersForUsers($ids);
        } catch (\Throwable $failure) {
            error_log('Forwext current thread viewer role banners unavailable (' . $failure::class . ').');
            return [];
        }
    }

    private function replyStateNotice(
        ?EntityId $actor,
        Thread $thread,
        ForumNode $forum,
        bool $canReply,
    ): string {
        if ($canReply) {
            return '';
        }
        if ($thread->isLocked()) {
            return '<div class="thread-state-strip thread-state-strip--locked"><strong>Konu kilitli.</strong>'
                . '<span>Yeni yanıt kabul edilmiyor; mevcut mesajları okumaya devam edebilirsin.</span></div>';
        }
        $settings = $forum->forumSettings();
        if ($settings === null || !$settings->allowReplies()) {
            return '<div class="thread-state-strip"><strong>Yanıtlar kapalı.</strong>'
                . '<span>Bu forum ayarları yeni yanıt gönderimine izin vermiyor.</span></div>';
        }
        if ($actor !== null) {
            return '<div class="thread-state-strip"><strong>Yanıt yetkisi yok.</strong>'
                . '<span>Bu forumda yeni mesaj gönderme iznin bulunmuyor.</span></div>';
        }

        return '';
    }

    private function canView(?EntityId $actor, ForumNodeHierarchy $hierarchy, ForumNode $forum): bool
    {
        if (!$hierarchy->isResolvable($forum->id())) {
            return false;
        }
        if ($actor === null) {
            return $hierarchy->isDiscoverable($forum->id());
        }

        return $this->authorizer->allows(
            $actor,
            PermissionKey::fromString(self::VIEW_PERMISSION),
            $forum->id(),
        );
    }

    private function quickReply(Thread $thread, ForumNode $forum, string $token): string
    {
        $threadUrl = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()));
        $action = $threadUrl . '/reply';

        return '<section class="thread-quick-reply card" id="quick-reply">'
            . '<header class="thread-quick-reply-head"><div>'
            . '<h2>Yanıt yaz</h2><p>Yanıtını burada yaz; daha fazla biçimlendirme aracı için tam editörü aç.</p></div>'
            . '<a class="fx-btn" href="' . self::e($action) . '">Tam editörü aç</a></header>'
            . '<form class="thread-quick-reply-form" method="post" action="' . self::e($action) . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($token) . '">'
            . RichEditorView::render(
                'body',
                '',
                EditorSurface::Post,
                new EditorLimits(),
                $this->basePath,
                'thread-quick-reply-editor',
                null,
                $forum->id(),
            )
            . '<div class="thread-quick-reply-actions"><a class="fx-btn" href="' . self::e($threadUrl)
            . '">Vazgeç</a><button class="fx-btn fx-btn--primary" type="submit">Yanıtı gönder</button></div>'
            . '</form></section>';
    }

    private function threadModerationControls(
        Thread $thread,
        bool $canLock,
        bool $canStick,
        bool $canDelete,
    ): string
    {
        if (!$canLock && !$canStick && !$canDelete) {
            return '';
        }

        $action = $this->basePath->prepend('/moderation/thread-actions');
        $threadId = self::e($thread->id()->value());
        $html = '';
        if ($canLock) {
            $operation = $thread->isLocked() ? 'unlock' : 'lock';
            $label = $thread->isLocked() ? 'Kilidi kaldır' : 'Konuyu kilitle';
            $html .= '<form method="post" action="' . self::e($action) . '" data-moderation-form>'
                . '<input type="hidden" name="thread_id" value="' . $threadId . '">'
                . '<input type="hidden" name="action" value="' . $operation . '">'
                . '<button class="fx-btn" type="submit">' . $label . '</button></form>';
        }
        if ($canStick) {
            $operation = $thread->isSticky() ? 'unstick' : 'stick';
            $label = $thread->isSticky() ? 'Sabitlemeyi kaldır' : 'Konuyu sabitle';
            $html .= '<form method="post" action="' . self::e($action) . '" data-moderation-form>'
                . '<input type="hidden" name="thread_id" value="' . $threadId . '">'
                . '<input type="hidden" name="action" value="' . $operation . '">'
                . '<button class="fx-btn" type="submit">' . $label . '</button></form>';
        }
        if ($canDelete) {
            $html .= '<form class="thread-post-mod-form" method="post" action="' . self::e($action) . '" data-moderation-form '
                . 'data-confirm="Bu konuyu silmek istediğine emin misin?">'
                . '<input type="hidden" name="thread_id" value="' . $threadId . '">'
                . '<input type="hidden" name="action" value="delete_thread">'
                . '<button class="fx-btn" type="submit">Konuyu sil</button></form>';
        }

        return $html;
    }

    /** @param array{post_id:string,position:int,body_source:string,created_at:string,updated_at:string,author_user_id:?string,author_username:?string,author_has_avatar:bool} $post */
    private function renderPost(
        array $post,
        array $roleBanners,
        int $page,
        Thread $thread,
        ?EntityId $actor,
        bool $canReply,
        array $attachments,
        ?ThreadSolution $solution,
        bool $canManageSolution,
        ?string $csrfToken,
        bool $canEditPost,
        bool $canIssueWarning,
        bool $canDeleteAnyPost,
    ): string {
        $username = $post['author_username'] ?? 'Silinmiş üye';
        $profileUrl = $post['author_username'] === null
            ? null
            : $this->basePath->prepend('/members/' . rawurlencode($post['author_username']));
        $initial = self::initial($username);
        // A fragment-only permalink loses its page when copied from a paginated thread.
        // Include the real page so a shared post link always resolves to that post.
        $permalink = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()))
            . ($page > 1 ? '?page=' . $page : '') . '#post-' . rawurlencode($post['post_id']);

        try {
            $content = $this->preview->preview($post['body_source'])->html;
        } catch (InvalidArgumentException) {
            $content = '<div class="fx-rich-text">' . nl2br(self::e($post['body_source'])) . '</div>';
        }

        $author = $profileUrl === null
            ? '<strong class="thread-post-author-name">' . self::e($username) . '</strong>'
            : '<a class="thread-post-author-name" data-member-hovercard-trigger data-member-username="' . self::e($username)
                . '" aria-haspopup="dialog" aria-expanded="false" href="'
                . self::e($profileUrl) . '">' . self::e($username) . '</a>';
        $avatar = $profileUrl === null
            ? '<span class="thread-post-avatar" aria-hidden="true"><span class="thread-avatar-initial">' . self::e($initial) . '</span></span>'
            : '<a class="thread-post-avatar" data-member-hovercard-trigger data-member-username="' . self::e($username)
                . '" aria-haspopup="dialog" aria-expanded="false" href="' . self::e($profileUrl) . '" aria-label="'
                . self::e($username) . ' profili"><span class="thread-avatar-initial" data-avatar-fallback aria-hidden="true">'
                . self::e($initial) . '</span><img src="' . self::e($profileUrl . '/avatar')
                . '" alt="" loading="lazy" decoding="async" data-member-avatar-image></a>';
        $edited = $post['updated_at'] !== $post['created_at']
            ? '<span class="thread-post-edited">Düzenlendi · ' . self::e(self::date($post['updated_at'])) . '</span>'
            : '';
        $threadAuthorId = $thread->authorUserId();
        $isThreadStarter = $threadAuthorId !== null
            && $post['author_user_id'] !== null
            && hash_equals($threadAuthorId->value(), $post['author_user_id']);
        $isAcceptedSolution = $solution !== null
            && hash_equals($solution->postId->value(), $post['post_id']);
        $solutionControl = '';
        if ($canManageSolution && $csrfToken !== null && $csrfToken !== '' && $post['position'] > 1) {
            $threadSolutionUrl = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()) . '/solution');
            $isCurrentSolution = $isAcceptedSolution;
            $solutionControl = '<form class="thread-solution-form" method="post" action="' . self::e($threadSolutionUrl) . '">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrfToken) . '">'
                . '<input type="hidden" name="action" value="' . ($isCurrentSolution ? 'remove' : 'mark') . '">'
                . '<input type="hidden" name="post_id" value="' . self::e($post['post_id']) . '">'
                . '<button class="thread-solution-button' . ($isCurrentSolution ? ' is-selected' : '') . '" type="submit">'
                . ($isCurrentSolution ? '✓ Çözüm işaretini kaldır' : 'Yanıtı çözüm olarak seç') . '</button></form>';
        }
        $authorBadges = '<div class="thread-post-author-badges"><span class="thread-author-badge">'
            . ($profileUrl === null ? 'Silinmiş hesap' : 'Topluluk üyesi') . '</span>'
            . ProfileRoleBannerHtml::render($roleBanners, $this->basePath)
            . ($isThreadStarter ? '<span class="thread-author-badge thread-author-badge--starter">Konu sahibi</span>' : '')
            . '</div>';
        $authorLinks = '';
        if ($profileUrl !== null) {
            $authorLinks = '<nav class="thread-post-author-links" aria-label="' . self::e($username) . ' bağlantıları">'
                . '<a data-member-hovercard-trigger data-member-username="' . self::e($username)
                . '" aria-haspopup="dialog" aria-expanded="false" href="' . self::e($profileUrl) . '">Profil</a>';
            if ($actor !== null) {
                $authorLinks .= '<a href="' . self::e($profileUrl . '/content/threads') . '">Konular</a>'
                    . '<a href="' . self::e($profileUrl . '/content/posts') . '">Mesajlar</a>';
            }
            $authorLinks .= '</nav>';
        }

        return '<article class="thread-post' . ($isThreadStarter ? ' is-thread-starter' : '')
            . ($isAcceptedSolution ? ' is-accepted-solution' : '') . '" id="post-'
            . self::e($post['post_id']) . '">'
            . '<aside class="thread-post-author">' . $avatar
            . '<div class="thread-post-author-copy">' . $author . $authorBadges . $authorLinks . '</div></aside>'
            . '<div class="thread-post-body">'
            . ($isAcceptedSolution ? '<div class="thread-accepted-solution"><span aria-hidden="true">✓</span> Çözüm olarak kabul edildi</div>' : '')
            . '<header class="thread-post-meta">'
            . '<time datetime="' . self::e($post['created_at']) . '">' . self::e(self::date($post['created_at'])) . '</time>'
            . '<a class="thread-post-permalink" href="' . self::e($permalink) . '" aria-label="Mesaj '
            . number_format($post['position'], 0, ',', '.') . ' bağlantısı">#'
            . number_format($post['position'], 0, ',', '.') . '</a>'
            . '<button type="button" class="thread-post-copy" data-thread-copy-url="' . self::e($permalink)
            . '" aria-label="Mesaj ' . number_format($post['position'], 0, ',', '.') . ' bağlantısını kopyala">'
            . 'Kopyala</button><span class="thread-copy-status" role="status" aria-live="polite"></span></header>'
            . '<div class="thread-post-content">' . $content . '</div>'
            . $this->renderAttachments($attachments)
            . '<footer class="thread-post-footer"><div class="thread-post-footer-meta">' . $edited . '</div>'
            . $this->interactionControls($post, $actor, $thread->id()->value(), $canReply, $canEditPost, $canIssueWarning, $canDeleteAnyPost) . $solutionControl . '</footer>'
            . '</div></article>';
    }

    /** @param list<AttachmentRecord> $attachments */
    private function renderAttachments(array $attachments): string
    {
        if ($attachments === []) {
            return '';
        }

        $items = '';
        foreach ($attachments as $attachment) {
            $url = $this->basePath->prepend('/attachments/' . rawurlencode($attachment->attachmentId->value()));
            $filename = $attachment->filename->value();
            $preview = '';
            if ($attachment->thumbnailPath !== null) {
                $preview = '<a class="thread-attachment-thumb" href="' . self::e($url) . '" aria-label="'
                    . self::e($filename) . ' dosyasını aç"><img loading="lazy" src="' . self::e($url . '?thumbnail=1')
                    . '" alt=""></a>';
            }
            $items .= '<article class="thread-attachment">' . $preview
                . '<div class="thread-attachment-copy"><strong>' . self::e($filename) . '</strong>'
                . '<span>' . self::e(self::fileSize($attachment->sizeBytes)) . ' · ' . self::e($attachment->mediaType)
                . '</span></div><a class="fx-btn" href="' . self::e($url) . '">İndir</a></article>';
        }

        return '<section class="thread-attachments" aria-label="Mesaj dosyaları"><h3>Ek dosyalar</h3>'
            . '<div class="thread-attachment-list">' . $items . '</div></section>';
    }

    /** @param array{post_id:string,position:int,body_source:string,created_at:string,updated_at:string,author_user_id:?string,author_username:?string} $post */
    private function interactionControls(
        array $post,
        ?EntityId $actor,
        string $threadId,
        bool $canReply,
        bool $canEditPost,
        bool $canIssueWarning,
        bool $canDeleteAnyPost,
    ): string
    {
        if ($actor === null) {
            return '';
        }

        $postId = self::e($post['post_id']);
        $ownPost = $post['author_user_id'] !== null && hash_equals($actor->value(), $post['author_user_id']);
        $reportUrl = $this->basePath->prepend('/reports/new?type=post&id=' . rawurlencode($post['post_id']));
        $editUrl = $this->basePath->prepend('/posts/' . rawurlencode($post['post_id']) . '/edit');
        $editControl = $canEditPost
            ? '<a class="fx-btn thread-post-edit" href="' . self::e($editUrl) . '">Düzenle</a>'
            : '';
        $canWarnAuthor = $canIssueWarning
            && !$ownPost
            && is_string($post['author_username'])
            && $post['author_username'] !== '';
        $warningControl = $canWarnAuthor
            ? '<a class="fx-btn thread-warning-link" href="' . self::e($this->basePath->prepend(
                '/moderation/discipline/warnings/new?target=' . rawurlencode($post['author_username']),
            )) . '">Uyarı ver</a>'
            : '';
        $deleteControl = $canDeleteAnyPost
            ? '<form class="thread-post-mod-form" method="post" action="' . self::e($this->basePath->prepend('/moderation/thread-actions'))
                . '" data-moderation-form data-confirm="Bu mesajı kaldırmak istediğine emin misin?">'
                . '<input type="hidden" name="thread_id" value="' . self::e($threadId) . '">'
                . '<input type="hidden" name="post_id" value="' . $postId . '">'
                . '<input type="hidden" name="action" value="delete_post">'
                . '<button class="fx-btn" type="submit">Mesajı kaldır</button></form>'
            : '';
        $reactions = '';
        if (!$ownPost) {
            foreach ([
                'like' => ['👍', 'Beğen'],
                'love' => ['❤️', 'Sevgi'],
                'haha' => ['😄', 'Haha'],
                'wow' => ['😮', 'Vay'],
                'sad' => ['😢', 'Üzgün'],
                'angry' => ['😠', 'Kızgın'],
            ] as $key => [$icon, $label]) {
                $reactions .= '<button type="button" class="thread-reaction-option" data-reaction-key="'
                    . self::e($key) . '" aria-label="' . self::e($label) . '">'
                    . self::e($icon) . '<span>' . self::e($label) . '</span></button>';
            }
            $reactions .= '<button type="button" class="thread-reaction-remove" data-remove-reaction>Tepkiyi kaldır</button>';
        } else {
            $reactions = '<span class="muted thread-own-reaction-note">Kendi mesajına tepki veremezsin.</span>';
        }

        $staffControls = $warningControl . $deleteControl;
        $staffMenu = $staffControls !== ''
            ? '<details class="thread-post-staff-menu"><summary class="fx-btn" aria-label="Mesaj moderatör işlemleri">Moderatör işlemleri <span aria-hidden="true">⌄</span></summary>'
                . '<div class="thread-post-staff-controls" aria-label="Mesaj moderasyon işlemleri">' . $staffControls . '</div></details>'
            : '';

        return '<div class="thread-post-interactions" data-thread-interactions data-post-id="' . $postId . '">'
            . $editControl
            . $staffMenu
            . ($canReply ? '<button type="button" class="fx-btn thread-quote-button" data-quote-post>Alıntıla</button>' : '')
            . (!$ownPost ? '<a class="fx-btn thread-report-link" href="' . self::e($reportUrl) . '">Raporla</a>' : '')
            . '<details class="thread-reaction-menu" data-reaction-menu><summary class="fx-btn" aria-label="Tepki seçenekleri">'
            . 'Tepki <span class="thread-reaction-total" data-reaction-total></span></summary>'
            . '<div class="thread-reaction-popover"><div class="thread-reaction-counts" data-reaction-counts></div>'
            . '<div class="thread-reaction-options">' . $reactions . '</div></div></details>'
            . '<details class="thread-bookmark-menu"><summary class="fx-btn" aria-label="Mesajı kaydet">Kaydet</summary>'
            . '<form class="thread-bookmark-form" data-bookmark-form>'
            . '<label><span>Özel not</span><input name="note" aria-label="Özel not (yalnızca sen görürsün)" maxlength="1000" autocomplete="off" '
            . 'placeholder="Yalnızca sen görürsün"></label>'
            . '<div><button class="fx-btn fx-btn--primary" type="submit" aria-label="Yer imi kaydet">Kaydet</button>'
            . '<button class="fx-btn" type="button" data-remove-bookmark aria-label="Yer imini sil">Yer imini sil</button></div></form></details>'
            . '<span class="thread-interaction-status" data-interaction-status role="status" aria-live="polite"></span>'
            . '</div>';
    }

    private function pagination(Thread $thread, int $page, int $pages): string
    {
        if ($pages <= 1) {
            return '';
        }

        $base = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()));
        $url = static fn (int $target): string => $target === 1 ? $base : $base . '?page=' . $target;
        $html = '<nav class="pagination thread-pagination-nav" aria-label="Konu mesaj sayfaları">';

        if ($page > 1) {
            $html .= '<a class="pagination-edge" href="' . self::e($url($page - 1)) . '" rel="prev">← Önceki</a>';
        }

        $targets = [1 => true, $pages => true];
        for ($candidate = max(1, $page - 2); $candidate <= min($pages, $page + 2); $candidate++) {
            $targets[$candidate] = true;
        }
        $targets = array_keys($targets);
        sort($targets, SORT_NUMERIC);

        $previous = null;
        foreach ($targets as $target) {
            if ($previous !== null && $target > $previous + 1) {
                $html .= '<span class="pagination-gap" aria-hidden="true">…</span>';
            }
            $html .= '<a href="' . self::e($url($target)) . '"'
                . ($target === $page ? ' aria-current="page"' : '') . '>'
                . number_format($target, 0, ',', '.') . '</a>';
            $previous = $target;
        }

        if ($page < $pages) {
            $html .= '<a class="pagination-edge" href="' . self::e($url($page + 1)) . '" rel="next">Sonraki →</a>';
        }

        return $html . '</nav>';
    }

    private function breadcrumbs(
        ForumNodeHierarchy $hierarchy,
        ForumNode $forum,
        Thread $thread,
    ): BreadcrumbTrail {
        $items = [
            new BreadcrumbItem('Ana Sayfa', '/'),
            new BreadcrumbItem('Forumlar', '/forums'),
        ];
        foreach ($hierarchy->breadcrumb($forum->id()) as $part) {
            if ($part->type() === ForumNodeType::Forum) {
                $items[] = new BreadcrumbItem(
                    $part->title(),
                    '/forums/' . $part->slug()->value(),
                );
            } else {
                $items[] = new BreadcrumbItem($part->title());
            }
        }
        $items[] = new BreadcrumbItem($thread->title()->value());

        return new BreadcrumbTrail($items);
    }

    private function threadId(Request $request): ?EntityId
    {
        $params = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($params) ? ($params['threadId'] ?? null) : null;
        return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1
            ? EntityId::fromString($value)
            : null;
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

    private static function initial(string $username): string
    {
        if ($username === '') {
            return '?';
        }
        if (preg_match('/^./us', $username, $match) === 1) {
            return strtoupper($match[0]);
        }

        return '?';
    }

    private static function fileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }

        return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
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
