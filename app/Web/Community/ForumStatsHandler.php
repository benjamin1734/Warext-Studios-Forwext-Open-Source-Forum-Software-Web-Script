<?php

declare(strict_types=1);

namespace Forwext\App\Web\Community;

use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Forum\Stats\ForumStatsService;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Presence\PresenceService;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final readonly class ForumStatsHandler implements RequestHandlerInterface
{
    public function __construct(
        private ForumStatsService $stats,
        private PresenceService $presence,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            $body = '<section class="card forum-stats-intro"><h1>Forum İstatistikleri</h1>'
                . '<p>Yetkiye göre forum istatistiklerini görmek için oturum açmalısınız.</p></section>';
            return Response::html(ProfileHtml::page('Forum İstatistikleri', $body, $this->basePath), 401)
                ->withHeader('Cache-Control', 'private, no-store');
        }

        $this->presence->heartbeat($actor);
        try {
            $days = self::window($request->query()['days'] ?? null);
        } catch (InvalidArgumentException) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'private, no-store');
        }
        $stats = $this->stats->forUser($actor);
        $online = count($this->presence->online(true, 100));
        $daily = $this->stats->activityByDay($actor, $days);
        $growth = $this->stats->growthByMonth($actor, 12);
        $activeForums = $this->stats->mostActiveForums($actor);
        $topMembers = $this->stats->topContributors($actor);
        $dailyPosts = array_sum(array_column($daily, 'posts'));
        $dailyThreads = array_sum(array_column($daily, 'threads'));
        $average = $days > 0 ? (int) round($dailyPosts / $days) : 0;
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            'Topluluğumuzun büyüme hikâyesi.',
            'Görüntüleme yetkin olan forumlardaki gerçek konu ve mesaj hareketlerini keşfet.',
            [
                ['label' => 'Üye', 'value' => $stats->activeMembers],
                ['label' => 'Mesaj', 'value' => $stats->posts],
                ['label' => 'Konu', 'value' => $stats->threads],
            ],
            true,
            '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
                . ProfileHtml::escape($this->basePath->prepend('/forums')) . '">Forumları keşfet</a>'
                . '<a class="fx-btn" href="' . ProfileHtml::escape($this->basePath->prepend('/members/online')) . '">Çevrimiçi üyeler</a></div>',
            [
                ['eyebrow' => 'TOPLULUK · İSTATİSTİKLER', 'title' => 'Topluluğumuzun büyüme hikâyesi.', 'intro' => 'Görüntüleme yetkin olan forumlardaki gerçek konu ve mesaj hareketlerini keşfet.', 'stats' => [
                    ['label' => 'Üye', 'value' => $stats->activeMembers], ['label' => 'Mesaj', 'value' => $stats->posts], ['label' => 'Konu', 'value' => $stats->threads],
                ]],
                ['eyebrow' => 'VERİ · HAREKET · TOPLULUK', 'title' => 'Topluluk nasıl büyüyor, gör.', 'intro' => 'Günlük paylaşım hareketlerini ve aylık büyüme eğilimlerini incele.', 'stats' => [
                    ['label' => 'Son ' . $days . ' gün mesajı', 'value' => $dailyPosts], ['label' => 'Son ' . $days . ' gün konusu', 'value' => $dailyThreads], ['label' => 'Günlük ortalama', 'value' => $average],
                ]],
                ['eyebrow' => 'KATIL · PAYLAŞ · GELİŞ', 'title' => 'Her katkı topluluğu ileri taşır.', 'intro' => 'Etkin forumları, katkı sağlayan üyeleri ve yeni tartışmaları birlikte takip et.', 'stats' => [
                    ['label' => 'Aktif üye', 'value' => $stats->activeMembers], ['label' => 'Toplam mesaj', 'value' => $stats->posts], ['label' => 'Toplam konu', 'value' => $stats->threads],
                ]],
            ],
        );
        $body = '<section class="community-stats-page discovery-page">'
            . $hero
            . '<nav class="community-stats-breadcrumb" aria-label="Sayfa yolu"><a href="'
            . ProfileHtml::escape($this->basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . ProfileHtml::escape($this->basePath->prepend('/forums')) . '">Topluluk</a>'
            . '<span aria-hidden="true">›</span><span aria-current="page">İstatistikler</span></nav>'
            . '<div class="community-stats-kpis">'
            . self::stat('Toplam üye', $stats->activeMembers, 'Üye')
            . self::stat('Toplam konu', $stats->threads, 'Konu')
            . self::stat('Toplam mesaj', $stats->posts, 'Mesaj')
            . self::stat('Günlük ortalama', $average, 'Mesaj / gün')
            . '</div><div class="community-stats-layout"><div class="community-stats-main">'
            . self::activityChart($daily, $days, $this->basePath, $dailyPosts, $dailyThreads)
            . self::growthChart($growth)
            . '</div><aside class="community-stats-rail" aria-label="Topluluk sıralamaları">'
            . self::activeForums($activeForums, $this->basePath)
            . self::topMembers($topMembers, $this->basePath) . '</aside></div>'
            . '<div class="community-stats-bottom">'
            . self::stat('Şu anda çevrimiçi', $online, 'Son 5 dakika')
            . self::stat('Son ' . $days . ' günde mesaj', $dailyPosts, 'Görüntülenebilir forumlar')
            . self::stat('Son ' . $days . ' günde konu', $dailyThreads, 'Görüntülenebilir forumlar')
            . '</div></section>';

        return Response::html(ProfileHtml::page(
            'Forum İstatistikleri',
            $body,
            $this->basePath,
            authenticated: true,
        ))->withHeader('Cache-Control', 'private, no-store');
    }

    private static function stat(string $label, int $value, string $detail): string
    {
        return '<article class="community-stats-kpi"><span class="community-stats-kpi-icon" aria-hidden="true">'
            . self::icon($label) . '</span><div><span>' . ProfileHtml::escape($label) . '</span><strong>'
            . number_format($value, 0, ',', '.') . '</strong><small>' . ProfileHtml::escape($detail)
            . '</small></div></article>';
    }

    /** @param mixed $raw */
    private static function window(mixed $raw): int
    {
        if ($raw === null || $raw === '') {
            return 7;
        }
        if (!is_string($raw) || !in_array($raw, ['7', '30', '90'], true)) {
            throw new InvalidArgumentException('Forum statistics window is invalid.');
        }
        return (int) $raw;
    }

    /** @param list<array{day:\\DateTimeImmutable,threads:int,posts:int}> $daily */
    private static function activityChart(array $daily, int $days, BasePath $basePath, int $posts, int $threads): string
    {
        $max = 1;
        foreach ($daily as $row) {
            $max = max($max, $row['posts'], $row['threads']);
        }
        $bars = '';
        foreach ($daily as $row) {
            $postHeight = $row['posts'] === 0 ? 0 : max(2, (int) round(($row['posts'] / $max) * 100));
            $threadHeight = $row['threads'] === 0 ? 0 : max(2, (int) round(($row['threads'] / $max) * 100));
            $day = $row['day']->format('d.m');
            $bars .= '<div class="community-stats-day" aria-label="' . ProfileHtml::escape($day . ': ' . $row['threads']
                . ' konu, ' . $row['posts'] . ' mesaj') . '"><div class="community-stats-bars">'
                . '<span class="is-thread" style="--bar-height:' . $threadHeight . '%" title="' . $row['threads'] . ' konu"></span>'
                . '<span class="is-post" style="--bar-height:' . $postHeight . '%" title="' . $row['posts'] . ' mesaj"></span>'
                . '</div><time datetime="' . $row['day']->format('Y-m-d') . '">' . ProfileHtml::escape($day) . '</time></div>';
        }
        $select = '<form method="get" action="' . ProfileHtml::escape($basePath->prepend('/stats'))
            . '" class="community-stats-range"><label><span class="visually-hidden">İstatistik aralığı</span><select name="days">';
        foreach ([7 => 'Son 7 gün', 30 => 'Son 30 gün', 90 => 'Son 90 gün'] as $option => $label) {
            $select .= '<option value="' . $option . '"' . ($option === $days ? ' selected' : '') . '>'
                . $label . '</option>';
        }
        $select .= '</select></label><button type="submit">Uygula</button></form>';
        $chartLabel = 'Topluluk aktivitesi. ' . implode('; ', array_map(
            static fn (array $row): string => $row['day']->format('d.m') . ': ' . $row['threads'] . ' konu, ' . $row['posts'] . ' mesaj',
            $daily,
        ));
        $hasActivity = $posts + $threads > 0;
        if (!$hasActivity) {
            $bars = '<div class="community-stats-activity-empty">Bu aralıkta görüntülenebilir konu veya mesaj hareketi yok.</div>';
        }
        return '<section class="surface-panel community-stats-chart"><header><div><h2>Topluluk aktivitesi</h2>'
            . '<p>Seçilen aralıkta ' . number_format($threads, 0, ',', '.') . ' konu ve '
            . number_format($posts, 0, ',', '.') . ' mesaj oluşturuldu.</p></div>' . $select . '</header>'
            . '<div class="community-stats-legend"><span><i class="is-thread"></i>Konu</span>'
            . '<span><i class="is-post"></i>Mesaj</span></div><figure class="community-stats-plot" role="img" '
            . 'aria-label="' . ProfileHtml::escape($chartLabel) . '">' . $bars . '</figure></section>';
    }

    /** @param list<array{month:\DateTimeImmutable,members:int,threads:int,posts:int}> $growth */
    private static function growthChart(array $growth): string
    {
        $monthNames = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        $max = 0;
        foreach ($growth as $row) {
            $max = max($max, $row['members'], $row['threads'], $row['posts']);
        }
        if ($max === 0) {
            return '<section class="surface-panel community-stats-chart community-stats-growth">'
                . '<header><div><h2>Topluluk büyüme trendi</h2><p>Son 12 ayın üye, konu ve mesaj hareketi</p></div></header>'
                . '<div class="community-stats-growth-empty">Bu dönem için görüntülenebilir büyüme verisi yok.</div></section>';
        }

        $bars = '';
        $labels = [];
        foreach ($growth as $row) {
            $month = (int) $row['month']->format('n');
            $label = $monthNames[$month] . ' ' . $row['month']->format('y');
            $labels[] = $label . ': ' . $row['members'] . ' yeni üye, ' . $row['threads'] . ' konu, ' . $row['posts'] . ' mesaj';
            $bars .= '<div class="community-stats-growth-month" aria-label="' . ProfileHtml::escape(end($labels)) . '">'
                . '<div><i class="is-member" style="--growth-height:' . self::barHeight($row['members'], $max) . '%"></i>'
                . '<i class="is-thread" style="--growth-height:' . self::barHeight($row['threads'], $max) . '%"></i>'
                . '<i class="is-post" style="--growth-height:' . self::barHeight($row['posts'], $max) . '%"></i></div>'
                . '<time datetime="' . $row['month']->format('Y-m') . '">' . ProfileHtml::escape($monthNames[$month]) . '</time></div>';
        }
        return '<section class="surface-panel community-stats-chart community-stats-growth"><header><div>'
            . '<h2>Topluluk büyüme trendi</h2><p>Son 12 ayın gerçek üye, konu ve mesaj hareketi</p></div></header>'
            . '<div class="community-stats-legend"><span><i class="is-member"></i>Üye</span>'
            . '<span><i class="is-thread"></i>Konu</span><span><i class="is-post"></i>Mesaj</span></div>'
            . '<figure class="community-stats-growth-plot" role="img" aria-label="'
            . ProfileHtml::escape(implode('; ', $labels)) . '">' . $bars . '</figure></section>';
    }

    private static function barHeight(int $value, int $max): int
    {
        return $value === 0 ? 0 : max(3, (int) round(($value / $max) * 100));
    }

    /** @param list<array{title:string,slug:string,thread_count:int,post_count:int}> $forums */
    private static function activeForums(array $forums, BasePath $basePath): string
    {
        $max = max(1, ...array_map(static fn (array $forum): int => $forum['post_count'], $forums ?: [['post_count' => 0]]));
        $rows = '';
        foreach ($forums as $index => $forum) {
            $percent = max(4, (int) round(($forum['post_count'] / $max) * 100));
            $href = $basePath->prepend('/forums/' . rawurlencode($forum['slug']));
            $rows .= '<li><span class="community-stats-rank">' . ($index + 1) . '</span><span class="community-stats-node-icon" aria-hidden="true">▤</span>'
                . '<div class="community-stats-row-copy"><a href="' . ProfileHtml::escape($href) . '">'
                . ProfileHtml::escape($forum['title']) . '</a><small>' . number_format($forum['thread_count'], 0, ',', '.')
                . ' konu · ' . number_format($forum['post_count'], 0, ',', '.') . ' mesaj</small><span class="community-stats-progress"><i style="width:'
                . $percent . '%"></i></span></div><strong>' . number_format($forum['post_count'], 0, ',', '.') . '</strong></li>';
        }
        if ($rows === '') {
            $rows = '<li class="community-stats-empty">Görüntülenebilir forumlarda henüz hareket yok.</li>';
        }
        return '<section class="surface-panel community-stats-list"><header><h2>En aktif forumlar</h2><a href="'
            . ProfileHtml::escape($basePath->prepend('/forums')) . '">Tüm forumlar →</a></header><ol>' . $rows . '</ol></section>';
    }

    /** @param list<array{user_id:string,username:string,post_count:int}> $members */
    private static function topMembers(array $members, BasePath $basePath): string
    {
        $max = max(1, ...array_map(static fn (array $member): int => $member['post_count'], $members ?: [['post_count' => 0]]));
        $rows = '';
        foreach ($members as $index => $member) {
            $percent = max(4, (int) round(($member['post_count'] / $max) * 100));
            $href = ProfileHtml::memberPath($basePath, $member['username']);
            $avatar = '<span class="community-stats-avatar" aria-hidden="true"><img data-member-avatar-image src="'
                . ProfileHtml::escape($href . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                . '<span data-avatar-fallback>' . ProfileHtml::initial($member['username']) . '</span></span>';
            $rows .= '<li><span class="community-stats-rank">' . ($index + 1) . '</span><a class="community-stats-member" href="'
                . ProfileHtml::escape($href) . '" data-member-hovercard-trigger data-member-username="' . ProfileHtml::escape($member['username']) . '">' . $avatar . '<span><strong>'
                . ProfileHtml::escape($member['username']) . '</strong><small>' . number_format($member['post_count'], 0, ',', '.')
                . ' mesaj</small></span></a><span class="community-stats-progress"><i style="width:' . $percent . '%"></i></span>'
                . '<strong>' . number_format($member['post_count'], 0, ',', '.') . '</strong></li>';
        }
        if ($rows === '') {
            $rows = '<li class="community-stats-empty">Henüz sıralama oluşturacak görünür mesaj yok.</li>';
        }
        return '<section class="surface-panel community-stats-list community-stats-members"><header><h2>En aktif üyeler</h2>'
            . '<a href="' . ProfileHtml::escape($basePath->prepend('/members')) . '">Tüm üyeler →</a></header><ol>' . $rows . '</ol></section>';
    }

    private static function icon(string $label): string
    {
        return match ($label) {
            'Toplam üye', 'Şu anda çevrimiçi' => '♙',
            'Toplam konu', 'Son 7 günde konu', 'Son 30 günde konu', 'Son 90 günde konu' => '▤',
            'Toplam mesaj', 'Günlük ortalama', 'Son 7 günde mesaj', 'Son 30 günde mesaj', 'Son 90 günde mesaj' => '▣',
            default => '◷',
        };
    }
}
