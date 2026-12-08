<?php

declare(strict_types=1);

namespace Forwext\App\Web\Api\V1;

use Forwext\Core\Api\V1\ApiV1EndpointDefinition;
use Forwext\Core\Api\V1\ApiV1EndpointRegistry;
use Forwext\Core\Api\V1\ApiV1Operation;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;

final readonly class ApiV1OpenApiHandler implements RequestHandlerInterface
{
    public function __construct(private ApiV1EndpointRegistry $registry)
    {
    }

    public function handle(Request $request): Response
    {
        $paths = [];
        foreach ($this->registry->all() as $endpoint) {
            if ($endpoint->path === '/api/v1') {
                continue;
            }
            $path = preg_replace('/\{([a-zA-Z][a-zA-Z0-9_]*)\}/', '{$1}', $endpoint->path);
            if (!is_string($path)) {
                continue;
            }

            $operation = [
                'operationId' => str_replace('.', '_', $endpoint->routeName),
                'summary' => $this->summary($endpoint),
                'tags' => [$endpoint->resource?->value ?? 'system'],
                'responses' => $this->responses(),
            ];
            if ($endpoint->public) {
                // OpenAPI's root security requirement is inherited by operations.
                // Explicitly clearing it keeps public endpoints anonymous in generated clients.
                $operation['security'] = [];
            } else {
                $operation['security'] = [['apiKeyAuth' => []]];
                $operation['responses']['401'] = ['description' => 'Authentication required'];
                $operation['responses']['403'] = ['description' => 'Insufficient scope or permission'];
            }

            $parameters = [];
            foreach (array_keys($endpoint->requirements) as $name) {
                $parameters[] = [
                    'name' => $name,
                    'in' => 'path',
                    'required' => true,
                    'schema' => ['type' => 'string', 'pattern' => $endpoint->requirements[$name]],
                ];
            }
            if ($this->isPaginated($endpoint->operation)) {
                $parameters[] = ['name' => 'page', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]];
                $parameters[] = ['name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20]];
            }
            if ($parameters !== []) {
                $operation['parameters'] = $parameters;
            }
            if ($endpoint->operation === ApiV1Operation::PostReactionSet) {
                $operation['requestBody'] = [
                    'required' => true,
                    'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['reaction_key'],
                        'properties' => ['reaction_key' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,31}$']],
                        'additionalProperties' => false,
                    ]]],
                ];
                $operation['responses']['400'] = ['description' => 'Invalid request body or reaction key'];
                $operation['responses']['404'] = ['description' => 'Post is unavailable'];
                $operation['responses']['422'] = ['description' => 'Reaction is not permitted for this content'];
            } elseif ($endpoint->operation === ApiV1Operation::PostReactionRemove) {
                $operation['responses']['400'] = ['description' => 'Invalid post identifier'];
                $operation['responses']['404'] = ['description' => 'Post is unavailable'];
                $operation['responses']['422'] = ['description' => 'Reaction is not permitted for this content'];
            }

            foreach ($endpoint->methods as $method) {
                $paths[$path][strtolower($method->value)] = $operation;
            }
        }

        return Response::json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Forwext API',
                'version' => '1.0',
                'description' => 'Forwext forum, community, marketplace and support API v1.',
            ],
            'servers' => [['url' => '/']],
            'security' => [['apiKeyAuth' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'apiKeyAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Forwext API key',
                    ],
                ],
                'schemas' => [
                    'ApiError' => [
                        'type' => 'object',
                        'required' => ['error'],
                        'properties' => [
                            'error' => [
                                'type' => 'object',
                                'required' => ['code', 'message'],
                                'properties' => [
                                    'code' => ['type' => 'string'],
                                    'message' => ['type' => 'string'],
                                    'details' => ['type' => 'object', 'additionalProperties' => true],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ])->withHeader('Cache-Control', 'public, max-age=300')->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /** @return array<string, array<string, mixed>> */
    private function responses(): array
    {
        $json = ['content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]]]];
        $error = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiError']]]];

        return [
            '200' => ['description' => 'Successful response', ...$json],
            '400' => ['description' => 'Invalid request', ...$error],
            '404' => ['description' => 'Resource not found', ...$error],
            '405' => ['description' => 'Method not allowed', ...$error],
            '429' => ['description' => 'Rate limit exceeded', ...$error],
            '500' => ['description' => 'Internal server error', ...$error],
        ];
    }

    private function summary(ApiV1EndpointDefinition $endpoint): string
    {
        return match ($endpoint->operation) {
            ApiV1Operation::UserShow => 'Show a public user profile',
            ApiV1Operation::ForumIndex => 'List public forums',
            ApiV1Operation::ForumShow => 'Show a public forum',
            ApiV1Operation::ForumThreads => 'List threads in a forum',
            ApiV1Operation::ThreadShow => 'Show a discussion thread',
            ApiV1Operation::ThreadPosts => 'List posts in a discussion thread',
            ApiV1Operation::PostShow => 'Show a discussion post',
            ApiV1Operation::ConversationIndex => 'List the authenticated user conversations',
            ApiV1Operation::NotificationIndex => 'List the authenticated user notifications',
            ApiV1Operation::ModuleIndex => 'List public modules',
            ApiV1Operation::MarketplaceIndex => 'List marketplace listings',
            ApiV1Operation::MarketplaceShow => 'Show a marketplace listing',
            ApiV1Operation::SupportCategoryIndex => 'List support categories',
            ApiV1Operation::SupportTicketIndex => 'List the authenticated user support tickets',
            ApiV1Operation::PostReactionSet => 'Set the authenticated user reaction on a visible post',
            ApiV1Operation::PostReactionRemove => 'Remove the authenticated user reaction from a visible post',
            ApiV1Operation::ServiceDocument => 'Show the API service document',
        };
    }

    private function isPaginated(ApiV1Operation $operation): bool
    {
        return in_array($operation, [
            ApiV1Operation::ForumIndex,
            ApiV1Operation::ForumThreads,
            ApiV1Operation::ThreadPosts,
            ApiV1Operation::ConversationIndex,
            ApiV1Operation::NotificationIndex,
            ApiV1Operation::ModuleIndex,
            ApiV1Operation::MarketplaceIndex,
            ApiV1Operation::SupportCategoryIndex,
            ApiV1Operation::SupportTicketIndex,
        ], true);
    }
}
