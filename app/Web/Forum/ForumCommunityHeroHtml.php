<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\Core\Routing\BasePath;

/** Shared, page-specific introduction used across public forum screens. */
final class ForumCommunityHeroHtml
{
    /**
     * @param list<array{label:string,value:int|string}> $stats
     * @param list<array{eyebrow:string,title:string,intro:string,stats?:list<array{label:string,value:int|string}>}>|null $slides
     */
    public static function render(
        BasePath $basePath,
        ?string $headline = null,
        ?string $intro = null,
        array $stats = [],
        bool $pageHeading = false,
        ?string $actionsHtml = null,
        ?array $slides = null,
    ): string {
        if ($slides === null) {
            $pageSlide = [
                'eyebrow' => 'FORWEXT · TOPLULUK',
                'title' => $headline ?? 'Topluluk alanı',
                'intro' => $intro ?? 'Forwext topluluğundaki içerikleri keşfet ve paylaş.',
                'stats' => $stats,
            ];
            $slides = [
                $pageSlide,
                [
                    'eyebrow' => 'KEŞFET · TAKİP ET · KATIL',
                    'title' => 'Toplulukta yeni fikirler keşfet.',
                    'intro' => 'Forumları incele, güncel tartışmalara katıl ve ilgini çeken içerikleri takip et.',
                    'stats' => $stats,
                ],
                [
                    'eyebrow' => 'PAYLAŞ · YARDIMLAŞ · GELİŞ',
                    'title' => 'Deneyimini paylaş, birlikte ilerle.',
                    'intro' => 'Sorularını sor, bildiklerini aktar ve ortak ilgi alanlarında yeni bağlantılar kur.',
                    'stats' => $stats,
                ],
            ];
        }
        $isCarousel = count($slides) > 1;

        $actions = $actionsHtml ?? '';
        $html = '<section class="forum-home-hero forum-community-hero forum-community-hero--section"'
            . ($isCarousel ? ' data-home-hero-carousel aria-label="' . self::e($headline ?? 'Forwext topluluğu tanıtımı') . '" aria-roledescription="carousel">' : ' aria-label="' . self::e($headline ?? 'Forwext topluluk alanı') . '">')
            . '<div class="forum-home-carousel-slides" data-home-carousel-slides aria-live="off">';
        foreach ($slides as $index => $slide) {
            $slideStats = $slide['stats'] ?? $stats;
            $statsHtml = '';
            if ($slideStats !== []) {
                $statsClass = count($slideStats) > 3 ? ' forum-home-hero-stats--four' : '';
                $statsHtml = '<dl class="forum-home-hero-stats' . $statsClass . '" aria-label="Topluluk özeti">';
                foreach (array_slice($slideStats, 0, 4) as $stat) {
                    $value = is_int($stat['value']) ? number_format($stat['value'], 0, ',', '.') : $stat['value'];
                    $statsHtml .= '<div><dt>' . self::e($stat['label']) . '</dt><dd>' . self::e((string) $value) . '</dd></div>';
                }
                $statsHtml .= '</dl>';
            } elseif ($isCarousel) {
                $statsHtml = '<aside class="forum-community-hero-panel" aria-label="Forwext topluluğunda keşfet">'
                    . '<span>FORWEXT TOPLULUĞU</span><strong>Bilgi paylaş, yeni fikirler keşfet.</strong>'
                    . '<a href="' . self::e($basePath->prepend('/members')) . '">Üyeleri keşfet <span aria-hidden="true">→</span></a>'
                    . '</aside>';
            }
            $slideTitle = $slide['title'];
            $html .= '<article class="forum-home-carousel-slide"'
                . ($isCarousel ? ' data-home-carousel-slide role="group" aria-roledescription="slide" aria-label="' . ($index + 1) . ' / ' . count($slides) . '"' : '')
                . ($index === 0 ? '' : ' hidden') . '><div class="forum-home-hero-copy">'
                . '<p class="forum-home-eyebrow">' . self::e($slide['eyebrow']) . '</p>';
            if ($pageHeading) {
                $headingTag = $index === 0 ? 'h1' : 'h2';
                $html .= '<' . $headingTag . ' class="forum-community-hero-title">' . self::e($slideTitle) . '</' . $headingTag . '>';
            } else {
                $html .= '<p class="forum-community-hero-title"' . ($index === 0 ? ' data-page-heading="decorative"' : '') . '>'
                    . self::e($slideTitle) . '</p>';
            }
            $html .= '<p class="forum-home-intro">' . self::e($slide['intro']) . '</p>'
                . '</div>' . $statsHtml . '</article>';
        }
        $html .= '</div>';
        if ($isCarousel) {
            $html .= '<div class="forum-home-carousel-controls" data-home-carousel-controls'
                . ' role="group" aria-label="Tanıtım slaytı kontrolleri" hidden>'
                . '<button type="button" data-home-carousel-previous aria-label="Önceki slayt">‹</button>'
                . '<div class="forum-home-carousel-dots" data-home-carousel-dots role="group" aria-label="Slayt seç"></div>'
                . '<button type="button" data-home-carousel-next aria-label="Sonraki slayt">›</button>'
                . '</div>';
        }
        $html .= '</section>';
        if ($actions !== '') {
            $html .= '<div class="forum-community-page-actions">' . $actions . '</div>';
        }

        return $html;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
