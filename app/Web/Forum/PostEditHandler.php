<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\App\Web\Auth\StaffAccessDeniedResponse;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Editor\RichEditorView;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Content\Pipeline\ContentPipeline;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Editor\EditorLimits;
use Forwext\Core\Forum\Editor\EditorSurface;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeAuthorization;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\Post\PostBody;
use Forwext\Core\Forum\Post\PostOperationException;
use Forwext\Core\Forum\Post\PostPermission;
use Forwext\Core\Forum\Post\PostRepository;
use Forwext\Core\Forum\Post\PostService;
use Forwext\Core\Forum\Thread\ThreadModerationState;
use Forwext\Core\Forum\Thread\ThreadRepository;
use Forwext\Core\Forum\Thread\Thread;
use Forwext\Core\Forum\Thread\ThreadTypeRegistry;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;

final readonly class PostEditHandler implements RequestHandlerInterface
{
    public function __construct(
        private PostRepository $posts,
        private ThreadRepository $threads,
        private ForumNodeRepository $nodes,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private ContentPipeline $pipeline,
        private BasePath $basePath,
        private ThreadTypeRegistry $types,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::text('Authentication required.', 401)->withHeader('Cache-Control', 'no-store');
        }

        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $rawId = is_array($parameters) ? ($parameters['postId'] ?? null) : null;
        if (!is_string($rawId) || preg_match('/^[a-f0-9]{32}$/D', $rawId) !== 1) {
            return Response::text('Not Found', 404);
        }

        $postId = EntityId::fromString($rawId);
        $post = $this->posts->find($postId);
        $thread = $post === null ? null : $this->threads->find($post->threadId());
        if ($post === null || $post->isDeleted() || $thread === null
            || $thread->moderationState() !== ThreadModerationState::Visible
        ) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        $forum = $this->nodes->find($thread->forumNodeId());
        if ($forum === null || $forum->type() !== ForumNodeType::Forum) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        $ownsPost = $post->authorUserId() !== null && $post->authorUserId()->equals($actor);
        $gate = new PermissionGate($this->authorizer, $actor);
        $canView = (new ForumNodeAuthorization($gate))->canView(
            new ForumNodeHierarchy($this->nodes->all()),
            $forum->id(),
        );
        $canEdit = $this->authorizer->allows($actor, PostPermission::EditAny->key(), $forum->id())
            || ($ownsPost && $this->authorizer->allows($actor, PostPermission::EditOwn->key(), $forum->id()));
        if (!$canView || !$canEdit) {
            return StaffAccessDeniedResponse::create(
                $this->basePath,
                $this->authorizer->allows($actor, PermissionKey::fromString('acp.access')),
                '/threads/' . $thread->id()->value(),
            );
        }

        if ($request->method() === HttpMethod::Post) {
            return $this->save($request, $postId, $thread, $forum, $actor);
        }

        return $this->form($request, $thread, $forum, $actor, $post->body()->source(), false);
    }

    private function save(
        Request $request,
        EntityId $postId,
        Thread $thread,
        ForumNode $forum,
        EntityId $actor,
    ): Response {
        $body = $request->parsedBody()['body'] ?? null;
        if (!is_string($body)) {
            return $this->form($request, $thread, $forum, $actor, '', true);
        }

        try {
            $gate = new PermissionGate($this->authorizer, $actor);
            (new PostService(
                $this->nodes,
                $this->threads,
                $this->types,
                $this->posts,
                $gate,
                pipeline: $this->pipeline,
            ))->edit(
                $postId,
                PostBody::fromString($body),
                new DateTimeImmutable('now', new DateTimeZone('UTC')),
            );

            return Response::text('', 303)
                ->withHeader('Location', $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()))
                    . '#post-' . rawurlencode($postId->value()))
                ->withHeader('Cache-Control', 'no-store');
        } catch (PermissionDeniedException) {
            return StaffAccessDeniedResponse::create(
                $this->basePath,
                $this->authorizer->allows($actor, PermissionKey::fromString('acp.access')),
                '/threads/' . $thread->id()->value(),
            );
        } catch (InvalidArgumentException|PostOperationException) {
            return $this->form($request, $thread, $forum, $actor, $body, true);
        }
    }

    private function form(
        Request $request,
        Thread $thread,
        ForumNode $forum,
        EntityId $actor,
        string $body,
        bool $error,
    ): Response {
        $token = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        if (!is_string($token) || $token === '') {
            return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
        }
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $rawId = is_array($parameters) ? ($parameters['postId'] ?? null) : null;
        if (!is_string($rawId) || preg_match('/^[a-f0-9]{32}$/D', $rawId) !== 1) {
            return Response::text('Not Found', 404);
        }

        $threadUrl = $this->basePath->prepend('/threads/' . rawurlencode($thread->id()->value()));
        $html = '<section class="forum-compose"><div class="forum-compose-head"><div>'
            . '<span class="forum-eyebrow">MESAJI DÜZENLE</span><h1>' . self::e($thread->title()->value()) . '</h1>'
            . '<p>' . self::e($forum->title()) . ' konusundaki mesajını güncelliyorsun.</p></div>'
            . '<a class="fx-btn" href="' . self::e($threadUrl . '#post-' . rawurlencode($rawId)) . '">Konuya dön</a></div>'
            . ($error ? '<div class="forum-compose-error" role="alert">Mesaj kaydedilemedi. İçeriği kontrol edip tekrar dene.</div>' : '')
            . '<form class="forum-compose-form card" method="post" action="'
            . self::e($this->basePath->prepend('/posts/' . rawurlencode($rawId) . '/edit')) . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($token) . '">'
            . RichEditorView::render(
                'body',
                $body,
                EditorSurface::Post,
                new EditorLimits(),
                $this->basePath,
                'post-edit-editor',
                null,
                $forum->id(),
            )
            . '<div class="forum-compose-actions"><a class="fx-btn" href="' . self::e($threadUrl . '#post-'
                . rawurlencode($rawId)) . '">İptal</a><button class="fx-btn fx-btn--primary" type="submit">Değişiklikleri kaydet</button>'
            . '</div></form></section>';

        return Response::html(ProfileHtml::page(
            'Mesajı düzenle · ' . $thread->title()->value(),
            $html,
            $this->basePath,
            breadcrumbs: new BreadcrumbTrail([
                new BreadcrumbItem('Ana Sayfa', '/'),
                new BreadcrumbItem('Forumlar', '/forums'),
                new BreadcrumbItem($forum->title()),
                new BreadcrumbItem($thread->title()->value(), '/threads/' . $thread->id()->value()),
                new BreadcrumbItem('Mesajı düzenle'),
            ]),
            authenticated: true,
            viewerId: $actor->value(),
            staffAuthorizer: $this->authorizer,
            headAssets: RichEditorView::assets($this->basePath),
        ), $error ? 422 : 200)->withHeader('Cache-Control', 'private, no-store');
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
