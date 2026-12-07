<?php

declare(strict_types=1);

namespace Forwext\App\Web\PublicReference;

use Forwext\Core\Http\Middleware\MiddlewareInterface;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final readonly class PublicErrorResponseMiddleware implements MiddlewareInterface
{
    private PublicRoutingErrorResponder $errors;

    public function __construct(BasePath $basePath)
    {
        $this->errors = new PublicRoutingErrorResponder($basePath);
    }

    public function process(Request $request, RequestHandlerInterface $next): Response
    {
        $response = $next->handle($request);
        $body = strtolower(trim($response->body()));
        if ($response->status() !== 404
            || !in_array($body, ['not found', 'not found.'], true)
            || !str_starts_with(strtolower($response->headers()->first('Content-Type') ?? ''), 'text/plain')
        ) {
            return $response;
        }

        $decorated = $this->errors->notFound($request, null);
        foreach ($response->headers()->all() as $name => $values) {
            if (in_array($name, ['content-type', 'content-length'], true)) {
                continue;
            }
            $decorated = $decorated->withHeader($name, $values);
        }

        return $decorated;
    }
}
