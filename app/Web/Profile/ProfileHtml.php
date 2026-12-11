<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\App\Web\AssetUrl;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\Admin\Navigation\AdminNavigationRegistry;
use Forwext\Core\Admin\Navigation\AdminNavigationSection;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use Forwext\Core\Ui\DesignToken\DesignTokenCatalog;
use Forwext\Core\Ui\DesignToken\DesignTokenCssCompiler;
use Forwext\Core\Ui\Appearance\ComponentAppearanceCssCompiler;
use Forwext\Core\Ui\Appearance\Background\BackgroundCssCompiler;
use Forwext\Core\Ui\Appearance\Background\BackgroundRegistry;
use Forwext\Core\Ui\Appearance\ComponentAppearanceRegistry;
use Forwext\Core\Ui\Responsive\ResponsiveCssCompiler;
use Forwext\Core\Ui\Responsive\ResponsiveRegistry;
use Forwext\Core\Ui\Navigation\NavigationPlacement;
use Forwext\Core\Ui\Navigation\NavigationRegistry;
use Forwext\Core\Ui\Navigation\NavigationRuntime;
use Forwext\Core\Ui\Widget\WidgetContext;
use Forwext\Core\Ui\Widget\WidgetRegistry;
use Forwext\Core\Ui\Widget\WidgetRenderService;

final class ProfileHtml
{
    public static function page(
        string $title,
        string $content,
        BasePath $basePath,
        ?NavigationRegistry $navigation = null,
        ?BreadcrumbTrail $breadcrumbs = null,
        bool $authenticated = false,
        ?WidgetRenderService $widgetRenderer = null,
        ?string $viewerId = null,
        string $headAssets = '',
        ?PermissionAuthorizer $staffAuthorizer = null,
    ): string {
        $language = SiteLanguage::currentFromGlobals();
        $savedThemePreference = $_COOKIE['forwext_theme'] ?? 'system';
        $themePreference = in_array($savedThemePreference, ['light', 'dark', 'system'], true)
            ? $savedThemePreference
            : 'system';
        $resolvedTheme = $themePreference === 'dark' ? 'dark' : 'light';
        if (trim($title) === '') {
            $isAdminPage = str_contains($headAssets, '/assets/admin.css')
                || ($breadcrumbs !== null
                    && isset($breadcrumbs->items[0])
                    && in_array($breadcrumbs->items[0]->label, ['Yönetim', 'Yönetim paneli'], true));
            $title = $isAdminPage ? 'Kontrol paneli' : 'Forwext';
        }
        $title = SiteLanguage::title($title, $language);
        $safeTitle = self::escape($title);
        $home = self::escape($basePath->prepend('/'));
        $usesDefaultNavigation = $navigation === null;
        $navigation ??= NavigationRuntime::registry();
        $visibleItems = $navigation->visible($authenticated);
        $visibleNavigation = [];
        foreach ($visibleItems as $item) {
            $visibleNavigation[$item->key] = $item;
        }

        $navHref = static function (string $path) use ($basePath): string {
            return self::escape($basePath->prepend($path));
        };
        $navItem = static function (string $key, string $label, string $path, string $extra = '') use ($navHref): string {
            return '<a data-nav-key="' . self::escape($key) . '" href="' . $navHref($path) . '"' . $extra . '>'
                . self::escape(SiteLanguage::navigation($label, SiteLanguage::currentFromGlobals())) . '</a>';
        };
        $staffLinks = [];
        $canAccessAdminPanel = false;
        $actorId = null;
        if ($authenticated && $viewerId !== null && $staffAuthorizer !== null) {
            $actorId = EntityId::fromString($viewerId);
            $staffLinks = StaffNavigation::links($actorId, $staffAuthorizer);
            $canAccessAdminPanel = $staffAuthorizer->allows(
                $actorId,
                PermissionKey::fromString('acp.access'),
            );
        }

        $sectionByKey = [
            'forums' => 'forums',
            'whats-new' => 'whatsnew',
            'marketplace' => 'marketplace',
            'servers' => 'servers',
            'members' => 'members',
            'portfolio' => 'portfolio',
            'groups' => 'groups',
            'faq' => 'faq',
        ];
        $primaryNav = $navItem('home', 'Ana Sayfa', '/', ' data-nav-section-link="home"');
        foreach ($visibleItems as $item) {
            if ($item->placement !== NavigationPlacement::Primary) {
                continue;
            }
            $sectionKey = $sectionByKey[$item->key]
                ?? 'custom-' . preg_replace('/[^a-z0-9_-]+/i', '-', $item->key);
            $primaryNav .= $navItem(
                $item->key,
                $item->label,
                $item->path,
                ' data-nav-section-link="' . self::escape($sectionKey) . '"',
            );
        }

        $moreNav = '';
        foreach ($visibleItems as $item) {
            if ($item->placement === NavigationPlacement::More) {
                $moreNav .= $navItem($item->key, $item->label, $item->path);
            }
        }
        if ($usesDefaultNavigation && !isset($visibleNavigation['members.leaderboard'])) {
            $moreNav .= $navItem('members.leaderboard', 'Üye sıralamaları', '/members/leaderboard');
        }
        if ($usesDefaultNavigation && !isset($visibleNavigation['giveaways'])) {
            $moreNav .= $navItem('giveaways', $language === 'en' ? 'Giveaways' : 'Çekilişler', '/giveaways');
        }
        if ($moreNav !== '') {
            $primaryNav .= '<details class="nav-primary-menu" data-nav-section-link="more">'
                . '<summary><span class="nav-primary-menu-label">' . ($language === 'en' ? 'More' : 'Diğer') . '</span><span class="nav-primary-menu-caret" aria-hidden="true"></span></summary>'
                . '<div class="nav-primary-popover">' . $moreNav . '</div></details>';
        }

        $accountNav = '';
        $accountWorkspaceNav = '';
        $accountGroups = [
            'account' => [
                'label' => 'Hesap',
                'items' => [
                    'account.own' => ['Hesap merkezi', '/account'],
                    'preferences.own' => ['Tercihler ve gizlilik', '/account/preferences'],
                    'profile.settings.own' => ['Profil ve kimlik', '/account/profile'],
                    'security.own' => ['Güvenlik', '/account/security'],
                    'sessions.own' => ['Oturumlar', '/account/sessions'],
                ],
            ],
            'communication' => [
                'label' => 'İletişim',
                'items' => [
                    'conversations.own' => ['Özel mesajlar', '/account/conversations'],
                    'notifications.own' => ['Bildirimler', '/account/notifications'],
                    'notification-settings.own' => ['Bildirim ayarları', '/account/notification-settings'],
                    'reports.own' => ['Raporlarım', '/account/reports'],
                    'discipline.own' => ['Uyarılarım', '/account/discipline'],
                    'bugs.mine' => ['Hata bildirimlerim', '/bugs'],
                ],
            ],
            'community' => [
                'label' => 'Topluluk',
                'items' => [
                    'bookmarks.own' => ['Kaydedilenler', '/account/bookmarks'],
                    'reactions.received.own' => ['Alınan reaksiyonlar', '/account/reactions'],
                    'relationships.own' => ['Takip ve engelleme', '/account/relationships'],
                    'watched.own' => ['Takip ettiklerim', '/account/watched'],
                    'watched.threads.own' => ['Takip edilen konular', '/account/watched/threads'],
                    'watched.forums.own' => ['Takip edilen forumlar', '/account/watched/forums'],
                    'presence.own' => ['Çevrimiçi görünürlük', '/account/presence'],
                ],
            ],
            'extras' => [
                'label' => 'Diğer',
                'items' => [
                    'wallet.own' => ['Cüzdanım', '/marketplace/wallet'],
                    'marketplace.payouts.own' => ['Satıcı ödemelerim', '/marketplace/payouts'],
                    'marketplace.orders.own' => ['Siparişlerim', '/marketplace/orders'],
                    'referrals.own' => ['Davetlerim', '/account/referrals'],
                    'subscriptions.own' => ['Yükseltmeler', '/account/upgrades'],
                ],
            ],
        ];
        foreach ($accountGroups as $groupKey => $group) {
            $groupLinks = '';
            foreach ($group['items'] as $key => [$label, $path]) {
                if (!isset($visibleNavigation[$key]) && !(in_array($key,['wallet.own','marketplace.payouts.own'],true) && $authenticated)) {
                    continue;
                }
                $groupLinks .= $navItem($key, $label, $path, ' class="nav-account-link"');
            }
            if ($groupLinks !== '') {
                $accountNav .= '<section class="nav-account-group" data-account-group="' . self::escape($groupKey) . '">'
                    . '<strong class="nav-account-group-title">' . self::escape(SiteLanguage::navigation($group['label'], $language)) . '</strong>'
                    . '<div class="nav-account-group-links">' . $groupLinks . '</div></section>';
                $accountWorkspaceNav .= '<section class="account-workspace-group">'
                    . '<h2>' . self::escape(SiteLanguage::navigation($group['label'], $language)) . '</h2>'
                    . '<div>' . $groupLinks . '</div></section>';
            }
        }
        if ($actorId !== null && $staffAuthorizer !== null) {
            $staffAccountLinks = StaffNavigation::accountLinks($staffLinks, $actorId, $staffAuthorizer);
            if ($staffAccountLinks !== []) {
                $accountNav .= StaffNavigation::renderAccountGroup($staffAccountLinks, $basePath);
            }
        }

        $accountPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $accountPath = is_string($accountPath) ? rawurldecode($accountPath) : '/';
        $basePathValue = rtrim($basePath->value(), '/');
        if ($basePathValue !== '' && str_starts_with($accountPath, $basePathValue . '/')) {
            $accountPath = substr($accountPath, strlen($basePathValue));
        }
        // The account dashboard already has its own workspace navigation.
        // Wrap settings and activity sub-pages so it is not duplicated there.
        $isAccountWorkspace = $authenticated
            && str_starts_with($accountPath, '/account/')
            && $accountPath !== '/account/public-profile';
        if ($isAccountWorkspace && $accountWorkspaceNav !== '') {
            $activeAccountKey = null;
            $activeAccountPath = $accountPath === '/account/watched'
                ? '/account/watched/threads'
                : $accountPath;
            foreach ($accountGroups as $group) {
                foreach ($group['items'] as $key => [$label, $path]) {
                    if (!isset($visibleNavigation[$key])) {
                        continue;
                    }
                    $matches = $path === $activeAccountPath
                        || ($path !== '/account' && str_starts_with($activeAccountPath, rtrim($path, '/') . '/'));
                    if ($matches && ($activeAccountKey === null || strlen($path) > strlen($activeAccountKey[1]))) {
                        $activeAccountKey = [$key, $path];
                    }
                }
            }
            if ($activeAccountKey !== null) {
                $accountWorkspaceNav = str_replace(
                    'data-nav-key="' . self::escape($activeAccountKey[0]) . '"',
                    'data-nav-key="' . self::escape($activeAccountKey[0]) . '" aria-current="page"',
                    $accountWorkspaceNav,
                );
            }
            $accountWorkspaceGroups = $accountWorkspaceNav;
            $accountWorkspaceNav = '<details class="account-workspace-mobile-nav"><summary>' . ($language === 'en' ? 'Account sections' : 'Hesap bölümleri') . '</summary>'
                . '<nav aria-label="' . ($language === 'en' ? 'Account sections' : 'Hesap bölümleri') . '">' . $accountWorkspaceGroups . '</nav></details>'
                . '<aside class="account-workspace-sidebar"><div><span>' . ($language === 'en' ? 'ACCOUNT CENTER' : 'HESAP MERKEZİ') . '</span><strong>' . ($language === 'en' ? 'Your account' : 'Hesabın') . '</strong></div>'
                . '<nav aria-label="' . ($language === 'en' ? 'Account sections' : 'Hesap bölümleri') . '">' . $accountWorkspaceGroups . '</nav></aside>';
        } else {
            $accountWorkspaceNav = '';
        }

        $conversationNav = '';
        if (isset($visibleNavigation['conversations.own'])) {
            $conversationNav = '<details class="nav-tool-menu nav-tool-menu--messages">'
                . '<summary class="nav-icon-link nav-icon-link--messages" aria-label="' . ($language === 'en' ? 'Conversations' : 'Özel mesajlar') . '" title="' . ($language === 'en' ? 'Conversations' : 'Özel mesajlar') . '">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 3v-3a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm1.1 3.2 6.9 4.6 6.9-4.6-1-1.5L12 10.6 6.1 6.7l-1 1.5Z"/></svg>'
                . '<span class="sr-only">' . ($language === 'en' ? 'Conversations' : 'Özel mesajlar') . '</span></summary>'
                . '<div class="nav-tool-popover" aria-label="' . ($language === 'en' ? 'Conversation options' : 'Özel mesaj seçenekleri') . '">'
                . '<div class="nav-popover-title"><strong>' . ($language === 'en' ? 'Conversations' : 'Özel mesajlar') . '</strong><span>' . ($language === 'en' ? 'Manage your conversations and messages.' : 'Konuşmalarını ve yeni mesajlarını yönet.') . '</span></div>'
                . '<div class="nav-tool-actions">'
                . '<a data-nav-key="conversations.own" href="' . $navHref('/account/conversations') . '"><strong>' . ($language === 'en' ? 'Inbox' : 'Mesaj kutusu') . '</strong><span>' . ($language === 'en' ? 'All conversations' : 'Tüm konuşmalar') . '</span></a>'
                . '<a href="' . $navHref('/account/conversations#new-conversation') . '"><strong>' . ($language === 'en' ? 'New conversation' : 'Yeni konuşma') . '</strong><span>' . ($language === 'en' ? 'Send a member a message' : 'Bir üyeye mesaj gönder') . '</span></a>'
                . '</div><div class="nav-preview-list" data-nav-preview="messages" data-preview-url="'
                . $navHref('/account/conversations?preview=1') . '" hidden></div>'
                . '<a class="nav-popover-cta" href="' . $navHref('/account/conversations') . '">' . ($language === 'en' ? 'View all conversations' : 'Tüm mesajları göster') . '</a>'
                . '</div></details>';
        }

        $notificationNav = '';
        if (isset($visibleNavigation['notifications.own'])) {
            $notificationNav = '<details class="nav-tool-menu nav-tool-menu--alerts">'
                . '<summary class="nav-icon-link nav-icon-link--alerts" data-notification-nav-trigger aria-label="' . ($language === 'en' ? 'Notifications' : 'Bildirimler') . '" title="' . ($language === 'en' ? 'Notifications' : 'Bildirimler') . '">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22a2.6 2.6 0 0 0 2.45-1.75h-4.9A2.6 2.6 0 0 0 12 22Zm7-5.25-1.4-1.65V10a5.62 5.62 0 0 0-4.35-5.48V3.7a1.25 1.25 0 1 0-2.5 0v.82A5.62 5.62 0 0 0 6.4 10v5.1L5 16.75V18h14v-1.25Z"/></svg>'
                . '<span class="sr-only">' . ($language === 'en' ? 'Notifications' : 'Bildirimler') . '</span></summary>'
                . '<div class="nav-tool-popover" aria-label="' . ($language === 'en' ? 'Notification options' : 'Bildirim seçenekleri') . '">'
                . '<div class="nav-popover-title"><strong>' . ($language === 'en' ? 'Notifications' : 'Bildirimler') . '</strong><span>' . ($language === 'en' ? 'Keep up with new activity in your notification center.' : 'Yeni hareketleri bildirim merkezinden takip et.') . '</span></div>'
                . '<div class="nav-tool-actions">'
                . '<a data-nav-key="notifications.own" href="' . $navHref('/account/notifications') . '"><strong>' . ($language === 'en' ? 'Notification center' : 'Bildirim merkezi') . '</strong><span>' . ($language === 'en' ? 'All activity' : 'Tüm hareketler') . '</span></a>'
                . '<a href="' . $navHref('/account/notification-settings') . '"><strong>' . ($language === 'en' ? 'Notification settings' : 'Bildirim ayarları') . '</strong><span>' . ($language === 'en' ? 'Manage sounds and preferences' : 'Ses ve tercihleri yönet') . '</span></a>'
                . '</div><div class="nav-preview-list" data-nav-preview="alerts" data-preview-url="'
                . $navHref('/account/notifications?preview=1') . '" hidden></div>'
                . '<a class="nav-popover-cta" href="' . $navHref('/account/notifications') . '">' . ($language === 'en' ? 'View all notifications' : 'Tüm bildirimleri göster') . '</a>'
                . '</div></details>';
        }

        $searchIcon = '<details class="nav-search-menu">'
            . '<summary class="nav-icon-link nav-icon-link--search" aria-label="' . ($language === 'en' ? 'Search' : 'Ara') . '" title="' . ($language === 'en' ? 'Search' : 'Ara') . '">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 4a6.5 6.5 0 1 0 3.96 11.65L19.8 21l1.2-1.2-5.35-5.34A6.5 6.5 0 0 0 10.5 4Zm0 1.8a4.7 4.7 0 1 1 0 9.4 4.7 4.7 0 0 1 0-9.4Z"/></svg>'
            . '<span class="nav-tool-label" aria-hidden="true">' . ($language === 'en' ? 'Search' : 'Ara') . '</span><span class="sr-only">' . ($language === 'en' ? 'Search' : 'Ara') . '</span></summary>'
            . '<div class="nav-search-popover" aria-label="' . ($language === 'en' ? 'Quick search' : 'Hızlı arama') . '">'
            . '<div class="nav-popover-title"><strong>' . ($language === 'en' ? 'Search' : 'Arama') . '</strong><span>' . ($language === 'en' ? 'Search forums, members and more.' : 'Forum, üye ve diğer içeriklerde ara.') . '</span></div>'
            . '<form class="nav-search-form" action="' . $navHref('/search') . '" method="get">'
            . '<label><span class="sr-only">' . ($language === 'en' ? 'Search query' : 'Arama sorgusu') . '</span><input type="search" name="q" maxlength="500" placeholder="' . ($language === 'en' ? 'Search...' : 'Ara...') . '" autocomplete="off"></label>'
            . '<button type="submit">' . ($language === 'en' ? 'Search' : 'Ara') . '</button></form>'
            . '<a class="nav-popover-cta" data-nav-key="quick.search" href="' . $navHref('/search') . '">' . ($language === 'en' ? 'Advanced search' : 'Gelişmiş arama') . '</a>'
            . '</div></details>';

        $themeToggleLabel = match ($themePreference) {
            'dark' => $language === 'en' ? 'Use system theme' : 'Sistem temasını kullan',
            'system' => $language === 'en' ? 'Switch to light mode' : 'Açık moda geç',
            default => $language === 'en' ? 'Switch to dark mode' : 'Koyu moda geç',
        };
        $themeIcon = $themePreference === 'system' ? '◐' : ($themePreference === 'dark' ? '☼' : '☾');
        $themeControl = '<button class="nav-icon-link nav-icon-link--theme" type="button" data-forwext-theme-toggle'
            . ' data-light-label="' . ($language === 'en' ? 'Switch to light mode' : 'Açık moda geç') . '"'
            . ' data-dark-label="' . ($language === 'en' ? 'Switch to dark mode' : 'Koyu moda geç') . '"'
            . ' data-system-label="' . ($language === 'en' ? 'Use system theme' : 'Sistem temasını kullan') . '"'
            . ' aria-label="' . $themeToggleLabel . '" aria-pressed="' . ($resolvedTheme === 'dark' ? 'true' : 'false') . '" title="' . $themeToggleLabel . '">'
            . '<span class="nav-theme-icon" aria-hidden="true">' . $themeIcon . '</span>'
            . '<span class="sr-only">' . $themeToggleLabel . '</span></button>';

        if ($authenticated) {
            $userTools = '<div class="nav-user-tools nav-user-tools--member">'
                . '<details class="nav-account-menu"><summary aria-label="' . ($language === 'en' ? 'User menu' : 'Kullanıcı menüsü') . '">'
                . '<span class="nav-user-avatar"><img data-member-avatar-image src="' . $navHref('/account/avatar') . '" alt="" width="24" height="24"><span class="nav-user-avatar-fallback" data-avatar-fallback aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.1 0-7 2.1-7 5v1h14v-1c0-2.9-2.9-5-7-5Z"/></svg></span></span>'
                . '<span class="nav-account-label" data-account-username data-account-identity-url="' . $navHref('/account/identity') . '" aria-busy="true">' . ($language === 'en' ? 'Username' : 'Kullanıcı adı') . '</span><span class="nav-chevron" aria-hidden="true"></span></summary>'
                . '<div class="nav-account-popover" aria-label="Hesap seçenekleri">'
                . '<div class="nav-popover-title"><strong>' . ($language === 'en' ? 'Your account' : 'Hesabın') . '</strong><span>' . ($language === 'en' ? 'Profile, security and community preferences.' : 'Profil, güvenlik ve topluluk tercihleri.') . '</span></div>'
                . '<a class="nav-account-profile-link" href="' . $navHref('/account/public-profile') . '">' . ($language === 'en' ? 'View profile' : 'Profili görüntüle') . ' <span aria-hidden="true">↗</span></a>'
                . '<div class="nav-account-grid">' . $accountNav . '</div>'
                . '<div class="nav-popover-footer"><a data-nav-key="auth.logout" href="' . $navHref('/logout') . '">' . ($language === 'en' ? 'Log out' : 'Çıkış yap') . '</a></div>'
                . '</div></details>'
                . '<a class="nav-wallet-link" href="' . $navHref('/marketplace/wallet') . '" data-wallet-summary-url="' . $navHref('/marketplace/wallet/summary') . '" aria-label="' . ($language === 'en' ? 'Wallet balance' : 'Cüzdan bakiyesi') . '" title="' . ($language === 'en' ? 'Wallet balance' : 'Cüzdan bakiyesi') . '">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v3H6.5a.5.5 0 0 0 0 1H21v13H5a3 3 0 0 1-3-3V5.5Zm0 2.8V17a1 1 0 0 0 1 1h14V9H6.5A2.5 2.5 0 0 1 4 8.3ZM16 12h3v3h-3a1.5 1.5 0 0 1 0-3Z"/></svg>'
                . '<span><small>' . ($language === 'en' ? 'Balance' : 'Bakiye') . '</small><strong data-wallet-balance>…</strong></span></a>'
                . '<a class="nav-icon-link nav-icon-link--cart" href="' . $navHref('/marketplace/cart') . '" aria-label="' . ($language === 'en' ? 'Cart' : 'Sepet') . '" title="' . ($language === 'en' ? 'Cart' : 'Sepet') . '">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm10 0a2 2 0 1 0 .01 4A2 2 0 0 0 17 18ZM6.2 6l.5 2h12.1l-1.5 6H8.1L5.3 3H2V1h4.8l.5 2H22l-2.5 10.1A2 2 0 0 1 17.6 15H8.1a2 2 0 0 1-1.9-1.5L3.8 4H6l.2 2Z"/></svg>'
                . '<span class="sr-only">' . ($language === 'en' ? 'Cart' : 'Sepet') . '</span></a>' . $conversationNav . $notificationNav . $searchIcon . $themeControl . '</div>';
        } else {
            $userTools = '<div class="nav-user-tools nav-user-tools--guest">'
                . '<a class="nav-auth-link" data-nav-key="auth.login" href="' . $navHref('/login') . '">' . ($language === 'en' ? 'Log in' : 'Giriş yap') . '</a>'
                . '<a class="nav-auth-link nav-auth-link--primary" data-nav-key="auth.register" href="'
                . $navHref('/register') . '">' . ($language === 'en' ? 'Register' : 'Kayıt ol') . '</a>' . $searchIcon . $themeControl . '</div>';
        }

        $widgetRenderer ??= new WidgetRenderService(WidgetRegistry::withCoreDefaults());
        $widgetContext = new WidgetContext($title, $language, $authenticated, $viewerId);
        $pageBefore = $widgetRenderer->renderSlot('page.before', $widgetContext);
        $headerBefore = $widgetRenderer->renderSlot('header.before', $widgetContext);
        $headerAfter = $widgetRenderer->renderSlot('header.after', $widgetContext);
        $mainBefore = $widgetRenderer->renderSlot('main.before', $widgetContext);
        $mainAfter = $widgetRenderer->renderSlot('main.after', $widgetContext);
        $sidebar = $widgetRenderer->renderSlot('sidebar.primary', $widgetContext);
        $footerBefore = $widgetRenderer->renderSlot('footer.before', $widgetContext);
        $footerAfter = $widgetRenderer->renderSlot('footer.after', $widgetContext);
        $pageAfter = $widgetRenderer->renderSlot('page.after', $widgetContext);

        if ($breadcrumbs === null && $title !== 'Ana Sayfa') {
            $breadcrumbs = BreadcrumbTrail::page($title);
        }
        $adminBreadcrumbs = $breadcrumbs !== null
            && isset($breadcrumbs->items[0])
            && in_array($breadcrumbs->items[0]->label, ['Yönetim', 'Yönetim paneli'], true);
        $adminAssetsIncluded = str_contains($headAssets, '/assets/admin.css');
        if ($adminBreadcrumbs && !$adminAssetsIncluded) {
            $headAssets .= \Forwext\App\Web\Admin\AdminAssetsHtml::headAssets($basePath);
            $adminAssetsIncluded = true;
        }
        $adminChromeEnabled = $adminAssetsIncluded
            && $adminBreadcrumbs
            && ($staffAuthorizer === null || $canAccessAdminPanel);
        $sharedPublicCarousel = '';
        if (!$adminChromeEnabled && !str_contains($content, 'forum-home-hero')) {
            $sharedSlides = $language === 'en'
                ? [
                    ['eyebrow' => 'KNOWLEDGE · COMMUNITY · FUTURE', 'title' => 'A community that learns and grows together.', 'intro' => 'Share knowledge, discover ideas and build meaningful connections.'],
                    ['eyebrow' => 'DISCOVER · FOLLOW · JOIN', 'title' => 'Find your next conversation.', 'intro' => 'Explore forums, meet members and join the discussions that matter to you.'],
                    ['eyebrow' => 'SHARE · HELP · GROW', 'title' => 'Your experience can help someone.', 'intro' => 'Ask questions, share what you know and move forward together.'],
                ]
                : [
                    ['eyebrow' => 'BİLGİ · TOPLULUK · GELECEK', 'title' => 'Birlikte öğrenen, birlikte büyüyen bir topluluk.', 'intro' => 'Bilgini paylaş, yeni fikirler keşfet ve anlamlı bağlantılar kur.'],
                    ['eyebrow' => 'KEŞFET · TAKİP ET · KATIL', 'title' => 'Yeni bir sohbet keşfet.', 'intro' => 'Forumları incele, üyeleri tanı ve ilgini çeken tartışmalara katıl.'],
                    ['eyebrow' => 'PAYLAŞ · YARDIMLAŞ · GELİŞ', 'title' => 'Deneyimin bir başkasına yardımcı olabilir.', 'intro' => 'Sorularını sor, bildiklerini aktar ve birlikte ilerleyin.'],
                ];
            $sharedPublicCarousel = ForumCommunityHeroHtml::render(
                $basePath,
                $language === 'en' ? 'Forwext community' : 'Forwext topluluğu',
                $language === 'en' ? 'Discover and take part.' : 'Keşfet ve topluluğa katıl.',
                slides: $sharedSlides,
            );
            $sharedPublicCarousel = preg_replace(
                '/class="forum-home-hero forum-community-hero forum-community-hero--section"/',
                'class="forum-home-hero forum-community-hero forum-community-hero--section forum-shared-top-carousel"',
                $sharedPublicCarousel,
                1,
            ) ?? $sharedPublicCarousel;
            if (!str_contains($headAssets, 'forum-home-rotator.js')) {
                $rotatorScript = self::escape(AssetUrl::versioned($basePath, 'assets/forum-home-rotator.js'));
                $headAssets .= '<script src="' . $rotatorScript . '" defer></script>';
            }
        }
        $adminNavigationFallback = $adminChromeEnabled
            ? self::adminNavigationFallback($actorId, $staffAuthorizer, $basePath)
            : '';

        if (str_contains($content, 'data-home-hero-carousel') && !str_contains($headAssets, 'forum-home-rotator.js')) {
            $rotatorScript = self::escape(AssetUrl::versioned($basePath, 'assets/forum-home-rotator.js'));
            $headAssets .= '<script src="' . $rotatorScript . '" defer></script>';
        }
        if (str_contains($content, 'data-server-connection-test') && !str_contains($headAssets, 'minecraft-server-test.js')) {
            $headAssets .= '<script src="' . self::escape(AssetUrl::versioned($basePath, 'assets/minecraft-server-test.js')) . '" defer></script>';
        }
        $content = AssetUrl::versionMarkup($content);
        $headAssets = AssetUrl::versionMarkup($headAssets);
        $breadcrumbHtml = self::breadcrumbs($breadcrumbs, $basePath);
        $musicScript = self::escape(AssetUrl::versioned($basePath, 'assets/profile-music.js'));
        $notificationSoundScript = self::escape(AssetUrl::versioned($basePath, 'assets/notification-sound.js'));
        $notificationSettingsScript = self::escape(AssetUrl::versioned($basePath, 'assets/notification-settings.js'));
        $notificationRealtimeScript = self::escape(AssetUrl::versioned($basePath, 'assets/notification-realtime.js'));
        $notificationScripts = $authenticated
            ? '<script src="' . $notificationSoundScript . '" defer></script>'
                . '<script src="' . $notificationSettingsScript . '" defer></script>'
                . '<script src="' . $notificationRealtimeScript . '" defer></script>'
            : '';
        $threadInteractionsScript = self::escape(AssetUrl::versioned($basePath, 'assets/thread-interactions.js'));
        $profileRelationshipsScript = self::escape(AssetUrl::versioned($basePath, 'assets/profile-relationships.js'));
        $surfaceAttribute = $adminChromeEnabled
            ? ' data-forwext-surface="admin"'
            : '';
        // Load the shared member card on every public surface so profile links
        // in forum rows, sidebars, search results, and discovery pages behave
        // like the explicit triggers in thread posts and the member directory.
        $memberHoverCardScript = $surfaceAttribute === ''
            ? '<script src="' . self::escape(AssetUrl::versioned($basePath, 'assets/member-hovercard.js'))
                . '" data-forwext-member-hovercards data-forwext-base-path="'
                . self::escape($basePath->value()) . '" defer></script>'
            : '';
        $avatarFallbackScript = self::escape(AssetUrl::versioned($basePath, 'assets/avatar-fallback.js'));
        $accountIdentityScript = $authenticated
            ? '<script src="' . self::escape(AssetUrl::versioned($basePath, 'assets/account-nav-identity.js')) . '" defer></script>'
            : '';
        $walletSummaryScript = $authenticated
            ? '<script src="' . self::escape(AssetUrl::versioned($basePath, 'assets/wallet-nav-summary.js')) . '" defer></script>'
            : '';
        $profileActivityWallScript = self::escape(AssetUrl::versioned($basePath, 'assets/profile-activity-wall.js'));
        $profileTabsScript = self::escape(AssetUrl::versioned($basePath, 'assets/profile-tabs.js'));
        $presenceScript = self::escape(AssetUrl::versioned($basePath, 'assets/presence-heartbeat.js'));
        $presenceEndpoint = self::escape($basePath->prepend('/account/presence/heartbeat'));
        $presenceSettingsScript = self::escape(AssetUrl::versioned($basePath, 'assets/presence-settings.js'));
        $bugReportScript = self::escape(AssetUrl::versioned($basePath, 'assets/bug-report-link.js'));
        $mobileNavScript = self::escape(AssetUrl::versioned($basePath, 'assets/mobile-nav.js'));
        $languageScript = self::escape(AssetUrl::versioned($basePath, 'assets/site-language.js'));
        $languageRuntime = $language === 'en'
            ? '<script type="application/json" id="forwext-language-catalog">'
                . (json_encode(SiteLanguage::browserCatalog($language), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}')
                . '</script><script src="' . $languageScript . '" defer></script>'
            : '';
        $siteBaseStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/site-base.css'));
        $siteComponentsStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/site-components.css'));
        $sitePagesStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/site-pages.css'));
        $siteThemeStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/site-modern.css'));
        $siteDarkStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/site-dark.css'));
        $siteThemeScript = self::escape(AssetUrl::versioned($basePath, 'assets/site-theme.js'));
        $pageLoaderStylesheet = self::escape(AssetUrl::versioned($basePath, 'assets/page-loader.css'));
        $pageLoaderScript = self::escape(AssetUrl::versioned($basePath, 'assets/page-loader.js'));
        $pwaScript = self::escape(AssetUrl::versioned($basePath, 'assets/pwa-register.js'));
        $siteBackgroundStylesheet = self::escape($basePath->prepend('/site-background.css'));
        $brandMark = self::escape(AssetUrl::versioned($basePath, 'assets/forwext-brand.svg'));
        $iconMark = self::escape(AssetUrl::versioned($basePath, 'assets/forwext-icon.svg'));
        $bugReportLink = $authenticated
            ? '<a class="bug-report-fab" data-bug-report-link href="' . self::escape($basePath->prepend('/bugs/report'))
                . '" title="Hata bildir">'
                . '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
                . '<path d="M9 3h6l1 2h3v2h-2.2c.5.9.8 1.9.9 3H21v2h-3.3c-.1.7-.3 1.4-.6 2H21v2h-5.1c-1 1.2-2.3 2-3.9 2s-2.9-.8-3.9-2H3v-2h3.9c-.3-.6-.5-1.3-.6-2H3v-2h3.3c.1-1.1.4-2.1.9-3H5V5h3l1-2Zm3 4a3 3 0 0 0-3 3v3a3 3 0 0 0 6 0v-3a3 3 0 0 0-3-3Z"/>'
                . '</svg><span class="bug-report-fab-label">Hata bildir</span></a>'
            : '';

        $pageBeforeHtml = $pageBefore === ''
            ? ''
            : '<div class="ui-page-slot ui-page-slot--before">' . $pageBefore . '</div>';
        $pageAfterHtml = $pageAfter === ''
            ? ''
            : '<div class="ui-page-slot ui-page-slot--after">' . $pageAfter . '</div>';

        $mainHtml = '<main id="main-content" class="wrap">'
            . $mainBefore . $breadcrumbHtml
            . ($accountWorkspaceNav !== ''
                ? '<div class="account-workspace">' . $accountWorkspaceNav . '<section class="account-workspace-content">' . $content . '</section></div>'
                : $content)
            . $mainAfter . '</main>';
        if ($sidebar !== '') {
            $mainHtml = '<div class="layout-shell">' . $mainHtml
                . '<aside class="layout-sidebar" data-forwext-responsive-target="sidebar" aria-label="Kenar çubuğu">'
                . $sidebar . '</aside></div>';
        }

        // Render permission-filtered core destinations immediately so ACP
        // navigation stays usable if the optional enhancement request fails.
        if ($adminChromeEnabled) {
            $adminUrl = $navHref('/admin');
            $adminNavUrl = $navHref('/admin/sidebar-navigation');
            $hasNavigationFallback = $adminNavigationFallback !== '';
            $navigationHost = '<div data-acp-navigation-list data-acp-navigation-url="' . $adminNavUrl . '"'
                . ($hasNavigationFallback ? ' aria-busy="false" data-acp-navigation-fallback="true">'
                    . $adminNavigationFallback
                    : ' aria-busy="true"><p class="acp-app-nav-loading" role="status">Yetkili yönetim bölümleri doğrulanıyor…</p>'
                        . '<div class="acp-app-nav-skeleton" aria-hidden="true"><i></i><i></i><i></i></div>')
                . '</div>';
            $adminSidebar = '<aside class="acp-app-sidebar" aria-label="Yönetim paneli gezintisi">'
                . '<div class="acp-app-sidebar-heading"><span class="acp-app-home-icon" aria-hidden="true">'
                . '<img src="' . $brandMark . '" alt=""></span>'
                . '<strong>Forwext</strong><small>Yönetim paneli</small></div>'
                . '<a class="acp-app-dashboard-link" href="' . $adminUrl . '">▦ <span>Kontrol paneli</span></a>'
                . '<button class="acp-app-nav-toggle" type="button" data-acp-navigation-toggle'
                . ' aria-expanded="false" aria-controls="acp-app-navigation-content">Yönetim menüsü</button>'
                . '<div class="acp-app-nav-content" id="acp-app-navigation-content">'
                . '<label class="acp-app-nav-search"><span>Yönetim alanı bul</span>'
                . '<input type="search" data-acp-navigation-search maxlength="80" placeholder="Menü yüklenince ara…" autocomplete="off" disabled>'
                . '</label>'
                . $navigationHost . '</div>'
                . '<a class="acp-app-return" href="' . $home . '">← Foruma dön</a></aside>';
            $mainHtml = '<div class="acp-app-layout">' . $adminSidebar . $mainHtml . '</div>';
        }

        $staffTools = StaffNavigation::render($staffLinks, $basePath);

        $footerHtml = '<footer class="site-footer"><div class="footerin">'
            . $footerBefore
            . '<div class="core-brand-footer"><div class="footer-brand-lockup">'
            . '<img class="footer-brand-mark" src="' . $brandMark . '" alt="" aria-hidden="true">'
            . '<strong>Forwext</strong></div><span>' . ($language === 'en' ? 'Source-available, modern community forum software.' : 'Kaynak kodu erişilebilir modern topluluk forum altyapısı.') . '</span>'
            . '<nav class="footer-social-links" aria-label="' . ($language === 'en' ? 'Community links' : 'Topluluk bağlantıları') . '">'
            . '<a href="' . $navHref('/feed') . '" aria-label="' . ($language === 'en' ? 'View community feed' : 'Topluluk akışını görüntüle') . '" title="' . ($language === 'en' ? 'Follow new forum content in your RSS or Atom reader' : 'Forumdaki yeni içerikleri RSS veya Atom okuyucunda takip et') . '">' . ($language === 'en' ? 'Community feed' : 'Topluluk akışı') . '</a>'
            . '</nav></div>'
            . '<div class="footer-community-links"><strong>' . ($language === 'en' ? 'Community' : 'Topluluk') . '</strong>'
            . '<a href="' . $navHref('/forums') . '">' . ($language === 'en' ? 'Forums' : 'Forumlar') . '</a>'
            . ($authenticated ? '<a href="' . $navHref('/whats-new') . '">' . ($language === 'en' ? 'New threads' : 'Yeni konular') . '</a>' : '')
            . '<a href="' . $navHref('/members') . '">' . ($language === 'en' ? 'Members' : 'Üyeler') . '</a>'
            . '<a href="' . $navHref('/members/online') . '">' . ($language === 'en' ? 'Online members' : 'Çevrimiçi üyeler') . '</a></div>'
            . '<div class="footer-community-links"><strong>' . ($language === 'en' ? 'Explore' : 'Keşfet') . '</strong>'
            . '<a href="' . $navHref('/marketplace') . '">Marketplace</a>'
            . '<a href="' . $navHref('/servers') . '">' . ($language === 'en' ? 'Servers' : 'Sunucular') . '</a>'
            . '<a href="' . $navHref('/portfolio') . '">' . ($language === 'en' ? 'Portfolio' : 'Portfolyo') . '</a>'
            . '<a href="' . $navHref('/groups') . '">' . ($language === 'en' ? 'Groups' : 'Gruplar') . '</a>'
            . '<a href="' . $navHref('/giveaways') . '">' . ($language === 'en' ? 'Giveaways' : 'Çekilişler') . '</a></div>'
            . '<div class="footer-community-links"><strong>' . ($language === 'en' ? 'Account' : 'Hesap') . '</strong>'
            . ($authenticated ? '<a href="' . $navHref('/account') . '">' . ($language === 'en' ? 'Account center' : 'Hesap merkezi') . '</a>' : '<a href="' . $navHref('/login') . '">' . ($language === 'en' ? 'Log in' : 'Giriş yap') . '</a>')
            . ($authenticated ? '' : '<a href="' . $navHref('/register') . '">' . ($language === 'en' ? 'Register' : 'Kayıt ol') . '</a>')
            . ($authenticated ? '<a href="' . $navHref('/account/conversations') . '">' . ($language === 'en' ? 'Conversations' : 'Özel mesajlar') . '</a>' : '')
            . ($authenticated ? '<a href="' . $navHref('/account/notifications') . '">' . ($language === 'en' ? 'Notifications' : 'Bildirimler') . '</a>' : '')
            . '<a href="' . $navHref('/activity') . '">' . ($language === 'en' ? 'Recent activity' : 'Son hareketler') . '</a></div>'
            . '<div class="footer-community-links"><strong>' . ($language === 'en' ? 'Help' : 'Yardım') . '</strong>'
            . '<a href="' . $navHref('/help') . '">' . ($language === 'en' ? 'Help center' : 'Yardım merkezi') . '</a>'
            . '<a href="' . $navHref('/faq') . '">' . ($language === 'en' ? 'Frequently asked questions' : 'Sıkça sorulan sorular') . '</a>'
            . '<a href="' . $navHref('/help/contact') . '">' . ($language === 'en' ? 'Contact' : 'İletişim') . '</a>'
            . '<a href="' . $navHref('/help/terms') . '">' . ($language === 'en' ? 'Terms of service' : 'Kullanım koşulları') . '</a>'
            . '<a href="' . $navHref('/help/privacy') . '">' . ($language === 'en' ? 'Privacy' : 'Gizlilik') . '</a>'
            . '<a href="' . $navHref('/help/cookies') . '">' . ($language === 'en' ? 'Cookies' : 'Çerezler') . '</a></div>'
            . $footerAfter . '</div>'
            . '<div class="footer-bottom"><div class="footer-bottom-inner">'
            . '<span>© ' . date('Y') . ' Forwext · ' . ($language === 'en' ? 'All rights reserved.' : 'Tüm hakları saklıdır.') . '</span>'
            . '<span class="footer-credit">This site was designed and developed by <a href="https://www.portfolio.warext.com/" target="_blank" rel="noopener noreferrer">benjamin17</a>.</span>'
            . '<nav aria-label="Yasal bağlantılar">'
            . '<a href="' . $navHref('/help/privacy') . '">' . ($language === 'en' ? 'Privacy' : 'Gizlilik') . '</a>'
            . '<a href="' . $navHref('/help/terms') . '">' . ($language === 'en' ? 'Terms' : 'Koşullar') . '</a>'
            . '<a href="' . $navHref('/help/cookies') . '">' . ($language === 'en' ? 'Cookies' : 'Çerezler') . '</a>'
            . '<details class="footer-language"><summary aria-label="' . ($language === 'en' ? 'Change language' : 'Görüntüleme dilini değiştir') . '"><svg class="footer-language-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"></circle><path d="M3.5 12h17M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"></path></svg><span>' . ($language === 'en' ? 'English' : 'Türkçe') . '</span><span class="footer-language-chevron" aria-hidden="true"></span></summary>'
            . '<div class="footer-language-menu"><a href="' . self::escape(SiteLanguage::languageUrl($_SERVER['REQUEST_URI'] ?? '/', $basePath->value(), 'tr')) . '" lang="tr">Türkçe</a>'
            . '<a href="' . self::escape(SiteLanguage::languageUrl($_SERVER['REQUEST_URI'] ?? '/', $basePath->value(), 'en')) . '" lang="en">English</a></div></details>'
            . '</nav></div></div></footer>';

        // ACP routes already include the first-party administration stylesheet.
        // A surface marker scopes navigation chrome without changing shared
        // authentication or publishing admin-only links to the public shell.
        $adminSectionLabel = 'Yönetim paneli';
        if ($breadcrumbs !== null
            && count($breadcrumbs->items) >= 3
            && $adminBreadcrumbs
        ) {
            $sectionLabel = trim($breadcrumbs->items[1]->label);
            if ($sectionLabel !== '') {
                $adminSectionLabel = $sectionLabel;
            }
        }
        $adminChrome = $adminChromeEnabled
            ? '<header class="acp-app-topbar" aria-label="Yönetim üst menüsü">'
                . '<a href="' . $home . '" aria-label="Forum ana sayfasına dön">⌂</a>'
                . '<a class="acp-app-topbar-name" href="' . $navHref('/admin') . '">Forwext</a>'
                . '<span class="acp-app-topbar-section" data-acp-current-section>' . self::escape($adminSectionLabel) . '</span>'
                . '<span data-acp-current-page>' . $safeTitle . '</span>'
                . '<a class="acp-app-topbar-exit" href="' . $home . '">Foruma dön ↗</a>'
                . '</header>'
            : '';

        $authPageAttribute = str_contains($content, 'class="auth-entry"') ? ' data-page-type="auth"' : '';
        $html = '<!doctype html><html lang="' . $language . '" dir="ltr" class="fx-loader-active" data-forwext-theme="' . $resolvedTheme
            . '" data-forwext-theme-preference="' . $themePreference . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="theme-color" content="#10251a">'
            . '<script src="' . $siteThemeScript . '"></script>'
            . '<meta name="mobile-web-app-capable" content="yes">'
            . '<meta name="apple-mobile-web-app-capable" content="yes">'
            . '<link rel="manifest" href="' . $navHref('/manifest.webmanifest') . '">'
            . '<meta name="forwext-sw-url" content="' . $navHref('/sw.js') . '">'
            . '<link rel="icon" href="' . $iconMark . '" type="image/svg+xml">'
            . '<meta name="forwext-presence-endpoint" content="' . $presenceEndpoint . '">'
            . '<title>' . $safeTitle . ' · Forwext</title><style>' . self::appearanceCss($basePath)
            . '</style>'
            . '<link rel="stylesheet" href="' . $siteBaseStylesheet . '">'
            . '<link rel="stylesheet" href="' . $siteComponentsStylesheet . '">'
            . '<link rel="stylesheet" href="' . $sitePagesStylesheet . '">'
            . '<link rel="stylesheet" href="' . $siteThemeStylesheet . '">'
            . '<link rel="stylesheet" href="' . $siteDarkStylesheet . '">'
            . '<link rel="stylesheet" href="' . $pageLoaderStylesheet . '">'
            . '<link rel="stylesheet" href="' . $siteBackgroundStylesheet . '">'
            . $headAssets
            . '<noscript><style>.fx-page-loader{display:none!important}html.fx-loader-active,html.fx-loader-active body{overflow:auto!important}</style></noscript>'
            . '</head><body data-forwext-background-scope="site"' . $surfaceAttribute . $authPageAttribute . '>'
            . self::pageLoaderMarkup()
            . '<a class="skip-link" href="#main-content">' . ($language === 'en' ? 'Skip to content' : 'İçeriğe geç') . '</a>' . $adminChrome . $pageBeforeHtml
            . '<header class="top" data-forwext-background-scope="header">' . $headerBefore
            . '<div class="community-utility"><div class="community-utility-inner">'
            . '<a class="utility-brandline" href="' . $home . '">'
            . '<span>' . ($language === 'en' ? 'Forwext Community Platform' : 'Forwext Kurumsal Topluluk Platformu') . '</span><span class="utility-separator" aria-hidden="true">•</span>'
            . '<span>' . ($language === 'en' ? 'Where knowledge and collaboration meet' : 'Bilginin ve iş birliğinin merkezi') . '</span></a>'
            . '<nav aria-label="' . ($language === 'en' ? 'Utility links' : 'Üst bağlantılar') . '"><a href="' . $navHref('/help') . '">' . ($language === 'en' ? 'Help center' : 'Yardım Merkezi') . '</a>'
            . '<a href="' . $navHref('/help/contact') . '">' . ($language === 'en' ? 'Contact' : 'İletişim') . '</a>'
            . $staffTools . '</nav></div></div>'
            . '<div class="top-main"><div class="topin">'
            . '<a class="brand" href="' . $home . '" aria-label="' . ($language === 'en' ? 'Forwext home page' : 'Forwext ana sayfa') . '">'
            . '<img class="brand-mark" src="' . $brandMark . '" alt="" aria-hidden="true">'
            . '<span class="brand-copy"><strong>Forwext</strong></span></a>'
            . '<button class="nav-toggle" type="button" data-forwext-nav-toggle aria-expanded="false" aria-controls="forwext-primary-navigation"><span aria-hidden="true">☰</span><span>' . ($language === 'en' ? 'Menu' : 'Menü') . '</span></button>'
            . '<div id="forwext-primary-navigation" class="nav-shell" data-forwext-primary-navigation data-mobile-open="0">'
            . '<nav class="nav-primary" aria-label="Ana navigasyon">' . $primaryNav . '</nav>' . $userTools . '</div></div></div>'
            . $headerAfter . '</header>' . $sharedPublicCarousel . $mainHtml . $footerHtml . $pageAfterHtml . $bugReportLink
            . $languageRuntime
            . '<script src="' . $musicScript . '" defer></script>'
            . $notificationScripts
            . '<script src="' . $threadInteractionsScript . '" defer></script>'
            . '<script src="' . $profileRelationshipsScript . '" defer></script>'
            . '<script src="' . $avatarFallbackScript . '" defer></script>'
            . $accountIdentityScript
            . $walletSummaryScript
            . $memberHoverCardScript
            . '<script src="' . $profileActivityWallScript . '" defer></script>'
            . '<script src="' . $profileTabsScript . '" defer></script>'
            . '<script src="' . $presenceScript . '" defer></script>'
            . '<script src="' . $presenceSettingsScript . '" defer></script>'
            . '<script src="' . $bugReportScript . '" defer></script>'
            . '<script src="' . $mobileNavScript . '" defer></script>'
            . '<script src="' . $pageLoaderScript . '" defer></script>'
            . '<script src="' . $pwaScript . '" defer></script></body></html>';

        return SiteLanguage::translateHtml($html, $language);
    }

    public static function pageLoaderMarkup(): string
    {
        $page = '<svg viewBox="0 0 90 120" fill="currentColor" aria-hidden="true"><use href="#fx-loader-page-shape"></use></svg>';
        $back = '<svg class="fx-page-back" viewBox="0 0 90 120" fill="currentColor" aria-hidden="true"><use href="#fx-loader-page-shape"></use></svg>';
        $pages = '';
        for ($index = 0; $index < 6; $index++) {
            $pages .= '<li>' . $page . $back . '</li>';
        }

        return '<div class="fx-page-loader" data-page-loader role="status" aria-live="polite" aria-atomic="true" aria-hidden="false">'
            . '<div class="fx-loader-wrap"><div class="fx-book-loader" aria-hidden="true">'
            . '<svg class="fx-loader-defs" aria-hidden="true" focusable="false"><symbol id="fx-loader-page-shape" viewBox="0 0 90 120">'
            . '<path d="M90 0v120H11C4.925 120 0 115.075 0 109V11C0 4.925 4.925 0 11 0h79ZM71.5 81h-53a2.5 2.5 0 0 0-.165 4.995L18.5 86h53a2.5 2.5 0 0 0 .165-4.995L71.5 81Zm0-24h-53a2.5 2.5 0 0 0-.165 4.995L18.5 62h53a2.5 2.5 0 0 0 .165-4.995L71.5 57Zm0-24h-53a2.5 2.5 0 0 0-.165 4.995L18.5 38h53a2.5 2.5 0 0 0 .165-4.995L71.5 33Z"/></symbol></svg>'
            . '<div class="fx-book-cover"><svg class="fx-static-right-page" viewBox="0 0 90 120" fill="currentColor" aria-hidden="true"><use href="#fx-loader-page-shape"></use></svg>'
            . '<ul class="fx-pages">' . $pages . '</ul></div></div><div class="fx-loading-label">Yükleniyor</div></div></div>';
    }

    private static function appearanceCss(BasePath $basePath): string
    {
        static $cache = [];

        $cacheKey = $basePath->prepend('/');
        if (!isset($cache[$cacheKey])) {
            $catalog = DesignTokenCatalog::coreDefaults();
            $cache[$cacheKey] = (new DesignTokenCssCompiler())->compile($catalog)
                . (new ComponentAppearanceCssCompiler())->compile(
                    ComponentAppearanceRegistry::coreDefaults($catalog),
                    $catalog,
                )
                . (new BackgroundCssCompiler())->compile(
                    BackgroundRegistry::coreDefaults($catalog),
                    $catalog,
                    $basePath,
                )
                . (new ResponsiveCssCompiler())->compile(ResponsiveRegistry::coreDefaults());
        }

        return $cache[$cacheKey];
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function memberPath(BasePath $basePath, string $username): string
    {
        return $basePath->prepend('/members/' . rawurlencode($username));
    }

    public static function initial(string $username): string
    {
        if (preg_match('/^./us', $username, $matches) === 1) {
            return self::escape($matches[0]);
        }
        return '?';
    }

    public static function adminNavigationFallback(
        ?EntityId $actorId,
        ?PermissionAuthorizer $authorizer,
        BasePath $basePath,
    ): string {
        if ($actorId === null || $authorizer === null) {
            return '';
        }

        $access = $authorizer->resolve($actorId, PermissionKey::fromString('acp.access'));
        if (!$access->isAllowed()) {
            return '';
        }

        $sections = [];
        foreach (AdminNavigationRegistry::withCoreDefaults($authorizer)->visibleAdminItems($actorId) as $item) {
            $sections[$item->section->value][] = $item;
        }
        if ($sections === []) {
            return '';
        }

        $html = '';
        foreach ($sections as $sectionKey => $items) {
            $label = self::escape(AdminNavigationSection::from($sectionKey)->label());
            $html .= '<details class="acp-app-nav-group"' . ($html === '' ? ' open' : '')
                . '><summary>' . $label . '</summary><nav aria-label="' . $label . '">';
            foreach ($items as $item) {
                $html .= '<a href="' . self::escape($basePath->prepend($item->path)) . '">'
                    . self::escape($item->label) . '</a>';
            }
            $html .= '</nav></details>';
        }

        return $html;
    }

    private static function breadcrumbs(?BreadcrumbTrail $trail, BasePath $basePath): string
    {
        if ($trail === null || $trail->items === []) {
            return '';
        }
        $language = SiteLanguage::currentFromGlobals();
        $parts = [];
        foreach ($trail->items as $index => $item) {
            if ($item->path !== null && $index < count($trail->items) - 1) {
                $parts[] = '<a href="' . self::escape($basePath->prepend($item->path)) . '">'
                    . self::escape(SiteLanguage::navigation($item->label, $language)) . '</a>';
            } else {
                $parts[] = '<span' . ($index === count($trail->items) - 1 ? ' aria-current="page"' : '') . '>'
                    . self::escape(SiteLanguage::navigation($item->label, $language)) . '</span>';
            }
        }
        return '<nav class="breadcrumbs" aria-label="Breadcrumb">'
            . implode('<span class="sep" aria-hidden="true">/</span>', $parts) . '</nav>';
    }
}







