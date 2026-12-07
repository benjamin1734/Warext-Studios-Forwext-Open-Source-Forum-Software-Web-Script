<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\App\Web\Auth\StaffAccessDeniedResponse;
use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Thread\ThreadModerationState;
use Forwext\Core\Forum\Thread\ThreadPermission;
use Forwext\Core\Forum\Thread\ThreadRepository;
use Forwext\Core\Forum\Thread\ThreadSolutionException;
use Forwext\Core\Forum\Thread\ThreadSolutionRepository;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use InvalidArgumentException;

final readonly class ThreadSolutionHandler implements RequestHandlerInterface
{
    public function __construct(
        private ThreadRepository $threads,
        private ForumNodeRepository $nodes,
        private ThreadSolutionRepository $solutions,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $rawThreadId = is_array($parameters) ? ($parameters['threadId'] ?? null) : null;
        if (!is_string($rawThreadId) || preg_match('/^[a-f0-9]{32}$/D', $rawThreadId) !== 1) {
            return Response::text('Not Found', 404);
        }

        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::text('Unauthorized', 401)->withHeader('Cache-Control', 'no-store');
        }

        $threadId = EntityId::fromString($rawThreadId);
        $thread = $this->threads->find($threadId);
        if ($thread === null || $thread->moderationState() !== ThreadModerationState::Visible) {
            return Response::text('Not Found', 404);
        }
        $forum = $this->nodes->find($thread->forumNodeId());
        if ($forum === null) {
            return Response::text('Not Found', 404);
        }
        if (!$this->authorizer->allows($actor, PermissionKey::fromString('forum.view'), $forum->id())) {
            return $this->denied($actor, $rawThreadId);
        }

        $isOwner = $thread->authorUserId() !== null && $thread->authorUserId()->equals($actor);
        $canModerate = $this->authorizer->allows($actor, ThreadPermission::Moderate->key(), $forum->id());
        if (!$isOwner && !$canModerate) {
            return $this->denied($actor, $rawThreadId);
        }

        $body = $request->parsedBody();
        $action = $body['action'] ?? null;
        if ($action === 'remove') {
            $this->solutions->remove($threadId);
            $url = $this->threadPath($rawThreadId) . '?solution=removed';
            return Response::redirect($url, 303)->withHeader('Cache-Control', 'no-store');
        }
        if ($action !== 'mark') {
            return Response::text('Bad Request', 400);
        }

        $rawPostId = $body['post_id'] ?? null;
        if (!is_string($rawPostId) || preg_match('/^[a-f0-9]{32}$/D', $rawPostId) !== 1) {
            return Response::text('Bad Request', 400);
        }

        try {
            $this->solutions->mark(
                $threadId,
                EntityId::fromString($rawPostId),
                $actor,
                new DateTimeImmutable('now', new DateTimeZone('UTC')),
            );
        } catch (ThreadSolutionException|InvalidArgumentException) {
            return Response::text('Bad Request', 400);
        }

        return Response::redirect(
            $this->threadPath($rawThreadId) . '?solution=marked#post-' . rawurlencode($rawPostId),
            303,
        )->withHeader('Cache-Control', 'no-store');
    }

    private function threadPath(string $threadId): string
    {
        return $this->basePath->prepend('/threads/' . rawurlencode($threadId));
    }

    private function denied(EntityId $actor, string $threadId): Response
    {
        return StaffAccessDeniedResponse::create(
            $this->basePath,
            $this->authorizer->allows($actor, PermissionKey::fromString('acp.access')),
            '/threads/' . $threadId,
        );
    }
}
