<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Http\Middleware\MiddlewareInterface;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

/** Applies the configured site-wide maintenance gate before route dispatch. */
final readonly class MaintenanceModeMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ConfigRepository $config,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $permissions,
        private BasePath $basePath,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $next): Response
    {
        if (!$this->config->requireBool('app.maintenance')) {
            return $next->handle($request);
        }

        $path = parse_url($request->uri(), PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $base = rtrim($this->basePath->value(), '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base)) ?: '/';
        }

        if ($this->isOperationalPath($path)) {
            return $next->handle($request);
        }

        $actor = $this->viewers->resolve($request);
        if ($actor !== null && $this->permissions->allows($actor, PermissionKey::fromString('system.maintenance.manage'))) {
            return $next->handle($request);
        }

        $english = SiteLanguage::currentFromGlobals() === 'en';
        $title = $english ? 'We’ll be back shortly' : 'Kısa süre içinde geri döneceğiz';
        $description = $english
            ? 'Forwext is temporarily unavailable while we carry out scheduled maintenance.'
            : 'Planlı bakım çalışması sırasında Forwext’e kısa bir süre erişilemiyor.';
        $status = $english ? 'SCHEDULED MAINTENANCE' : 'PLANLI BAKIM';
        $refresh = $english ? 'Check again' : 'Yeniden kontrol et';
        $home = htmlspecialchars($this->basePath->prepend('/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
            . '<title>' . $title . ' · Forwext</title><style>'
            . ':root{color-scheme:light;--green:#117547;--deep:#10251b;--ink:#203229;--muted:#64736a;--line:#dfe8e1;--wash:#f3f7f4}'
            . '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(ellipse at 50% 0,#e6f2ea 0,transparent 52%),var(--wash);font:16px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink)}'
            . 'main{width:min(100%,600px);padding:clamp(28px,6vw,56px);border:1px solid var(--line);border-radius:24px;background:#fff;box-shadow:0 24px 70px #183c2720;text-align:center}'
            . '.brand{display:inline-flex;align-items:center;gap:10px;margin-bottom:36px;font-weight:800;font-size:19px}.mark{display:grid;place-items:center;width:42px;height:42px;border-radius:13px;background:var(--deep);color:#5bd49a;font-size:23px}'
            . '.status{margin:0 0 9px;color:var(--green);font-size:12px;font-weight:800;letter-spacing:.14em}.symbol{display:grid;place-items:center;width:62px;height:62px;margin:0 auto 22px;border:1px solid #cce5d5;border-radius:18px;background:#edf7f0;color:var(--green);font-size:27px}'
            . 'h1{margin:0;font-size:clamp(27px,5vw,38px);line-height:1.15;letter-spacing:-.03em}p{margin:14px auto 26px;max-width:440px;color:var(--muted)}a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border-radius:11px;background:var(--green);color:white;text-decoration:none;font-weight:750}a:focus-visible{outline:3px solid #8ed7ae;outline-offset:3px}'
            . '</style></head><body><main><div class="brand"><span class="mark" aria-hidden="true">F</span><span>Forwext</span></div>'
            . '<div class="symbol" aria-hidden="true">◷</div><p class="status">' . $status . '</p><h1>' . $title . '</h1><p>' . $description . '</p>'
            . '<a href="' . $home . '">' . $refresh . '</a></main></body></html>';

        return Response::html($html, 503)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->withHeader('Retry-After', '3600')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }

    private function isOperationalPath(string $path): bool
    {
        if ($path === '/sw.js') return true;
        foreach ([
            '/health', '/login', '/logout', '/mfa/', '/oauth/', '/email/verify', '/password/',
            '/assets/', '/favicon', '/manifest.webmanifest',
            '/payments/webhooks/', '/subscriptions/payments/webhooks/',
        ] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix)) {
                return true;
            }
        }
        return false;
    }
}
