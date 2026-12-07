<?php

declare(strict_types=1);

namespace Forwext\App\Web\Auth;

use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

/**
 * Normalizes legacy 401 responses without changing JSON or download contracts.
 */
final readonly class AuthenticationRequiredResponseDecorator
{
    public function __construct(private BasePath $basePath)
    {
    }

    public function decorate(Request $request, Response $response): Response
    {
        if ($response->status() !== 401 || trim($response->body()) !== 'Authentication required.') {
            return $response;
        }

        $accept = strtolower($request->headers()->line('accept') ?? '');
        if ($request->isJson() || str_contains($accept, 'application/json')) {
            return Response::json([
                'error' => 'authentication_required',
                'message' => 'Authentication required.',
            ], 401)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        // Non-browser clients such as CSV downloads keep their text contract.
        if ($accept !== '' && !str_contains($accept, 'text/html') && !str_contains($accept, 'application/xhtml+xml')) {
            return $response;
        }

        [$title, $description] = $this->context($request);

        return Response::html(AuthenticationRequiredHtml::page(
            $title,
            $description,
            $this->basePath,
        ), 401)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }

    /** @return array{0:string,1:string} */
    private function context(Request $request): array
    {
        $path = parse_url($request->uri(), PHP_URL_PATH);
        $route = is_string($path) ? ($this->basePath->strip($path) ?? $path) : '';

        return match (true) {
            str_starts_with($route, '/admin') => [
                'Administration',
                'Yönetim araçlarına erişmek için giriş yapmalısın.',
            ],
            str_starts_with($route, '/account') => [
                'Hesap merkezi',
                'Hesap özelliklerini kullanmak için giriş yapmalısın.',
            ],
            str_starts_with($route, '/marketplace') => [
                'Marketplace',
                'Marketplace işlemlerine devam etmek için giriş yapmalısın.',
            ],
            str_starts_with($route, '/support') => [
                'Destek',
                'Destek alanına erişmek için giriş yapmalısın.',
            ],
            str_starts_with($route, '/servers') => [
                'Minecraft sunucuları',
                'Sunucu işlemlerini kullanmak için giriş yapmalısın.',
            ],
            str_starts_with($route, '/giveaways') => [
                'Çekilişler',
                'Çekiliş işlemlerine devam etmek için giriş yapmalısın.',
            ],
            str_starts_with($route, '/forum') || str_starts_with($route, '/threads') => [
                'Forum',
                'Forum işlemlerine devam etmek için giriş yapmalısın.',
            ],
            default => [
                'Forwext',
                'Bu özelliğe erişmek için giriş yapmalısın.',
            ],
        };
    }
}
