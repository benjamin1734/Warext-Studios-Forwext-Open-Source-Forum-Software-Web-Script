<?php

declare(strict_types=1);

namespace Forwext\App\Web\Social;

use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Social\Interaction\ReactionReceivedEntry;
use Forwext\Core\Social\Interaction\SocialInteractionException;
use Forwext\Core\Social\Interaction\SocialInteractionService;

final readonly class ReactionReceivedHandler implements RequestHandlerInterface
{
    public function __construct(
        private SocialInteractionService $service,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        $html = $this->wantsHtml($request);
        if ($actor === null) {
            if ($html) {
                return Response::html(AuthenticationRequiredHtml::page(
                    'Alınan reaksiyonlar',
                    'Sana gelen reaksiyonları görmek için giriş yapmalısın.',
                    $this->basePath,
                ), 401)->withHeader('Cache-Control', 'private, no-store')
                    ->withHeader('X-Robots-Tag', 'noindex,nofollow');
            }

            return Response::json(['error' => 'authentication_required'], 401)
                ->withHeader('Cache-Control', 'no-store');
        }
        $page = $this->page($request->query()['page'] ?? null);
        $limit = $html ? 30 : $this->integerQuery($request, 'limit', 50);
        $offset = $html ? ($page - 1) * 30 : $this->integerQuery($request, 'offset', 0);
        try {
            $items = $this->service->reactionsReceived($actor, $limit + 1, $offset);
        } catch (SocialInteractionException) {
            return Response::json(['error' => 'invalid_pagination'], 400)->withHeader('Cache-Control', 'private, no-store');
        }
        $hasMore = count($items) > $limit;
        if ($hasMore) array_pop($items);
        if ($html) {
            return Response::html(ReactionReceivedHtml::page($items, $page, $hasMore, $this->basePath))
                ->withHeader('Cache-Control', 'private, no-store')->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }
        return Response::json([
            'items' => array_map(static fn (ReactionReceivedEntry $item): array => [
                'post_id' => $item->postId->value(),
                'reactor_username' => $item->reactorUsername,
                'reaction_key' => $item->reactionKey,
                'reaction_label' => $item->reactionLabel,
                'reacted_at_utc' => $item->reactedAtUtc,
                'thread_id' => $item->threadId->value(),
                'thread_title' => $item->threadTitle,
                'post_position' => $item->postPosition,
            ], $items),
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => $hasMore,
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    private function wantsHtml(Request $request): bool
    {
        return str_contains(strtolower($request->headers()->line('accept') ?? ''), 'text/html');
    }

    private function page(mixed $raw): int
    {
        if (is_int($raw) && $raw >= 1 && $raw <= 10000) return $raw;
        if (is_string($raw) && preg_match('/^[1-9][0-9]{0,3}$/D', $raw) === 1) return (int) $raw;
        return 1;
    }

    private function integerQuery(Request $request, string $name, int $default): int
    {
        $raw = $request->query()[$name] ?? null;
        if (!is_string($raw) || preg_match('/^[0-9]{1,7}$/D', $raw) !== 1) return $default;
        $max = $name === 'offset' ? 1_000_000 : 100;
        return min($max, max(0, (int) $raw));
    }
}
