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
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final readonly class StaffDirectoryHandler implements RequestHandlerInterface
{
    private const PAGE_SIZE = 24;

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
        try {
            $query = self::scalar($request->query(), 'q', 64) ?? '';
            $page = self::page($request->query());
            $offset = ($page - 1) * self::PAGE_SIZE;
            $members = $this->directory->searchPublicStaff($query, self::PAGE_SIZE, $offset, $viewerId !== null, $viewerId);
            $roleBannersByUser = $this->directory->memberProfileRoleBannersForUsers(array_map(
                static fn (array $member): EntityId => EntityId::fromString($member['user_id']),
                $members,
            ));
            $total = $this->directory->countPublicStaff($query);
        } catch (ProfileException) {
            return Response::text('Bad Request', 400)->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        $cards = '';
        foreach ($members as $member) {
            $username = $member['username'];
            $path = ProfileHtml::memberPath($this->basePath, $username);
            $safePath = ProfileHtml::escape($path);
            $safeUsername = ProfileHtml::escape($username);
            $joined = ProfileHtml::escape(substr($member['created_at'], 0, 10));
            $avatar = '<span class="member-directory-avatar-wrap"><img class="avatar" data-member-avatar-image src="'
                . $safePath . '/avatar" alt="" loading="lazy" decoding="async">'
                . '<span class="avatar member-directory-avatar-fallback" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($username) . '</span></span>';

            $cards .= '<a class="member-directory-card member-staff-card" href="' . $safePath . '" aria-label="'
                . $safeUsername . ' profilini aç">' . $avatar
                . '<span class="member-directory-copy"><strong>' . $safeUsername . '</strong>'
                . '<small>Yetkili ekip · Katılım ' . $joined . '</small>'
                . ProfileRoleBannerHtml::render($roleBannersByUser[$member['user_id']] ?? [], $this->basePath)
                . '</span></a>';
        }

        $cards = $cards === ''
            ? '<div class="surface-empty">Bu filtrelerle görüntülenebilir yetkili bulunmuyor.</div>'
            : '<div class="member-directory-grid">' . $cards . '</div>';

        $action = ProfileHtml::escape($this->basePath->prepend('/members/staff'));
        $description = 'Forwext topluluğuna destek veren yetkili ekibi tanı ve profillerini incele.';
        $stats = [
            ['label' => 'Yetkili profili', 'value' => $total],
            ['label' => 'Bu sayfada', 'value' => count($members)],
            ['label' => 'Sayfa', 'value' => $page],
        ];
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
            . ProfileHtml::escape($this->basePath->prepend('/members')) . '">Tüm üyeler</a>'
            . '<a class="fx-btn" href="' . ProfileHtml::escape($this->basePath->prepend('/forums'))
            . '">Forumları keşfet →</a></div>';
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            'Yetkili Ekip',
            $description,
            $stats,
            true,
            $heroActions,
            [
                ['eyebrow' => 'TOPLULUK · YETKİLİ EKİP', 'title' => 'Yetkili ekiple tanış.', 'intro' => $description, 'stats' => $stats],
                ['eyebrow' => 'DESTEK · GÜVEN · TOPLULUK', 'title' => 'Topluluğa destek olan üyeler.', 'intro' => 'Yetkililerin herkese açık profillerini görüntüle ve forumdaki çalışmalarını keşfet.', 'stats' => $stats],
                ['eyebrow' => 'ÜYELER · PROFİLLER · FORUMLAR', 'title' => 'Doğru kişilere kolayca ulaş.', 'intro' => 'Yetkili dizininde ara, profilleri incele ve topluluk alanlarına geri dön.', 'stats' => $stats],
            ],
        );
        $body = '<section class="member-directory-page member-staff-page discovery-page">'
            . $hero
            . '<section class="surface-panel member-directory-filter"><form class="member-directory-form" method="get" action="'
            . $action . '" aria-label="Yetkili dizini filtreleri"><label><span>Kullanıcı ara</span><input name="q" maxlength="64" value="'
            . ProfileHtml::escape($query) . '" placeholder="Kullanıcı adı"></label>'
            . '<button type="submit">Filtrele</button></form></section>'
            . '<section class="surface-panel member-directory-results">'
            . '<div class="member-directory-summary" role="status"><span>Yetkili sonuçları</span><strong>'
            . number_format($total, 0, ',', '.') . '</strong></div>' . $cards
            . self::pagination($this->basePath, $query, $page, $total) . '</section></section>';

        $breadcrumbs = new BreadcrumbTrail([
            new BreadcrumbItem('Ana Sayfa', '/'),
            new BreadcrumbItem('Üyeler', '/members'),
            new BreadcrumbItem('Yetkili Ekip'),
        ]);

        return Response::html(ProfileHtml::page(
            'Yetkili Ekip',
            $body,
            $this->basePath,
            authenticated: $viewerId !== null,
            viewerId: $viewerId?->value(),
            staffAuthorizer: $this->staffAuthorizer,
            breadcrumbs: $breadcrumbs,
        ))->withHeader('Cache-Control', $viewerId === null ? 'public, max-age=30' : 'private, no-store');
    }

    /** @param array<string, mixed> $query */
    private static function scalar(array $query, string $key, int $maxBytes): ?string
    {
        $value = $query[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || strlen($value) > $maxBytes || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new ProfileException('Staff directory parameter is invalid.');
        }
        return trim($value);
    }

    /** @param array<string, mixed> $query */
    private static function page(array $query): int
    {
        $value = self::scalar($query, 'page', 4);
        if ($value === null || $value === '') {
            return 1;
        }
        if (preg_match('/^[1-9][0-9]{0,3}$/D', $value) !== 1 || (int) $value > 1000) {
            throw new ProfileException('Staff directory page is invalid.');
        }
        return (int) $value;
    }

    private static function pagination(BasePath $basePath, string $query, int $page, int $total): string
    {
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        if ($lastPage <= 1) {
            return '';
        }

        $links = '';
        if ($page > 1) {
            $links .= self::pageLink($basePath, $query, $page - 1, 'Önceki');
        }

        $targets = array_values(array_unique(array_filter(
            [1, $page - 1, $page, $page + 1, $lastPage],
            static fn (int $candidate): bool => $candidate >= 1 && $candidate <= $lastPage,
        )));
        sort($targets);

        $previous = null;
        foreach ($targets as $target) {
            if ($previous !== null && $target - $previous > 1) {
                $links .= '<span class="member-pagination-gap" aria-hidden="true">…</span>';
            }
            $links .= self::pageLink($basePath, $query, $target, (string) $target, $target === $page);
            $previous = $target;
        }

        if ($page < $lastPage) {
            $links .= self::pageLink($basePath, $query, $page + 1, 'Sonraki');
        }

        return '<nav class="surface-pagination member-pagination" aria-label="Yetkili sayfaları">' . $links . '</nav>';
    }

    private static function pageLink(
        BasePath $basePath,
        string $query,
        int $target,
        string $label,
        bool $current = false,
    ): string {
        $params = ['page' => $target];
        if ($query !== '') {
            $params['q'] = $query;
        }
        $href = $basePath->prepend('/members/staff') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return '<a' . ($current ? ' aria-current="page"' : '') . ' href="'
            . ProfileHtml::escape($href) . '">' . ProfileHtml::escape($label) . '</a>';
    }
}
