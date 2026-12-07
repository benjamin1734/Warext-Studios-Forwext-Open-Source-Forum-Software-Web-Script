<?php

declare(strict_types=1);

namespace Forwext\App\Web\Navigation;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Profile\StaffNavigation;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Http\Middleware\MiddlewareInterface;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Throwable;

/** Adds permission-filtered staff shortcuts to every standard HTML shell. */
final readonly class StaffShortcutsMiddleware implements MiddlewareInterface
{
    private const UTILITY_NAVIGATION_PATTERN = '~<nav\b(?=[^>]*\baria-label\s*=\s*(?:"Üst bağlantılar"|\'Üst bağlantılar\'))[^>]*>~u';

    public function __construct(
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private BasePath $basePath,
    ) {
    }

    /** Remove any cached personalized staff links when identity or permissions cannot be checked. */
    public static function failClosed(Response $response): Response
    {
        $body = preg_replace(
            '~<span\b(?=[^>]*\bclass="utility-staff-shortcuts")[^>]*>.*?</span>~su',
            '',
            $response->body(),
        ) ?? $response->body();
        $body = preg_replace(
            '~<section\b(?=[^>]*\bdata-account-group="staff")[^>]*>.*?</section>~su',
            '',
            $body,
        ) ?? $body;
        $body = preg_replace(
            '~<details\b(?=[^>]*\bdata-staff-tools-menu)[^>]*>.*?</details>~su',
            '',
            $body,
        ) ?? $body;
        if ($body === $response->body()) {
            return $response;
        }

        return new Response(
            $body,
            $response->status(),
            $response->headers()->with('Cache-Control', 'private, no-store'),
        );
    }

    /** Recognize the shared utility navigation even when a shell adds attributes or changes quote style. */
    public static function hasUtilityNavigation(string $html): bool
    {
        return preg_match(self::UTILITY_NAVIGATION_PATTERN, $html) === 1;
    }

    public function process(Request $request, RequestHandlerInterface $next): Response
    {
        $response = $next->handle($request);
        $contentType = $response->headers()->first('Content-Type') ?? '';
        $body = $response->body();
        $navigationPattern = str_replace('<nav', '(<nav', self::UTILITY_NAVIGATION_PATTERN);
        $navigationPattern = str_replace('>~u', '>)(.*?)</nav>~su', $navigationPattern);
        if (!str_contains(strtolower($contentType), 'text/html')
            || preg_match($navigationPattern, $body) !== 1
        ) {
            return $response;
        }

        $shortcutPattern = '~<span\b(?=[^>]*\bclass="utility-staff-shortcuts")[^>]*>.*?</span>~su';
        $hadShortcuts = preg_match($shortcutPattern, $body) === 1;
        $body = preg_replace($shortcutPattern, '', $body) ?? $body;
        $accountGroupPattern = '~<section\b(?=[^>]*\bdata-account-group="staff")[^>]*>.*?</section>~su';
        $hadAccountGroup = preg_match($accountGroupPattern, $body) === 1;
        $body = preg_replace($accountGroupPattern, '', $body) ?? $body;
        $mobileMenuPattern = '~<details\b(?=[^>]*\bdata-staff-tools-menu)[^>]*>.*?</details>~su';
        $hadMobileMenu = preg_match($mobileMenuPattern, $body) === 1;
        $body = preg_replace($mobileMenuPattern, '', $body) ?? $body;
        try {
            $actor = $this->viewers->resolve($request);
        } catch (Throwable $failure) {
            // Staff chrome is optional. If session storage is unavailable,
            // remove any previously rendered personalized links and let the
            // underlying public page keep its own graceful-degradation path.
            error_log('Forwext staff shortcuts session lookup unavailable (' . $failure::class . '); hiding staff links.');
            return $hadShortcuts || $hadAccountGroup || $hadMobileMenu
                ? new Response($body, $response->status(), $response->headers()->with('Cache-Control', 'private, no-store'))
                : $response;
        }
        if ($actor === null) {
            return $hadShortcuts || $hadAccountGroup || $hadMobileMenu
                ? new Response($body, $response->status(), $response->headers()->with('Cache-Control', 'private, no-store'))
                : $response;
        }

        try {
            $links = StaffNavigation::links($actor, $this->authorizer);
            $accountLinks = StaffNavigation::accountLinks($links, $actor, $this->authorizer);
        } catch (Throwable $failure) {
            // Permission-store trouble must never grant access or break a
            // normal forum page. Resolve both staff menus together and fail closed.
            error_log('Forwext staff navigation permission lookup unavailable (' . $failure::class . '); hiding staff links.');
            $links = [];
            $accountLinks = [];
        }
        $shortcuts = StaffNavigation::render($links, $this->basePath);
        $accountGroup = StaffNavigation::renderAccountGroup($accountLinks, $this->basePath);
        if ($shortcuts === '' && !$hadShortcuts && $accountGroup === '' && !$hadAccountGroup && !$hadMobileMenu) {
            return $response;
        }

        if ($shortcuts !== '') {
            $body = preg_replace_callback(
                $navigationPattern,
                static fn (array $matches): string => $matches[1] . $matches[2] . $shortcuts . '</nav>',
                $body,
                1,
                $count,
            ) ?? $body;
            if ($count !== 1) {
                return $response;
            }
        }

        // The utility row is intentionally hidden on narrow screens. Keep the
        // same permission-filtered destinations available in the account menu
        // so staff can reach their tools on every responsive page shell.
        $accountFooterPattern = '~<div\b(?=[^>]*\bclass\s*=\s*(?:"[^"]*\bnav-popover-footer\b[^"]*"|\'[^\']*\bnav-popover-footer\b[^\']*\'))[^>]*>~u';
        $accountFooterCount = 0;
        if ($accountGroup !== '') {
            $body = preg_replace_callback(
                $accountFooterPattern,
                static fn (array $matches): string => $accountGroup . $matches[0],
                $body,
                1,
                $accountFooterCount,
            ) ?? $body;
        }

        // Some public page handlers render the shared shell in guest mode even
        // for a signed-in viewer. In that case there is no account popover to
        // hold staff links, and the utility row is hidden on mobile. Add the
        // same permission-filtered destinations to the collapsed primary menu.
        if ($accountGroup !== '' && $accountFooterCount === 0) {
            $mobileMenu = StaffNavigation::renderMobileMenu($accountLinks, $this->basePath);
            if ($mobileMenu !== '') {
                $primaryNavigationPattern = '~<nav\b(?=[^>]*\baria-label\s*=\s*(?:"Ana navigasyon"|\'Ana navigasyon\'))[^>]*>(.*?)</nav>~su';
                $body = preg_replace_callback(
                    $primaryNavigationPattern,
                    static fn (array $matches): string => str_replace('</nav>', $mobileMenu . '</nav>', $matches[0]),
                    $body,
                    1,
                    $primaryNavigationCount,
                ) ?? $body;
            }
        }

        // Rebuild personalized shortcuts for the current actor. This also
        // strips a cached staff menu when the current visitor lacks access.
        return new Response($body, $response->status(), $response->headers()->with('Cache-Control', 'private, no-store'));
    }
}
