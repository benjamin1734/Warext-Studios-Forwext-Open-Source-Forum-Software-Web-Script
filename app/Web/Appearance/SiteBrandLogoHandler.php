<?php

declare(strict_types=1);

namespace Forwext\App\Web\Appearance;

use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\Router;
use Forwext\Core\Storage\StorageDriver;
use Forwext\Core\Storage\StoragePath;
use Forwext\Core\Storage\StorageVisibility;
use Throwable;

final readonly class SiteBrandLogoHandler implements RequestHandlerInterface
{
    public function __construct(private StorageDriver $storage) {}

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $filename = is_array($parameters) ? ($parameters['filename'] ?? null) : null;
        if (!is_string($filename) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/D', $filename) !== 1) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        try {
            $contents = $this->storage->read(
                StoragePath::fromString('site-brand/' . $filename),
                StorageVisibility::Public,
            );
        } catch (Throwable) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        if ($contents === '' || strlen($contents) > 2_097_152) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        $info = @getimagesizefromstring($contents);
        $mime = is_array($info) ? ($info['mime'] ?? null) : null;
        $expectedMime = match (pathinfo($filename, PATHINFO_EXTENSION)) {
            'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', default => null,
        };
        if (!is_string($mime) || $mime !== $expectedMime) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        return (new Response($contents))
            ->withHeader('Content-Type', $mime)
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cross-Origin-Resource-Policy', 'same-site')
            ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }
}
