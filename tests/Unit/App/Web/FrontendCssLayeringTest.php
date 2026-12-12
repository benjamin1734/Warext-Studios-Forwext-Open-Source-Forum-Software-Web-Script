<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FrontendCssLayeringTest extends TestCase
{
    public function testNativeShellLoadsTheGeneratedCoreBundleAndNoDuplicatedSourceAssets(): void
    {
        $root = dirname(__DIR__, 4);
        $profile = (string) file_get_contents($root . '/app/Web/Profile/ProfileHtml.php');
        $bundle = (string) file_get_contents($root . '/public/assets/site-core.css');

        self::assertStringContainsString("assets/site-core.css", $profile);
        foreach ([
            'site-base.css', 'site-components.css', 'site-pages.css',
            'site-modern.css', 'site-dark.css', 'page-loader.css',
        ] as $source) {
            self::assertStringContainsString('/* Source: ' . $source . ' */', $bundle);
            self::assertStringNotContainsString('assets/' . $source, $profile);
        }
        self::assertStringNotContainsString('assets/page-loader.css', $profile);
        self::assertSame(substr_count($bundle, '{'), substr_count($bundle, '}'));
        self::assertStringContainsString('data-forwext-theme="dark"', $bundle);
    }

    public function testGeneratedBundleMatchesItsOrderedSourcesByteForByte(): void
    {
        $root = dirname(__DIR__, 4);
        $sources = [
            'site-base.css', 'site-components.css', 'site-pages.css',
            'site-modern.css', 'site-dark.css', 'page-loader.css',
        ];
        $expected = '';
        foreach ($sources as $source) {
            $contents = file_get_contents($root . '/public/assets/' . $source);
            if (!is_string($contents)) {
                throw new RuntimeException('A source stylesheet is missing: ' . $source);
            }
            $expected .= '/* Source: ' . $source . " */\n"
                . rtrim(str_replace(["\r\n", "\r"], "\n", $contents)) . "\n";
        }

        self::assertSame($expected, file_get_contents($root . '/public/assets/site-core.css'));
    }

    public function testForumStoreUsesThemeAwareSharedStylesInsteadOfInlineCss(): void
    {
        $root = dirname(__DIR__, 4);
        $handler = (string) file_get_contents($root . '/app/Web/Store/ForumStoreHandler.php');
        $source = (string) file_get_contents($root . '/public/assets/site-pages.css');
        $bundle = (string) file_get_contents($root . '/public/assets/site-core.css');

        self::assertStringNotContainsString('<style>', $handler);
        self::assertStringContainsString('.store-wrap', $source);
        self::assertStringContainsString('.store-wrap', $bundle);
        self::assertStringContainsString('var(--panel2)', $source);
        self::assertStringContainsString(':focus-visible', $source);
        self::assertStringContainsString('@media(max-width:640px)', $source);
    }
}
