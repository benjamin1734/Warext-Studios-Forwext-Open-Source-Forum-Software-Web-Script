<?php

declare(strict_types=1);

namespace Forwext\App\Web\Api\V1;

use Forwext\Core\Api\V1\ApiV1EndpointDefinition;
use Forwext\Core\Api\V1\ApiV1Operation;
use Forwext\Core\Api\V1\Security\ApiV1Principal;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HttpException;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\Router;
use Forwext\Core\Social\Interaction\ReactionSummary;
use Forwext\Core\Social\Interaction\SocialInteractionException;
use Forwext\Core\Social\Interaction\SocialInteractionService;

/** Token-authenticated, permission-checked and idempotent post reaction writes. */
final readonly class ApiV1ReactionHandler implements RequestHandlerInterface
{
    public function __construct(
        private ?SocialInteractionService $interactions,
        private ApiV1EndpointDefinition $endpoint,
    ) {
    }

    public function handle(Request $request): Response
    {
        $principal = $request->attribute(ApiV1SecurityMiddleware::ATTRIBUTE_PRINCIPAL);
        if (!$principal instanceof ApiV1Principal) {
            return ApiV1ErrorResponder::error(
                'authentication_required',
                'This API resource requires an authenticated API context.',
                401,
            );
        }
        if ($this->interactions === null) {
            return ApiV1ErrorResponder::error('temporarily_unavailable', 'Reaction writes are not configured.', 503);
        }

        $postId = $this->postId($request);
        if ($postId === null) {
            return ApiV1ErrorResponder::error('invalid_request', 'Post ID is invalid.', 400);
        }

        try {
            if ($this->endpoint->operation === ApiV1Operation::PostReactionSet) {
                $payload = $request->json(8192);
                if (!is_array($payload) || array_is_list($payload)
                    || array_diff(array_keys($payload), ['reaction_key']) !== []) {
                    return ApiV1ErrorResponder::error('invalid_request', 'A JSON object with reaction_key is required.', 400);
                }
                $reactionKey = $payload['reaction_key'] ?? null;
                if (!is_string($reactionKey) || preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $reactionKey) !== 1) {
                    return ApiV1ErrorResponder::error('invalid_request', 'reaction_key is invalid.', 400);
                }
                $summary = $this->interactions->react($principal->userId, $postId, $reactionKey);
            } else {
                $summary = $this->interactions->removeReaction($principal->userId, $postId);
            }
        } catch (HttpException) {
            return ApiV1ErrorResponder::error('invalid_request', 'A valid JSON request body is required.', 400);
        } catch (PermissionDeniedException) {
            return ApiV1ErrorResponder::error('permission_denied', 'The account cannot react to this content.', 403);
        } catch (SocialInteractionException $exception) {
            $unavailable = str_contains(strtolower($exception->getMessage()), 'unavailable');
            return ApiV1ErrorResponder::error(
                $unavailable ? 'not_found' : 'reaction_rejected',
                $unavailable ? 'Post not found.' : 'The reaction cannot be applied to this post.',
                $unavailable ? 404 : 422,
            );
        }

        return Response::json(['data' => self::summary($summary)], 200)
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    private function postId(Request $request): ?EntityId
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['postId'] ?? null) : null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            return null;
        }
        return EntityId::fromString($value);
    }

    /** @return array{total:int,score:int,counts:array<string,int>} */
    private static function summary(ReactionSummary $summary): array
    {
        return [
            'total' => $summary->total,
            'score' => $summary->score,
            'counts' => $summary->counts,
        ];
    }
}
