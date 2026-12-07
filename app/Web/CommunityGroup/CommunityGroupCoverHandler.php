<?php

declare(strict_types=1);

namespace Forwext\App\Web\CommunityGroup;

use Forwext\Core\CommunityGroup\CommunityGroupCoverService;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\HeaderBag;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\Router;

final readonly class CommunityGroupCoverHandler implements RequestHandlerInterface
{
    public function __construct(private CommunityGroupCoverService $covers, private string $kind)
    {
    }

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['groupId'] ?? null) : null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        $cover = $this->covers->read(EntityId::fromString($value), $this->kind);
        if ($cover === null) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        return new Response($cover->contents, 200, new HeaderBag([
            'Content-Type'=>$cover->contentType,
            'Content-Length'=>(string) strlen($cover->contents),
            'Cache-Control'=>'public, max-age=300',
            'X-Content-Type-Options'=>'nosniff',
            'Content-Security-Policy'=>"default-src 'none'; sandbox",
        ]));
    }
}
