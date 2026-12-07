<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Profile\ProfileException;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final readonly class MemberDirectoryHandler implements RequestHandlerInterface
{
    private const PAGE_SIZE = 30;

    public function __construct(
        private ProfileDirectoryReader $directory,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private ?PermissionAuthorizer $staffAuthorizer = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $viewerId = $this->viewers->resolve($request);
        $onlineSince = gmdate('Y-m-d H:i:s', time() - 300);
        try {
            $query = self::scalar($request->query(), 'q', 64) ?? '';
            $location = self::scalar($request->query(), 'location', 120) ?? '';
            $interests = self::scalar($request->query(), 'interests', 120) ?? '';
            $sort = self::scalar($request->query(), 'sort', 16) ?? 'newest';
            $role = self::scalar($request->query(), 'role', 12) ?? 'all';
            $status = self::scalar($request->query(), 'status', 12) ?? 'all';
            $view = self::scalar($request->query(), 'view', 8) ?? 'grid';
            if (!in_array($sort, ['newest', 'username', 'messages'], true)
                || !in_array($role, ['all', 'staff'], true)
                || !in_array($status, ['all', 'online'], true)
                || !in_array($view, ['grid', 'list'], true)) {
                throw new ProfileException('Member directory filter is invalid.');
            }
            $page = self::page($request->query());
            $staffOnly = $role === 'staff';
            $onlineOnly = $status === 'online';
            $total = $this->directory->countPublic(
                $query, $staffOnly, $onlineOnly, $viewerId !== null, $onlineSince, $location, $interests,
            );
            $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
            $page = min($page, $lastPage);
            $members = $this->directory->searchPublic(
                $query,
                $sort,
                self::PAGE_SIZE,
                ($page - 1) * self::PAGE_SIZE,
                $staffOnly,
                $viewerId !== null,
                $onlineSince,
                $onlineOnly,
                $location,
                $interests,
                $viewerId,
            );
            $roleBannersByUser = $this->directory->memberProfileRoleBannersForUsers(array_map(
                static fn (array $member): EntityId => EntityId::fromString($member['user_id']),
                $members,
            ));
            $allMembers = $this->directory->countPublic();
            $onlineMembers = $this->directory->countPublicOnline($viewerId !== null, $onlineSince);
            $newMembers = $this->directory->countPublicCreatedSince(gmdate('Y-m-01 00:00:00'));
        } catch (ProfileException) {
            return Response::text('Bad Request', 400)->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        $cards = '';
        foreach ($members as $member) {
            $username = $member['username'];
            $path = ProfileHtml::escape(ProfileHtml::memberPath($this->basePath, $username));
            $safeUsername = ProfileHtml::escape($username);
            $joined = ProfileHtml::escape(substr($member['created_at'], 0, 10));
            $online = $member['is_online'];
            $avatar = '<img class="avatar" data-member-avatar-image src="' . $path . '/avatar" alt="" loading="lazy" decoding="async">'
                . '<span class="avatar member-directory-avatar-fallback" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($username) . '</span>';
            $badge = $member['is_staff'] ? 'Yetkili ekip' : 'Topluluk üyesi';
            $details = '';
            if ($member['location'] !== '') {
                $details .= '<small class="member-directory-location"><span aria-hidden="true">⌖</span> '
                    . ProfileHtml::escape($member['location']) . '</small>';
            }
            if ($member['interests'] !== '') {
                $details .= '<small class="member-directory-interests">' . ProfileHtml::escape($member['interests']) . '</small>';
            }
            $cards .= '<article class="member-directory-card"><div class="member-directory-card-top"><a class="member-directory-profile" data-member-hovercard-trigger data-member-username="' . $safeUsername . '" href="' . $path
                . '" aria-label="' . $safeUsername . ' profilini aç"><span class="member-directory-avatar-wrap">' . $avatar
                . ($online ? '<span class="member-directory-presence is-online" role="img" aria-label="Şu anda çevrimiçi" title="Şu anda çevrimiçi"></span>' : '') . '</span>'
                . '<span class="member-directory-copy"><strong>' . $safeUsername . '</strong><small>' . $badge . '</small>'
                . ProfileRoleBannerHtml::render($roleBannersByUser[$member['user_id']] ?? [], $this->basePath)
                . '</span></a>'
                . ($online ? '<span class="member-directory-status is-online">Çevrimiçi</span>' : '') . '</div>'
                . $details
                . '<div class="member-directory-stats">'
                . '<span><strong>' . number_format($member['post_count'], 0, ',', '.') . '</strong><small>Mesaj</small></span>'
                . '<span><strong>' . number_format($member['thread_count'], 0, ',', '.') . '</strong><small>Konu</small></span>'
                . '<span><strong>' . $joined . '</strong><small>Katılım</small></span>'
                . '</div><a class="member-directory-open" href="' . $path . '">Profili gör <span aria-hidden="true">→</span></a></article>';
        }
        if ($cards === '') {
            $cards = '<div class="surface-empty member-directory-empty"><strong>Üye bulunamadı</strong>'
                . '<p>Arama veya filtreleri değiştirip yeniden deneyebilirsin.</p><a href="'
                . ProfileHtml::escape($this->basePath->prepend('/members')) . '">Filtreleri temizle</a></div>';
        } else {
            $cards = '<div class="member-directory-grid' . ($view === 'list' ? ' is-list' : '') . '">' . $cards . '</div>';
        }

        $action = ProfileHtml::escape($this->basePath->prepend('/members'));
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
            . ProfileHtml::escape($this->basePath->prepend($viewerId === null ? '/register' : '/forums')) . '">'
            . ($viewerId === null ? 'Üye ol' : 'Topluluğu keşfet') . '</a><a class="fx-btn" href="'
            . ProfileHtml::escape($this->basePath->prepend('/forums')) . '">Forumları keşfet <span aria-hidden="true">→</span></a><a class="fx-btn" href="'
            . ProfileHtml::escape($this->basePath->prepend('/members/leaderboard')) . '">Üye sıralamaları</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            'Topluluğumuzun değerli üyeleri.',
            'Aynı ilgi alanlarını paylaşan, öğrenen, üreten ve birbirine destek olan üyelerle tanış.',
            [
                ['label' => 'Toplam üye', 'value' => $allMembers],
                ['label' => 'Şu an çevrimiçi', 'value' => $onlineMembers],
                ['label' => 'Bu ay katılan', 'value' => $newMembers],
            ],
            true,
            $heroActions,
            [
                ['eyebrow' => 'TOPLULUK · ÜYELER', 'title' => 'Topluluğumuzun değerli üyeleri.', 'intro' => 'Aynı ilgi alanlarını paylaşan, öğrenen, üreten ve birbirine destek olan üyelerle tanış.', 'stats' => [
                    ['label' => 'Toplam üye', 'value' => $allMembers], ['label' => 'Şu an çevrimiçi', 'value' => $onlineMembers], ['label' => 'Bu ay katılan', 'value' => $newMembers],
                ]],
                ['eyebrow' => 'TANIŞ · TAKİP ET · PAYLAŞ', 'title' => 'İlgini çeken üyeleri keşfet.', 'intro' => 'Üye profillerini incele, topluluk içindeki çalışmalarını gör ve yeni bağlantılar kur.', 'stats' => [
                    ['label' => 'Açık profil', 'value' => $allMembers], ['label' => 'Aktif üye', 'value' => $onlineMembers], ['label' => 'Yeni üye', 'value' => $newMembers],
                ]],
                ['eyebrow' => 'BİRLİKTE ÖĞREN · BİRLİKTE GELİŞ', 'title' => 'Yeni bağlantılar kur ve birlikte ilerle.', 'intro' => 'Forumlarda fikir alışverişi yap; ortak ilgi alanlarına sahip üyelerle bilgi ve deneyim paylaş.', 'stats' => [
                    ['label' => 'Topluluk üyesi', 'value' => $allMembers], ['label' => 'Şimdi görünür', 'value' => $onlineMembers], ['label' => 'Son katılanlar', 'value' => $newMembers],
                ]],
            ],
        );
        $body = '<section class="member-directory-page discovery-page">'
            . $hero
            . '<div class="member-directory-content"><nav class="member-directory-breadcrumb" aria-label="Sayfa yolu">'
            . '<a href="' . ProfileHtml::escape($this->basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<span>Üyeler</span><span aria-hidden="true">›</span><span aria-current="page">Üye dizini</span></nav>'
            . '<form class="member-directory-filter surface-panel" method="get" action="' . $action . '" aria-label="Üye dizini filtreleri">'
            . '<label class="member-directory-search"><span>Üye ara</span><input name="q" maxlength="64" value="'
            . ProfileHtml::escape($query) . '" placeholder="Kullanıcı adına göre ara"></label>'
            . '<label><span>Üye grubu</span><select name="role"><option value="all"' . ($role === 'all' ? ' selected' : '')
            . '>Tüm roller</option><option value="staff"' . ($role === 'staff' ? ' selected' : '') . '>Yetkili ekip</option></select></label>'
            . '<label><span>Konum</span><input name="location" maxlength="120" value="' . ProfileHtml::escape($location)
            . '" placeholder="Şehir veya ülke"></label><label><span>İlgi alanı</span><input name="interests" maxlength="120" value="'
            . ProfileHtml::escape($interests) . '" placeholder="Örn. tasarım"></label>'
            . '<label><span>Durum</span><select name="status"><option value="all"' . ($status === 'all' ? ' selected' : '')
            . '>Tüm durumlar</option><option value="online"' . ($status === 'online' ? ' selected' : '') . '>Çevrimiçi</option></select></label>'
            . '<label><span>Sıralama</span><select name="sort"><option value="newest"' . ($sort === 'newest' ? ' selected' : '')
            . '>En yeni</option><option value="messages"' . ($sort === 'messages' ? ' selected' : '')
            . '>En aktif</option><option value="username"' . ($sort === 'username' ? ' selected' : '') . '>İsim</option></select></label>'
            . '<input type="hidden" name="view" value="' . ProfileHtml::escape($view) . '"><button type="submit"><span aria-hidden="true">⌕</span> Ara</button></form>'
            . '<div class="member-directory-layout"><section class="surface-panel member-directory-results"><div class="member-directory-results-head"><div><h2>Topluluk üyeleri</h2>'
            . '<p>' . number_format($total, 0, ',', '.') . ' herkese açık profil' . ($status === 'online' ? ' · çevrimiçi' : '') . '</p></div><div class="member-directory-toolbar">'
            . '<div class="member-directory-view" aria-label="Görünüm seçimi">'
            . self::viewLink($this->basePath, $query, $location, $interests, $role, $status, $sort, 'grid', $view === 'grid', '▦', 'Kart görünümü')
            . self::viewLink($this->basePath, $query, $location, $interests, $role, $status, $sort, 'list', $view === 'list', '☰', 'Liste görünümü')
            . '</div></div></div>' . $cards . self::pagination($this->basePath, $query, $location, $interests, $role, $status, $sort, $view, $page, $total)
            . '</section></div></div></section>';

        return Response::html(ProfileHtml::page(
            'Üyeler',
            $body,
            $this->basePath,
            breadcrumbs: new BreadcrumbTrail([]),
            authenticated: $viewerId !== null,
            viewerId: $viewerId?->value(),
            staffAuthorizer: $this->staffAuthorizer,
        ))->withHeader('Cache-Control', $viewerId === null ? 'public, max-age=30' : 'private, no-store');
    }

    /** @param array<string, mixed> $query */
    private static function scalar(array $query, string $key, int $maxBytes): ?string
    {
        $value = $query[$key] ?? null;
        if ($value === null) return null;
        if (!is_string($value) || strlen($value) > $maxBytes || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new ProfileException('Member directory parameter is invalid.');
        }
        return trim($value);
    }

    /** @param array<string, mixed> $query */
    private static function page(array $query): int
    {
        $value = self::scalar($query, 'page', 4);
        if ($value === null || $value === '') return 1;
        if (preg_match('/^[1-9][0-9]{0,3}$/D', $value) !== 1 || (int) $value > 1000) {
            throw new ProfileException('Member directory page is invalid.');
        }
        return (int) $value;
    }

    private static function viewLink(BasePath $basePath, string $query, string $location, string $interests, string $role, string $status, string $sort, string $view, bool $current, string $icon, string $label): string
    {
        $href = $basePath->prepend('/members') . '?' . http_build_query(array_filter([
            'q' => $query, 'location' => $location, 'interests' => $interests, 'role' => $role, 'status' => $status, 'sort' => $sort, 'view' => $view,
        ], static fn (?string $v): bool => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986);
        return '<a href="' . ProfileHtml::escape($href) . '" aria-label="' . ProfileHtml::escape($label) . '"'
            . ($current ? ' aria-current="true"' : '') . '>' . $icon . '</a>';
    }

    private static function pagination(BasePath $basePath, string $query, string $location, string $interests, string $role, string $status, string $sort, string $view, int $page, int $total): string
    {
        $last = max(1, (int) ceil($total / self::PAGE_SIZE));
        if ($last <= 1) return '';
        $links = '';
        if ($page > 1) {
            $links .= self::pageLink($basePath, $query, $location, $interests, $role, $status, $sort, $view, $page - 1, 'Önceki');
        }

        $targets = array_values(array_unique(array_filter([1, $page - 1, $page, $page + 1, $last], static fn (int $n): bool => $n >= 1 && $n <= $last)));
        sort($targets);
        $previous = null;
        foreach ($targets as $target) {
            if ($previous !== null && $target - $previous > 1) {
                $links .= '<span class="member-pagination-gap" aria-hidden="true">…</span>';
            }
            $links .= self::pageLink($basePath, $query, $location, $interests, $role, $status, $sort, $view, $target, (string) $target, $target === $page);
            $previous = $target;
        }

        if ($page < $last) {
            $links .= self::pageLink($basePath, $query, $location, $interests, $role, $status, $sort, $view, $page + 1, 'Sonraki');
        }

        return '<nav class="surface-pagination member-pagination" aria-label="Üye sayfaları">' . $links . '</nav>';
    }

    private static function pageLink(BasePath $basePath, string $query, string $location, string $interests, string $role, string $status, string $sort, string $view, int $target, string $label, bool $current = false): string
    {
            $href = $basePath->prepend('/members') . '?' . http_build_query(array_filter([
                'q' => $query, 'location' => $location, 'interests' => $interests, 'role' => $role, 'status' => $status, 'sort' => $sort, 'view' => $view, 'page' => (string) $target,
            ], static fn (?string $v): bool => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986);
        return '<a href="' . ProfileHtml::escape($href) . '"' . ($current ? ' aria-current="page"' : '') . '>' . ProfileHtml::escape($label) . '</a>';
    }
}
