<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use Forwext\App\Web\Account\AccountDashboardHtml;
use Forwext\Core\Routing\BasePath;
use PHPUnit\Framework\TestCase;

final class AccountDashboardWebSurfaceTest extends TestCase
{
    public function testFactoryRegistersAuthenticatedNativeAccountCenter(): void
    {
        $root = dirname(__DIR__, 4);
        $factory = (string) file_get_contents($root . '/app/Web/WebApplicationFactory.php');
        $handler = (string) file_get_contents($root . '/app/Web/Account/AccountDashboardHandler.php');

        self::assertStringContainsString("'account.index'", $factory);
        self::assertStringContainsString("new PathTemplate('/account')", $factory);
        self::assertStringContainsString('new AccountDashboardHandler(', $factory);
        self::assertStringContainsString('$actor = $this->viewers->resolve($request);', $handler);
        self::assertStringContainsString('if ($actor === null)', $handler);
        self::assertStringContainsString('private, no-store', $handler);
        self::assertStringContainsString('X-Robots-Tag', $handler);
    }

    public function testAccountCenterLinksExistingNativeAccountSurfaces(): void
    {
        $html = AccountDashboardHtml::page(
            new BasePath('/community'),
            'test-member',
            false,
            [],
            [],
            null,
            null,
            [],
            ['post_count'=>0,'thread_count'=>0,'follower_count'=>0,'following_count'=>0,'reaction_count'=>0],
        );

        foreach ([
            '/community/account/conversations',
            '/community/account/notifications',
            '/community/account/notification-settings',
            '/community/account/preferences',
            '/community/account/profile',
            '/community/account/profile-url',
            '/community/account/profile-activity',
            '/community/account/bookmarks',
            '/community/account/referrals',
            '/community/account/sessions',
            '/community/account/upgrades',
            '/community/account/spellcheck-dictionary',
            '/community/account/discipline',
            '/community/bugs',
        ] as $path) {
            self::assertStringContainsString($path, $html);
        }
        self::assertStringContainsString('Hesap Özeti', $html);
        self::assertStringContainsString('account-dashboard-grid', $html);
        self::assertStringContainsString('account-dashboard-nav', $html);
        self::assertStringContainsString('account-dashboard-nav-link', $html);
    }

    public function testMemberNavigationExposesAccountCenterWithoutChangingAnonymousNavigation(): void
    {
        $root = dirname(__DIR__, 4);
        $navigation = (string) file_get_contents($root . '/core/Ui/Navigation/NavigationRegistry.php');
        $css = (string) file_get_contents($root . '/public/assets/site-base.css')
            . (string) file_get_contents($root . '/public/assets/site-components.css')
            . (string) file_get_contents($root . '/public/assets/site-pages.css');

        self::assertStringContainsString("'account.own'", $navigation);
        self::assertStringContainsString("'conversations.own'", $navigation);
        self::assertStringContainsString("'Hesabım'", $navigation);
        self::assertStringContainsString("NavigationAudience::Member", $navigation);
        self::assertStringContainsString('.account-center-layout', $css);
        self::assertStringContainsString('.account-center-nav', $css);
    }
}
