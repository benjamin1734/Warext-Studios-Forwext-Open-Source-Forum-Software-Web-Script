<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use Forwext\Core\Http\ConditionalAssetResponse;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

/** Serves only the bundled worker, including when the document root is the project root. */
final readonly class PwaServiceWorkerHandler implements RequestHandlerInterface
{
    public function __construct(private string $workerFile, private BasePath $basePath)
    {
    }

    public function handle(Request $request): Response
    {
        $body = is_file($this->workerFile) ? @file_get_contents($this->workerFile) : false;
        if (!is_string($body) || $body === '') {
            return Response::text('Service worker unavailable', 503)->withHeader('Cache-Control', 'no-store');
        }
        return ConditionalAssetResponse::create(
            $request, $body, 'application/javascript; charset=utf-8', 'no-cache',
        )->withHeader('Service-Worker-Allowed', $this->basePath->prepend('/'));
    }
}
