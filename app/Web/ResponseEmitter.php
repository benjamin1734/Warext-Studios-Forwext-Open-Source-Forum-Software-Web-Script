<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Error\ErrorPage;
use Forwext\Core\Routing\BasePath;

final class ResponseEmitter
{
    public function emit(
        Response $response,
        HttpMethod $requestMethod,
        ?BasePath $basePath = null,
        string $language = 'tr',
    ): void
    {
        if ($response->status() === 403
            && in_array(strtolower($response->headers()->first('content-type') ?? ''), [
                'text/plain',
                'text/plain; charset=utf-8',
            ], true)
            && in_array(trim($response->body()), ['Forbidden', 'Permission denied.'], true)) {
            $basePath ??= new BasePath();
            $response = Response::html(ErrorPage::forbidden(
                $basePath->prepend('/'),
                $basePath->prepend('/account'),
                $language,
            ))
                ->withStatus(403)
                ->withHeader('Cache-Control', $response->headers()->first('cache-control') ?? 'no-store');
        }

        http_response_code($response->status());
        foreach ($response->headers()->all() as $name => $values) {
            foreach ($values as $index => $value) {
                header($name . ': ' . $value, $index === 0);
            }
        }

        if ($requestMethod !== HttpMethod::Head) {
            echo $response->body();
        }
    }
}
