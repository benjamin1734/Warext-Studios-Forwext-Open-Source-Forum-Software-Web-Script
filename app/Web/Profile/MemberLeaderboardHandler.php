<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Profile\MemberRankingReader;
use Forwext\Core\Routing\BasePath;

final readonly class MemberLeaderboardHandler implements RequestHandlerInterface
{
    private const RANKS = [
        'active' => ['En çok aktif', 'Most active'],
        'messages' => ['En çok mesaj', 'Most messages'],
        'reactions' => ['En yüksek tepki puanı', 'Highest reaction score'],
        'points' => ['En çok puan', 'Most points'],
        'solutions' => ['En çok çözüm', 'Most solutions'],
        'listings' => ['En çok ilan', 'Most listings'],
    ];

    public function __construct(
        private MemberRankingReader $rankings,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $viewer = $this->viewers->resolve($request);
        $language = SiteLanguage::currentFromGlobals();
        $localized = static fn (array $labels): string => $labels[$language === 'en' ? 1 : 0];
        $selected = $request->query()['rank'] ?? 'overview';
        $period = $request->query()['period'] ?? 'all';
        if (!is_string($selected) || ($selected !== 'overview' && !isset(self::RANKS[$selected]))) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        }
        if (!is_string($period) || !in_array($period, ['all', 'month'], true)
            || ($period === 'month' && $selected !== 'messages')) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        }
        $includeMembersOnly = $viewer !== null;
        $sidebar = '<nav class="member-ranking-nav" aria-label="' . ($language === 'en' ? 'Member rankings' : 'Üye sıralamaları') . '"><h2>' . ($language === 'en' ? 'Members' : 'Üyeler') . '</h2>';
        $entries = ['overview' => ['Genel bakış', 'Overview']] + self::RANKS;
        foreach ($entries as $key => $rankLabels) {
            $href = $this->basePath->prepend('/members/leaderboard') . ($key === 'overview' ? '' : '?rank=' . rawurlencode($key));
            $sidebar .= '<a href="' . ProfileHtml::escape($href) . '"' . ($selected === $key ? ' aria-current="page"' : '') . '>'
                . ProfileHtml::escape($localized($rankLabels)) . '</a>';
        }
        $sidebar .= '</nav>';

        $content = '';
        if ($selected === 'overview') {
            $content .= '<div class="member-ranking-grid">';
            $visibleCards = 0;
            foreach (self::RANKS as $key => $rankLabels) {
                try {
                    $rows = $this->rankings->top($key, 5, 0, $includeMembersOnly);
                } catch (\Throwable $failure) {
                    error_log('Forwext member ranking query unavailable for ' . $key . ' (' . $failure::class . ')'
                        . self::databaseFailureContext($failure) . '.');
                    $rows = null;
                }
                if ($rows !== null) {
                    $rows = self::meaningfulRows($key, $rows);
                }
                // Keep the overview useful when the community is new: an empty
                // ranking should not look like a real leaderboard full of zeroes.
                if ($rows === []) {
                    continue;
                }
                $visibleCards++;
                $content .= $this->rankingCard($key, $localized($rankLabels), $rows, $language);
            }
            $content .= '</div>';
            if ($visibleCards === 0) {
                $content .= '<p class="member-ranking-unavailable" role="status">'
                    . ($language === 'en'
                        ? 'Rankings will appear here when members have eligible activity.'
                        : 'Üyeler sıralamaya girecek katkı sağladığında listeler burada görünecek.')
                    . '</p>';
            }
        } else {
            $monthly = $selected === 'messages' && $period === 'month';
            try {
                $rows = $monthly
                    ? $this->rankings->topMonthlyMessages(100, 0, $includeMembersOnly)
                    : $this->rankings->top($selected, 100, 0, $includeMembersOnly);
            } catch (\Throwable $failure) {
                error_log('Forwext member ranking query unavailable for ' . $selected . ' (' . $failure::class . ')'
                    . self::databaseFailureContext($failure) . '.');
                $rows = null;
            }
            $range = $selected === 'messages'
                ? '<nav class="member-ranking-range" aria-label="' . ($language === 'en' ? 'Message ranking period' : 'Mesaj sıralaması dönemi') . '">'
                    . '<a href="' . ProfileHtml::escape($this->basePath->prepend('/members/leaderboard?rank=messages&period=month')) . '"' . ($monthly ? ' aria-current="page"' : '') . '>'
                    . ($language === 'en' ? 'This month' : 'Bu ay') . '</a><a href="'
                    . ProfileHtml::escape($this->basePath->prepend('/members/leaderboard?rank=messages')) . '"' . (!$monthly ? ' aria-current="page"' : '') . '>'
                    . ($language === 'en' ? 'All time' : 'Tüm zamanlar') . '</a></nav>'
                : '';
            $content .= '<section class="surface-panel member-ranking-list"><header><div><span class="forum-eyebrow">' . ($language === 'en' ? 'COMMUNITY · MEMBERS' : 'TOPLULUK · ÜYELER') . '</span>'
                . '<h2>' . ($monthly
                    ? ($language === 'en' ? 'Most messages this month' : 'Ayın en çok mesaj atanları')
                    : ProfileHtml::escape($localized(self::RANKS[$selected]))) . '</h2></div>' . $range . '</header>'
                . ($selected === 'active'
                    ? '<p class="member-ranking-description">' . ($language === 'en'
                        ? 'Total recorded time spent actively using the forum.'
                        : 'Forumda geçirilen toplam kayıtlı aktiflik süresi.') . '</p>'
                    : '')
                . ($rows === null
                    ? '<p class="member-ranking-unavailable" role="status">'
                        . ($language === 'en' ? 'This ranking is temporarily unavailable. Please try again shortly.' : 'Bu sıralama şu anda yüklenemiyor. Lütfen biraz sonra yeniden dene.')
                        . '</p>'
                    : $this->rows($selected, $rows, 100, $language)) . '</section>';
        }

        $body = '<section class="member-leaderboard-page discovery-page"><header class="member-ranking-head"><div><span class="forum-eyebrow">' . ($language === 'en' ? 'COMMUNITY · CONTRIBUTIONS' : 'TOPLULUK · KATKILAR') . '</span>'
            . '<h1>' . ($language === 'en' ? 'Notable members' : 'Dikkate değer üyeler') . '</h1><p>' . ($language === 'en' ? 'Discover community contributors by their activity across the forum.' : 'Topluluğa katkı sağlayan üyeleri farklı alanlardaki etkinlikleriyle keşfet.') . '</p></div></header>'
            . '<div class="member-ranking-layout">' . $sidebar . '<div class="member-ranking-content">' . $content . '</div></div></section>';

        return Response::html(ProfileHtml::page(
            $language === 'en' ? 'Member rankings' : 'Üye sıralamaları', $body, $this->basePath,
            breadcrumbs: new \Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail([
                new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem($language === 'en' ? 'Home' : 'Ana Sayfa', '/'),
                new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem($language === 'en' ? 'Members' : 'Üyeler', '/members'),
                new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem($language === 'en' ? 'Rankings' : 'Sıralamalar'),
            ]),
            authenticated: $viewer !== null,
        ))
            ->withHeader('Cache-Control', 'private, max-age=60');
    }

    /** @param list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}>|null $rows */
    private function rankingCard(string $key, string $label, ?array $rows, string $language): string
    {
        $href = $this->basePath->prepend('/members/leaderboard?rank=' . rawurlencode($key));
        return '<section class="surface-panel member-ranking-card"><header><h2>' . ProfileHtml::escape($label) . '</h2>'
            . '<a href="' . ProfileHtml::escape($href) . '">' . ($language === 'en' ? 'View all' : 'Tümünü gör') . ' <span aria-hidden="true">→</span></a></header>'
            . ($rows === null
                ? '<p class="member-ranking-unavailable" role="status">'
                    . ($language === 'en' ? 'Temporarily unavailable' : 'Şu anda yüklenemiyor') . '</p>'
                : $this->rows($key, $rows, 5, $language)) . '</section>';
    }

    /** @param list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> $rows */
    private function rows(string $key, array $rows, int $limit, string $language): string
    {
        $rows = self::meaningfulRows($key, $rows);
        $html = '<ol class="member-ranking-rows">';
        foreach (array_slice($rows, 0, $limit) as $index => $row) {
            $profile = $this->basePath->prepend('/members/' . rawurlencode($row['username']));
            // Keep the directory usable on shared hosts where mbstring is not enabled.
            $initial = ProfileHtml::initial($row['username']);
            $value = match ($key) {
                'active' => self::activityDuration((int) ($row['active_seconds'] ?? 0), $language),
                'messages' => number_format($row['post_count'], 0, ',', '.'),
                'reactions' => number_format($row['reaction_score'], 0, ',', '.'),
                'points' => number_format($row['points'], 0, ',', '.'),
                'solutions' => number_format($row['solution_count'], 0, ',', '.'),
                'listings' => number_format($row['listing_count'], 0, ',', '.'),
                default => '',
            };
            $valueHtml = $key === 'active'
                ? '<span class="member-ranking-activity"><strong>' . ProfileHtml::escape($value)
                    . '</strong><small>' . ($language === 'en' ? 'total active time' : 'toplam aktiflik')
                    . '</small><small>' . ProfileHtml::escape(self::lastActive($row['last_seen_at_utc'] ?? null, $language)) . '</small></span>'
                : ProfileHtml::escape($value);
            $valueClass = $key === 'active' ? ' member-ranking-value--activity' : '';
            $html .= '<li><span class="member-ranking-position">' . ($index + 1) . '</span><a class="member-ranking-avatar" href="'
                . ProfileHtml::escape($profile) . '" aria-hidden="true"><img src="' . ProfileHtml::escape($profile . '/avatar')
                . '" alt="" loading="lazy" decoding="async"><span>' . $initial . '</span></a>'
                . '<a class="member-ranking-name" href="' . ProfileHtml::escape($profile) . '">' . ProfileHtml::escape($row['username']) . '</a>'
                . '<span class="member-ranking-value' . $valueClass . '">' . $valueHtml . '</span></li>';
        }
        if ($rows === []) {
            $html .= '<li class="member-ranking-empty">' . ($language === 'en' ? 'There are no members to rank yet.' : 'Henüz sıralanacak üye bulunmuyor.') . '</li>';
        }
        return $html . '</ol>';
    }

    /** @param list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> $rows
     * @return list<array{user_id:string,username:string,created_at_utc:string,last_seen_at_utc:?string,active_seconds:int,post_count:int,reaction_score:int,solution_count:int,listing_count:int,points:int}> */
    private static function meaningfulRows(string $key, array $rows): array
    {
        return array_values(array_filter($rows, static function (array $row) use ($key): bool {
            return match ($key) {
                'active' => (int) ($row['active_seconds'] ?? 0) > 0,
                'messages' => (int) ($row['post_count'] ?? 0) > 0,
                'reactions' => (int) ($row['reaction_score'] ?? 0) !== 0,
                'points' => (int) ($row['points'] ?? 0) > 0,
                'solutions' => (int) ($row['solution_count'] ?? 0) > 0,
                'listings' => (int) ($row['listing_count'] ?? 0) > 0,
                default => false,
            };
        }));
    }

    private static function databaseFailureContext(\Throwable $failure): string
    {
        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            if (!$cause instanceof \PDOException) {
                continue;
            }
            $sqlState = preg_match('/^[A-Z0-9]{5}$/D', (string) $cause->getCode()) === 1
                ? (string) $cause->getCode()
                : 'unknown';
            $driverCode = is_array($cause->errorInfo ?? null) && isset($cause->errorInfo[1])
                ? (int) $cause->errorInfo[1]
                : 0;
            return ' [sqlstate=' . $sqlState . ' driver=' . $driverCode . ']';
        }
        return '';
    }

    private static function activityDuration(int $seconds, string $language): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 3600) {
            $minutes = max(1, intdiv($seconds, 60));
            return $language === 'en' ? $minutes . ' min' : $minutes . ' dk';
        }

        $hours = intdiv($seconds, 3600);
        if ($seconds < 30 * 86400) {
            if ($hours < 24) {
                return $language === 'en' ? $hours . ' hr' : $hours . ' sa';
            }
            $days = intdiv($hours, 24);
            if ($days >= 7) {
                $weeks = intdiv($days, 7);
                $remainingDays = $days % 7;
                return $language === 'en'
                    ? $weeks . ' wk' . ($remainingDays > 0 ? ' ' . $remainingDays . ' day' . ($remainingDays === 1 ? '' : 's') : '')
                    : $weeks . ' hf.' . ($remainingDays > 0 ? ' ' . $remainingDays . ' gün' : '');
            }
            $remainingHours = $hours % 24;
            return $language === 'en'
                ? $days . ' day' . ($days === 1 ? '' : 's') . ($remainingHours > 0 ? ' ' . $remainingHours . ' hr' : '')
                : $days . ' gün' . ($remainingHours > 0 ? ' ' . $remainingHours . ' sa' : '');
        }

        // Use calendar-sized display units. Once a month is reached, omit
        // smaller day/hour values; after a year, show only years and months.
        $months = intdiv($seconds, 30 * 86400);
        if ($months < 12) {
            return $language === 'en' ? $months . ' mo' : $months . ' ay';
        }
        $years = intdiv($months, 12);
        $remainingMonths = $months % 12;
        return $language === 'en'
            ? $years . ' yr' . ($remainingMonths > 0 ? ' ' . $remainingMonths . ' mo' : '')
            : $years . ' yıl' . ($remainingMonths > 0 ? ' ' . $remainingMonths . ' ay' : '');
    }

    private static function lastActive(?string $raw, string $language): string
    {
        if ($raw === null || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D', $raw) !== 1) {
            return $language === 'en' ? 'No activity yet' : 'Henüz etkin değil';
        }
        $format = str_contains($raw, '.') ? '!Y-m-d H:i:s.u' : '!Y-m-d H:i:s';
        $last = DateTimeImmutable::createFromFormat($format, $raw, new DateTimeZone('UTC'));
        if (!$last instanceof DateTimeImmutable) {
            return $language === 'en' ? 'Unknown' : 'Bilinmiyor';
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($last > $now) {
            $last = $now;
        }
        $diff = $last->diff($now);
        if ($diff->y > 0) {
            return $language === 'en' ? $diff->y . 'y' . ($diff->m > 0 ? ' ' . $diff->m . 'mo' : '') . ' ago' : $diff->y . ' yıl' . ($diff->m > 0 ? ' ' . $diff->m . ' ay' : '') . ' önce';
        }
        if ($diff->m > 0) {
            $weeks = intdiv($diff->d, 7);
            return $language === 'en' ? $diff->m . 'mo' . ($weeks > 0 ? ' ' . $weeks . 'w' : '') . ' ago' : $diff->m . ' ay' . ($weeks > 0 ? ' ' . $weeks . ' hf.' : '') . ' önce';
        }
        if ($diff->d >= 7) {
            $weeks = intdiv($diff->d, 7);
            $days = $diff->d % 7;
            return $language === 'en' ? $weeks . 'w' . ($days > 0 ? ' ' . $days . 'd' : '') . ' ago' : $weeks . ' hf.' . ($days > 0 ? ' ' . $days . ' gün' : '') . ' önce';
        }
        if ($diff->d > 0) {
            return $language === 'en' ? $diff->d . 'd ago' : $diff->d . ' gün önce';
        }
        if ($diff->h > 0) {
            return $language === 'en' ? $diff->h . 'h ago' : $diff->h . ' saat önce';
        }
        if ($diff->i > 0) {
            return $language === 'en' ? $diff->i . 'm ago' : $diff->i . ' dakika önce';
        }
        return $language === 'en' ? 'Just now' : 'Az önce';
    }
}
