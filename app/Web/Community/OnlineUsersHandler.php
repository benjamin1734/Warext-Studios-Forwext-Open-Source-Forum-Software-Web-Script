<?php

declare(strict_types=1);

namespace Forwext\App\Web\Community;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Profile\ProfileRoleBannerHtml;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Presence\PresenceService;
use Forwext\Core\Presence\PresenceVisibility;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use Throwable;

final readonly class OnlineUsersHandler implements RequestHandlerInterface
{
    public function __construct(
        private ?PresenceService $presence,
        private ?ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private ?ProfileDirectoryReader $profiles = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        // Keep the public online directory available if resolving an optional signed-in viewer fails.
        // Anonymous visibility rules still apply to the query below, so this fallback cannot expose member-only profiles.
        $actor = null;
        if ($this->viewers !== null) {
            try {
                $actor = $this->viewers->resolve($request);
            } catch (Throwable $failure) {
                error_log('Forwext online viewer resolution unavailable (' . $failure::class . ').');
            }
        }
        $isJsonRequest = ($request->query()['format'] ?? null) === 'json';
        // A successful page view is already a trustworthy same-origin
        // activity signal. Register the viewer before querying the directory
        // so a first-time visit shows the active account immediately.
        if ($this->presence !== null && $actor !== null && !$isJsonRequest) {
            try {
                $this->presence->heartbeat($actor);
            } catch (Throwable $failure) {
                error_log('Forwext online heartbeat unavailable (' . $failure::class . ').');
            }
        }

        $presenceAvailable = $this->presence !== null;
        $users = [];
        if ($this->presence !== null) {
            try {
                $directory = $this->presence->onlineDirectory($actor !== null, 100, $actor);
                $users = $directory->users;
                $presenceAvailable = $directory->available;
            } catch (Throwable $failure) {
                error_log('Forwext online directory query unavailable (' . $failure::class . ').');
                $presenceAvailable = false;
            }
        }

        $viewerVisibility = null;
        if ($actor !== null && $this->presence !== null) {
            try {
                $viewerVisibility = $this->presence->visibility($actor);
            } catch (Throwable $failure) {
                error_log('Forwext online visibility status unavailable (' . $failure::class . ').');
            }
        }
        $viewerHidden = $viewerVisibility === PresenceVisibility::Hidden;

        $roleBannersByUser = [];
        if ($this->profiles !== null) {
            try {
                $userIds = [];
                foreach ($users as $online) {
                    if (is_string($online->userId) && $online->userId !== '') {
                        $userIds[] = \Forwext\Core\Domain\Entity\EntityId::fromString($online->userId);
                    }
                }
                $roleBannersByUser = $this->profiles->memberProfileRoleBannersForUsers($userIds);
            } catch (Throwable $failure) {
                error_log('Forwext online member role banners unavailable (' . $failure::class . ').');
            }
        }

        if ($isJsonRequest) {
            if (!$presenceAvailable) {
                return Response::json(['available' => false, 'count' => 0, 'users' => []], 503)
                    ->withHeader('Cache-Control', 'private, no-store')
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            }

            $items = [];
            foreach ($users as $online) {
                $path = ProfileHtml::memberPath($this->basePath, $online->username);
                $items[] = [
                    'username' => $online->username,
                    'profile_url' => $path,
                    'avatar_url' => $path . '/avatar',
                    'initial' => ProfileHtml::initial($online->username),
                    'activity_label' => $online->activityLabel,
                    'role_banners' => array_map(
                        fn (array $banner): array => $banner + [
                            'icon_url' => is_string($banner['icon'] ?? null)
                                && preg_match('#^/uploads/role-icons/[a-f0-9]{32}\.(?:png|jpe?g|webp)$#D', $banner['icon']) === 1
                                ? $this->basePath->prepend($banner['icon'])
                                : null,
                        ],
                        is_string($online->userId) ? ($roleBannersByUser[$online->userId] ?? []) : [],
                    ),
                ];
            }

            return Response::json(['available' => true, 'count' => count($items), 'users' => $items, 'viewer_hidden' => $viewerHidden])
                ->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Content-Type-Options', 'nosniff');
        }

        $cards = '';
        foreach ($users as $online) {
            $path = ProfileHtml::memberPath($this->basePath, $online->username);
            $safeUsername = ProfileHtml::escape($online->username);
            // The image endpoint is authoritative for media visibility. Request it
            // even when a cached directory hint is false and retain the monogram
            // for users without a visible avatar.
            $avatar = '<span class="member-avatar-frame"><img class="avatar" data-member-avatar-image src="'
                . ProfileHtml::escape($path . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                . '<span class="avatar member-avatar-fallback" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($online->username) . '</span></span>';
            $cards .= '<a class="member-directory-card is-online" href="' . ProfileHtml::escape($path) . '" aria-label="'
                . $safeUsername . ' profilini aç">' . $avatar
                . '<span class="member-directory-copy"><strong>' . $safeUsername . '</strong>'
                . '<small><span class="online-dot" aria-hidden="true"></span>Şu anda çevrimiçi</small>'
                . ProfileRoleBannerHtml::render(
                    is_string($online->userId) ? ($roleBannersByUser[$online->userId] ?? []) : [],
                    $this->basePath,
                )
                . ($online->activityLabel === null
                    ? ''
                    : '<small class="member-directory-activity">' . ProfileHtml::escape($online->activityLabel) . '</small>')
                . '</span></a>';
        }
        if (!$presenceAvailable) {
            $cards = '<div class="member-directory-grid" data-online-members-list><div class="surface-empty" role="status">'
                . 'Çevrimiçi üye bilgisi şu anda alınamıyor. Lütfen biraz sonra yeniden dene.'
                . '</div></div>';
        } else {
            $cards = $cards === ''
                ? '<div class="member-directory-grid" data-online-members-list><div class="surface-empty">Görünür çevrimiçi kullanıcı bulunmuyor.</div></div>'
                : '<div class="member-directory-grid" data-online-members-list>' . $cards . '</div>';
        }

        $settings = '';
        if ($actor !== null && $this->presence !== null) {
            if ($viewerVisibility instanceof PresenceVisibility) {
                $current = $viewerVisibility;
                $action = ProfileHtml::escape($this->basePath->prepend('/account/presence'));
                $settings = '<form class="surface-panel presence-settings" data-presence-settings method="post" action="' . $action
                    . '" aria-label="Çevrimiçi görünürlük ayarı">'
                    . '<label><span>Çevrimiçi görünürlüğüm</span><select name="visibility">'
                    . self::option(PresenceVisibility::Hidden, $current, 'Gizli')
                    . self::option(PresenceVisibility::Members, $current, 'Yalnız üyeler')
                    . self::option(PresenceVisibility::Public, $current, 'Herkes')
                    . '</select></label><button type="submit">Kaydet</button>'
                    . '<span class="muted" data-presence-status aria-live="polite"></span></form>';
            } else {
                $settings = '<p class="muted presence-settings-note" role="status">'
                    . 'Görünürlük ayarı şu anda yüklenemedi. Çevrimiçi üye listesi kullanılabilir.'
                    . '</p>';
            }
        } elseif ($actor !== null) {
            $settings = '<p class="muted presence-settings-note" role="status">'
                . 'Hesap ve çevrimiçi görünürlük bilgisi şu anda alınamıyor.'
                . '</p>';
        }
        $visibilityNotice = $presenceAvailable && $viewerHidden
            ? '<div class="presence-visibility-notice" role="status"><span class="presence-visibility-notice-mark" aria-hidden="true">i</span>'
                . '<div><strong>Gizli görünüyorsun</strong><p>Bu ayarla hesabın çevrimiçi üye listesinde görünmez. Listede görünmek için aşağıdaki ayardan “Yalnız üyeler” veya “Herkes” seçip Kaydet’e bas.</p></div></div>'
            : '';

        $refreshUrl = ProfileHtml::escape($this->basePath->prepend('/members/online?format=json'));
        $onlineValue = $presenceAvailable ? count($users) : '—';
        $onlineIntro = $presenceAvailable
            ? 'Son 5 dakika içinde aktif olan ve görünürlüğünü paylaşan üyeleri gör.'
            : 'Çevrimiçi üye bilgisi şu anda alınamıyor. Biraz sonra yeniden deneyebilirsin.';
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
            . ProfileHtml::escape($this->basePath->prepend('/members')) . '">Tüm üyeleri keşfet</a>'
            . '<a class="fx-btn" href="' . ProfileHtml::escape($this->basePath->prepend('/members/staff'))
            . '">Yetkili ekip</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            'Şu anda çevrimiçi olan üyeler.',
            $onlineIntro,
            [
                ['label' => 'Görünür çevrimiçi', 'value' => $onlineValue],
                ['label' => 'Aktiflik aralığı', 'value' => '5 dk'],
                ['label' => 'Görünür profil', 'value' => $onlineValue],
            ],
            true,
            $heroActions,
            [
                ['eyebrow' => 'TOPLULUK · CANLI', 'title' => 'Şu anda çevrimiçi olan üyeler.', 'intro' => $onlineIntro, 'stats' => [
                    ['label' => 'Görünür çevrimiçi', 'value' => $onlineValue], ['label' => 'Aktiflik aralığı', 'value' => '5 dk'], ['label' => 'Görünür profil', 'value' => $onlineValue],
                ]],
                ['eyebrow' => 'ÜYELER · HAREKET · TOPLULUK', 'title' => 'Toplulukta kimler var, keşfet.', 'intro' => 'Görünürlük tercihine göre çevrimiçi üyeleri ve profil bilgilerini incele.', 'stats' => [
                    ['label' => 'Şu anda görünür', 'value' => $onlineValue], ['label' => 'Son etkinlik', 'value' => '5 dk'], ['label' => 'Üye dizini', 'value' => 'Açık'],
                ]],
                ['eyebrow' => 'TANIŞ · PAYLAŞ · KATIL', 'title' => 'Yeni bağlantılar kur.', 'intro' => 'Üyeleri keşfet ve toplulukta seni ilgilendiren konuşmalara katıl.', 'stats' => [
                    ['label' => 'Çevrimiçi üye', 'value' => $onlineValue], ['label' => 'Üye profilleri', 'value' => 'Görünür'], ['label' => 'Aktiflik aralığı', 'value' => '5 dk'],
                ]],
            ],
        );
        $body = '<section class="online-users-page discovery-page">' . $hero . $visibilityNotice . $settings
            . '<section class="surface-panel online-users-results" data-online-members-widget data-online-members-url="'
            . $refreshUrl . '">'
            . ($presenceAvailable
                ? '<div class="member-directory-summary" role="status"><span>Görünür çevrimiçi</span><strong>'
                    . '<span data-online-members-count>' . number_format(count($users), 0, ',', '.') . '</span></strong></div>'
                : '') . $cards
            . '</section></section>';
        $breadcrumbs = new BreadcrumbTrail([
            new BreadcrumbItem('Ana Sayfa', '/'),
            new BreadcrumbItem('Üyeler', '/members'),
            new BreadcrumbItem('Çevrimiçi'),
        ]);

        return Response::html(ProfileHtml::page(
            'Çevrimiçi Kullanıcılar',
            $body,
            $this->basePath,
            breadcrumbs: $breadcrumbs,
            authenticated: $actor !== null,
        ))->withHeader('Cache-Control', 'private, no-store');
    }

    private static function option(
        PresenceVisibility $value,
        PresenceVisibility $current,
        string $label,
    ): string {
        return '<option value="' . $value->value . '"' . ($value === $current ? ' selected' : '') . '>'
            . ProfileHtml::escape($label) . '</option>';
    }
}
