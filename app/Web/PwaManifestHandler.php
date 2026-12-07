<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

/** Serves the install manifest through PHP so MIME behavior is host independent. */
final readonly class PwaManifestHandler implements RequestHandlerInterface
{
    public function __construct(private BasePath $basePath)
    {
    }

    public function handle(Request $request): Response
    {
        $root = $this->basePath->prepend('/');
        $manifest = [
            'name' => 'Forwext Community Forum',
            'short_name' => 'Forwext',
            'description' => 'Kaynak kodu erişilebilir modern topluluk forum altyapısı.',
            'lang' => 'tr-TR',
            'dir' => 'ltr',
            'start_url' => $root,
            'scope' => $root,
            'display' => 'standalone',
            'orientation' => 'any',
            'theme_color' => '#10251a',
            'background_color' => '#f3f7f4',
            'icons' => [[
                'src' => $this->basePath->prepend('/assets/forwext-icon.svg'),
                'sizes' => 'any',
                'type' => 'image/svg+xml',
                'purpose' => 'any maskable',
            ]],
        ];

        return Response::json($manifest)
            ->withHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=300')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
