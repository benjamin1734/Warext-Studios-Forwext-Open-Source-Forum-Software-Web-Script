<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Http;

use Forwext\Core\Http\Error\ErrorPage;
use PHPUnit\Framework\TestCase;

final class ErrorPageThemeTest extends TestCase
{
    public function testSystemThemeFollowsOperatingSystemPreference(): void
    {
        $previous = $_COOKIE['forwext_theme'] ?? null;
        $_COOKIE['forwext_theme'] = 'system';

        try {
            $html = ErrorPage::render('test-reference');
        } finally {
            if ($previous === null) {
                unset($_COOKIE['forwext_theme']);
            } else {
                $_COOKIE['forwext_theme'] = $previous;
            }
        }

        self::assertStringContainsString('data-forwext-theme-preference="system"', $html);
        self::assertStringContainsString('@media(prefers-color-scheme:dark)', $html);
        self::assertStringContainsString('.error-card{border-color:#293a30', $html);
    }

    public function testExplicitLightThemeDoesNotInjectDarkStyles(): void
    {
        $previous = $_COOKIE['forwext_theme'] ?? null;
        $_COOKIE['forwext_theme'] = 'light';

        try {
            $html = ErrorPage::forbidden();
        } finally {
            if ($previous === null) {
                unset($_COOKIE['forwext_theme']);
            } else {
                $_COOKIE['forwext_theme'] = $previous;
            }
        }

        self::assertStringContainsString('data-forwext-theme="light"', $html);
        self::assertStringContainsString('data-forwext-theme-preference="light"', $html);
        self::assertStringNotContainsString('@media(prefers-color-scheme:dark)', $html);
        self::assertStringNotContainsString(':root{color-scheme:dark}', $html);
    }

    public function testForbiddenPageUsesBasePathAndSelectedLanguage(): void
    {
        $html = ErrorPage::forbidden('/community/', '/community/account', 'en');

        self::assertStringContainsString('<html lang="en"', $html);
        self::assertStringContainsString('href="/community/">Return home', $html);
        self::assertStringContainsString('href="/community/account">My account', $html);
    }

    public function testErrorPageUsesSelectedLanguageAndBasePath(): void
    {
        $html = ErrorPage::render('reference-123', '/community/', 'en');

        self::assertStringContainsString('<html lang="en"', $html);
        self::assertStringContainsString('The request could not be completed', $html);
        self::assertStringContainsString('href="/community/">Return home', $html);
    }
}
