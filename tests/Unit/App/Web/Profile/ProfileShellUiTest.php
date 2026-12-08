<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web\Profile;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Navigation\NavigationItem;
use Forwext\Core\Ui\Navigation\NavigationRegistry;
use PHPUnit\Framework\TestCase;

final class ProfileShellUiTest extends TestCase
{
    public function testSharedShellStylesheetCoversCoreForumProfileAdminAndResponsiveSurfaces(): void
    {
        $root = dirname(__DIR__, 5);
        $css = (string) file_get_contents($root . '/public/assets/site-components.css')
            . (string) file_get_contents($root . '/public/assets/site-pages.css');
        $baseCss = (string) file_get_contents($root . '/public/assets/site-base.css');
        $profile = (string) file_get_contents($root . '/app/Web/Profile/ProfileHtml.php');

        self::assertStringContainsString("assets/site-base.css", $profile);
        self::assertStringNotContainsString('.forum-home-layout{', $baseCss);
        self::assertStringNotContainsString('.thread-post{', $baseCss);
        foreach (['.top{', '.nav-account-popover{', '.forum-category{', '.thread-post{', '.profile-wall-post', '.site-footer{', '.bug-report-fab{', '@media'] as $selector) {
            self::assertStringContainsString($selector, $css);
        }
        self::assertStringContainsString("'assets/mobile-nav.js'", $profile);
        self::assertStringContainsString('data-forwext-nav-toggle', $profile);
    }

    public function testNavigationEnhancementMarksCurrentPageAndClosesMobileMenuSafely(): void
    {
        $root = dirname(__DIR__, 5);
        $asset = (string) file_get_contents($root . '/public/assets/mobile-nav.js');

        self::assertStringContainsString('aria-current', $asset);
        self::assertStringContainsString('window.matchMedia("(min-width: 921px)")', $asset);
        self::assertStringContainsString('navigation.contains(target)', $asset);
        self::assertStringContainsString('header.dataset.scrolled', $asset);
        self::assertStringContainsString('header.querySelectorAll', $asset);
        self::assertStringContainsString('sectionForPath', $asset);
        self::assertStringContainsString('relativeToBasePath', $asset);
        self::assertStringContainsString('brandHome', $asset);
        self::assertStringContainsString('data-nav-section', $asset);
        self::assertStringContainsString('activeNavSection', $asset);
        self::assertStringContainsString('forwext-nav-open', $asset);
        self::assertStringContainsString('.nav-account-menu', $asset);
        self::assertStringNotContainsString('innerHTML', $asset);
    }

    public function testSharedShellHonorsTheProvidedVisibleNavigationRegistry(): void
    {
        $navigation = new NavigationRegistry();
        $navigation->register(new NavigationItem('forums', 'Forumlar', '/forums', 50));
        $navigation->register(new NavigationItem('custom.docs', 'Dokümanlar', '/docs', 250));

        $html = ProfileHtml::page(
            'Test',
            '<p>Body</p>',
            new BasePath('/community'),
            $navigation,
        );

        $headerStart = strpos($html, '<header');
        $headerEnd = strpos($html, '</header>', $headerStart);
        self::assertIsInt($headerStart);
        self::assertIsInt($headerEnd);
        $header = substr($html, $headerStart, $headerEnd + 9 - $headerStart);
        self::assertStringContainsString('href="/community/forums"', $header);
        self::assertStringContainsString('href="/community/docs"', $header);
        self::assertStringContainsString('>Diğer</span>', $header);
        self::assertStringNotContainsString('href="/community/marketplace"', $header);
        self::assertStringNotContainsString('href="/community/members"', $header);
        self::assertStringNotContainsString('href="/community/faq"', $header);
        self::assertStringNotContainsString('data-forwext-subnav-shell', $header);
    }
}
