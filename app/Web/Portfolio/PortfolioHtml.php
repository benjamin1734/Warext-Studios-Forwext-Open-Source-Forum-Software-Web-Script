<?php

declare(strict_types=1);

namespace Forwext\App\Web\Portfolio;

use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Portfolio\PortfolioCategory;
use Forwext\Core\Portfolio\PortfolioComment;
use Forwext\Core\Portfolio\PortfolioProject;
use Forwext\Core\Portfolio\PortfolioReactionSummary;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final class PortfolioHtml
{
    /**
     * @param list<PortfolioProject> $projects
     * @param list<PortfolioCategory> $categories
     */
    public static function index(
        array $projects,
        array $categories,
        BasePath $basePath,
        bool $authenticated,
        bool $canCreate,
        ?string $selectedCategory = null,
        bool $featuredOnly = false,
        string $search = '',
        string $sort = 'newest',
        string $view = 'grid',
        int $page = 1,
    ): string {
        $actions = $canCreate
            ? '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/portfolio/manage?new=1'))
                . '">Yeni proje</a>'
            : '';
        $categoryLabels = [];
        foreach ($categories as $category) {
            $categoryLabels[$category->key] = $category->label;
        }

        $visibleProjects = array_values(array_filter(
            $projects,
            static fn (PortfolioProject $project): bool =>
                ($selectedCategory === null || $project->categoryKey === $selectedCategory)
                && (!$featuredOnly || $project->featured)
                && ($search === '' || self::matchesSearch($project, $search)),
        ));

        usort($visibleProjects, static function (PortfolioProject $left, PortfolioProject $right) use ($sort): int {
            return match ($sort) {
                'oldest' => $left->updatedAt <=> $right->updatedAt,
                'title' => strnatcasecmp($left->title, $right->title),
                default => $right->updatedAt <=> $left->updatedAt,
            };
        });

        $total = count($visibleProjects);
        $perPage = 12;
        $pageCount = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pageCount);
        $visibleProjects = array_slice($visibleProjects, ($page - 1) * $perPage, $perPage);

        $tabs = '<nav class="portfolio-filter-tabs" aria-label="Portfolyo kategorileri">';
        $tabs .= self::filterLink(
            $basePath,
            'Tümü',
            null,
            $featuredOnly,
            $selectedCategory === null,
            $search,
            $sort,
            $view,
            '▦',
        );
        foreach ($categories as $category) {
            $icon = match (strtolower($category->key)) {
                'design', 'tasarim', 'tasarım' => '◉',
                'software', 'development', 'yazilim', 'geliştirme' => '</>',
                'content', 'icerik', 'içerik' => '▤',
                'photography', 'photograph', 'fotograf', 'fotoğraf' => '◎',
                'marketing', 'pazarlama' => '▥',
                default => '◇',
            };
            $tabs .= self::filterLink(
                $basePath,
                $category->label,
                $category->key,
                $featuredOnly,
                $selectedCategory === $category->key,
                $search,
                $sort,
                $view,
                $icon,
            );
        }
        $tabs .= '</nav>';

        $featuredHref = self::portfolioQueryPath($basePath, $selectedCategory, !$featuredOnly, $search, $sort, $view, 1);
        $searchForm = '<form class="portfolio-search" method="get" action="' . self::e($basePath->prepend('/portfolio')) . '">'
            . '<label class="sr-only" for="portfolio-query">Proje adı, açıklama veya etiket ara</label>'
            . '<span class="portfolio-search-icon" aria-hidden="true">⌕</span><input id="portfolio-query" type="search" name="q" maxlength="100" value="' . self::e($search)
            . '" placeholder="Proje, açıklama veya etiket ara...">'
            . ($selectedCategory === null ? '' : '<input type="hidden" name="category" value="' . self::e($selectedCategory) . '">')
            . ($sort === 'newest' ? '' : '<input type="hidden" name="sort" value="' . self::e($sort) . '">')
            . ($view === 'grid' ? '' : '<input type="hidden" name="view" value="' . self::e($view) . '">')
            . ($featuredOnly ? '<input type="hidden" name="featured" value="1">' : '')
            . '<button class="fx-btn fx-btn--primary" type="submit">Ara</button></form>';
        $featuredToggle = '<a class="fx-btn portfolio-featured-toggle' . ($featuredOnly ? ' is-active' : '') . '" href="'
            . self::e($featuredHref) . '">' . ($featuredOnly ? '✦ Öne çıkanlar açık · Tümünü gör' : '✦ Öne çıkanlar')
            . '</a>';
        $heroActions = '<div class="forum-home-hero-actions"><a class="fx-btn" href="#portfolio-projects">Portfolyoları keşfet <span aria-hidden="true">→</span></a>'
            . ($actions === '' ? '' : $actions) . '</div>';
        $hero = ForumCommunityHeroHtml::render(
            $basePath,
            'Portfolyolar',
            'Topluluğumuzun yetenekli üyelerinin projelerini keşfedin, ilham alın ve yeni iş birlikleri için bağlantı kurun.',
            [
                ['label' => 'Eşleşen proje', 'value' => $total],
                ['label' => 'Kategori', 'value' => count($categories)],
                ['label' => 'Sayfa', 'value' => $page],
            ],
            true,
            $heroActions,
            [
                ['eyebrow' => 'PORTFOLYOLAR · KEŞFET', 'title' => 'Portfolyolar', 'intro' => 'Topluluğumuzun yetenekli üyelerinin projelerini keşfedin, ilham alın ve yeni iş birlikleri için bağlantı kurun.', 'stats' => [
                    ['label' => 'Eşleşen proje', 'value' => $total], ['label' => 'Kategori', 'value' => count($categories)], ['label' => 'Sayfa', 'value' => $page],
                ]],
                ['eyebrow' => 'İLHAM AL · FİKİR GELİŞTİR', 'title' => 'Yeni projelerden ilham al.', 'intro' => 'Farklı alanlarda üretilen çalışmaları incele ve beğendiğin projelerin sahipleriyle tanış.', 'stats' => [
                    ['label' => 'Yayımlanmış proje', 'value' => count($projects)], ['label' => 'İlgi alanı', 'value' => count($categories)], ['label' => 'Öne çıkan', 'value' => count(array_filter($projects, static fn (PortfolioProject $project): bool => $project->featured))],
                ]],
                ['eyebrow' => 'PAYLAŞ · GÖRÜNÜR OL · GELİŞ', 'title' => 'Çalışmalarını toplulukla paylaş.', 'intro' => 'Projelerini sergile, geri bildirim al ve yeni iş birliklerine kapı aç.', 'stats' => [
                    ['label' => 'Toplam proje', 'value' => count($projects)], ['label' => 'Kategori', 'value' => count($categories)], ['label' => 'Sayfa', 'value' => $page],
                ]],
            ],
        );
        $body = '<section class="portfolio-index discovery-page">' . $hero
            . '<nav class="forum-discovery-breadcrumbs" aria-label="İçerik yolu"><a href="' . self::e($basePath->prepend('/'))
            . '">Ana Sayfa</a><span aria-hidden="true">›</span><span aria-current="page">Portfolyo</span></nav>' . $searchForm
            . '<div class="portfolio-hero-bottom portfolio-index-filters">' . $tabs . $featuredToggle . '</div>'
            . '<div class="portfolio-browse-toolbar"><strong>' . $total . ' portfolyo bulundu</strong>'
            . '<form method="get" action="' . self::e($basePath->prepend('/portfolio')) . '" class="portfolio-view-controls">'
            . ($search === '' ? '' : '<input type="hidden" name="q" value="' . self::e($search) . '">')
            . ($selectedCategory === null ? '' : '<input type="hidden" name="category" value="' . self::e($selectedCategory) . '">')
            . ($featuredOnly ? '<input type="hidden" name="featured" value="1">' : '')
            . '<label><span class="sr-only">Sıralama</span><select name="sort">'
            . self::option('newest', 'En Yeniler', $sort) . self::option('oldest', 'En Eskiler', $sort)
            . self::option('title', 'Başlığa göre', $sort) . '</select></label>'
            . '<button class="portfolio-view-button' . ($view === 'grid' ? ' is-active' : '') . '" type="submit" name="view" value="grid" aria-label="Izgara görünümü" aria-pressed="' . ($view === 'grid' ? 'true' : 'false') . '">▦</button>'
            . '<button class="portfolio-view-button' . ($view === 'list' ? ' is-active' : '') . '" type="submit" name="view" value="list" aria-label="Liste görünümü" aria-pressed="' . ($view === 'list' ? 'true' : 'false') . '">☷</button>'
            . '<button class="portfolio-view-submit" type="submit" name="view" value="' . self::e($view) . '">Sırala</button></form></div>';

        if ($visibleProjects === []) {
            $body .= '<section id="portfolio-projects" class="surface-panel portfolio-index-panel"><div class="surface-empty">'
                . '<strong>Bu filtrede yayımlanmış proje yok.</strong>'
                . '<span>Kategori veya öne çıkan filtresini değiştirerek diğer çalışmaları görüntüleyebilirsin.</span>'
                . ($search === '' ? '' : '<a class="fx-btn" href="' . self::e(self::portfolioQueryPath(
                    $basePath,
                    $selectedCategory,
                    $featuredOnly,
                    '',
                    $sort,
                    $view,
                    1,
                )) . '">Aramayı temizle</a>')
                . '</div></section>';
        } else {
            $body .= '<section id="portfolio-projects" class="surface-panel portfolio-index-panel"><div class="portfolio-grid">';
            foreach ($visibleProjects as $project) {
                $body .= self::projectCard(
                    $project,
                    $categoryLabels[$project->categoryKey] ?? $project->categoryKey,
                    $basePath,
                    $view,
                );
            }
            $body .= '</div></section>';
        }
        if ($pageCount > 1) {
            $body .= '<nav class="portfolio-pagination" aria-label="Portfolyo sayfaları">';
            if ($page > 1) {
                $body .= '<a class="portfolio-page-step" href="' . self::e(self::portfolioQueryPath(
                    $basePath, $selectedCategory, $featuredOnly, $search, $sort, $view, $page - 1,
                )) . '" aria-label="Önceki sayfa">‹</a>';
            }
            for ($number = 1; $number <= $pageCount; $number++) {
                $href = self::portfolioQueryPath($basePath, $selectedCategory, $featuredOnly, $search, $sort, $view, $number);
                $body .= '<a href="' . self::e($href) . '"'
                    . ($number === $page ? ' aria-current="page"' : '') . '>' . $number . '</a>';
            }
            if ($page < $pageCount) {
                $body .= '<a class="portfolio-page-step" href="' . self::e(self::portfolioQueryPath(
                    $basePath, $selectedCategory, $featuredOnly, $search, $sort, $view, $page + 1,
                )) . '" aria-label="Sonraki sayfa">›</a>';
            }
            $body .= '</nav>';
        }
        $body .= '</section>';

        return ProfileHtml::page('Portfolyo', $body, $basePath, breadcrumbs:new BreadcrumbTrail([]), authenticated:$authenticated);
    }

    /**
     * @param list<PortfolioComment> $comments
     */
    public static function project(
        PortfolioProject $project,
        string $ownerName,
        array $relatedProjects,
        array $comments,
        PortfolioReactionSummary $reactions,
        BasePath $basePath,
        bool $authenticated,
        ?string $csrfToken,
        bool $canManage,
        ?string $notice = null,
    ): string {
        $manage = $canManage
            ? '<a class="fx-btn" href="' . self::e($basePath->prepend(
                '/portfolio/manage?project=' . rawurlencode($project->projectId->value()),
            )) . '">Projeyi düzenle</a>'
            : '';

        $ownerUrl = $basePath->prepend('/members/' . rawurlencode($ownerName));
        $categoryLabel = self::categoryLabel($project->categoryKey);
        $stateLabel = self::stateLabel($project->state->value);
        $body = '<article class="portfolio-project discovery-page"><nav class="portfolio-project-breadcrumbs" aria-label="İçerik yolu">'
            . '<a href="' . self::e($basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . self::e($basePath->prepend('/portfolio')) . '">Portfolyolar</a><span aria-hidden="true">›</span>'
            . '<span>' . self::e($categoryLabel) . '</span></nav>';

        if ($notice !== null) {
            $body .= '<div class="notification-settings-notice" role="status">' . self::e($notice) . '</div>';
        }

        $body .= '<div class="portfolio-project-layout"><div class="portfolio-project-primary">';
        if ($project->media !== []) {
            $first = $project->media[0];
            $body .= '<section class="portfolio-project-gallery" aria-label="Proje görselleri">'
                . '<div class="portfolio-project-gallery-main"><img decoding="async" referrerpolicy="no-referrer" src="'
                . self::e($basePath->prepend($first->path)) . '" alt="'
                . self::e($first->alt !== '' ? $first->alt : $project->title) . '"></div>';
            if (count($project->media) > 1) {
                $body .= '<div class="portfolio-project-gallery-strip" aria-label="Diğer proje görselleri">';
                foreach (array_slice($project->media, 1) as $index => $media) {
                    $body .= '<a href="' . self::e($basePath->prepend($media->path))
                        . '" target="_blank" rel="noopener" aria-label="Proje görselini yeni sekmede aç">'
                        . '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="'
                        . self::e($basePath->prepend($media->path)) . '" alt="'
                        . self::e($media->alt !== '' ? $media->alt : $project->title . ' - görsel ' . ($index + 2)) . '"></a>';
                }
                $body .= '</div>';
            }
            $body .= '</section>';
        } else {
            $body .= '<div class="portfolio-project-no-media"><span aria-hidden="true">▧</span><p>Bu proje için henüz görsel eklenmedi.</p></div>';
        }

        $body .= '<header class="portfolio-project-titlebar"><div><span class="forum-eyebrow">'
            . self::e($categoryLabel) . ($project->featured ? ' · ÖNE ÇIKAN' : '')
            . '</span><h1>' . self::e($project->title) . '</h1>'
            . ($project->summary === '' ? '' : '<p>' . self::e($project->summary) . '</p>')
            . '<a class="portfolio-project-owner-inline" href="' . self::e($ownerUrl) . '">'
            . self::memberAvatar($ownerName, $basePath, 'portfolio-owner-avatar')
            . '<span><strong>' . self::e($ownerName) . '</strong><small>Proje sahibi · '
            . self::e($project->createdAt->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('d.m.Y'))
            . ' tarihinde paylaşıldı</small></span></a></div><div class="portfolio-project-title-actions">'
            . $manage . '</div></header>';

        $body .= '<div class="portfolio-project-main-grid"><section class="surface-panel portfolio-project-content">'
            . '<header class="portfolio-project-content-head"><div><h2>Proje hakkında</h2>'
            . '<p>' . count($project->media) . ' görsel · ' . count($project->tags) . ' etiket</p></div>'
            . '<span>' . self::e($stateLabel) . '</span></header>'
            . '<div class="about">' . nl2br(self::e($project->description), false) . '</div>';
        if ($project->tags !== []) {
            $body .= '<div class="portfolio-project-tags">';
            foreach ($project->tags as $tag) {
                $body .= '<span>#' . self::e($tag) . '</span>';
            }
            $body .= '</div>';
        }
        $body .= '<div class="portfolio-project-meta"><span>Durum · ' . self::e($stateLabel) . '</span>'
            . '<span>Güncellendi · ' . self::e($project->updatedAt->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('d.m.Y H:i')) . '</span></div></section>';

        $body .= '<section class="surface-panel portfolio-engagement"><header><div><h2>Tepkiler</h2>'
            . '<p>' . $reactions->total . ' tepki · skor ' . $reactions->score . '</p></div></header>';
        if ($reactions->counts !== []) {
            $body .= '<div class="portfolio-reaction-summary">';
            foreach ($reactions->counts as $key => $count) {
                $body .= '<span><strong>' . (int) $count . '</strong>' . self::e(self::reactionLabel((string) $key)) . '</span>';
            }
            $body .= '</div>';
        }
        if ($authenticated && $csrfToken !== null) {
            $action = self::e($basePath->prepend('/portfolio/' . rawurlencode($project->projectId->value())));
            $body .= '<div class="portfolio-reaction-actions"><form method="post" action="' . $action . '">'
                . self::csrf($csrfToken)
                . '<input type="hidden" name="action" value="react">'
                . '<label><span>Tepki</span><select name="reaction">'
                . '<option value="like">Beğen</option><option value="love">Sevgi</option>'
                . '<option value="haha">Haha</option><option value="wow">Vay canına</option>'
                . '<option value="sad">Üzüldüm</option><option value="angry">Kızdım</option></select></label>'
                . '<button class="fx-btn fx-btn--primary" type="submit">Tepki ver</button></form>'
                . '<form method="post" action="' . $action . '">' . self::csrf($csrfToken)
                . '<input type="hidden" name="action" value="unreact">'
                . '<button class="fx-btn" type="submit">Tepkiyi kaldır</button></form></div>';
        } else {
            $body .= '<p class="muted portfolio-engagement-login">Tepki vermek için oturum aç.</p>';
        }
        $body .= '</section></div>';

        $body .= '<section class="surface-panel portfolio-comments"><header><div><h2>Yorumlar</h2>'
            . '<p>' . count($comments) . ' yorum</p></div></header><div class="portfolio-comment-list">';
        if ($comments === []) {
            $body .= '<div class="surface-empty"><strong>Henüz yorum yok.</strong>'
                . '<span>İlk yorumu topluluktan biri eklediğinde burada görünecek.</span></div>';
        } else {
            foreach ($comments as $comment) {
                $body .= '<article class="portfolio-comment"><div class="about">'
                    . nl2br(self::e($comment->body), false) . '</div><time>'
                    . self::e($comment->createdAt->format('Y-m-d H:i')) . ' UTC</time></article>';
            }
        }
        $body .= '</div>';
        if ($authenticated && $csrfToken !== null) {
            $action = self::e($basePath->prepend('/portfolio/' . rawurlencode($project->projectId->value())));
            $body .= '<form method="post" action="' . $action . '" class="search-form portfolio-comment-form">'
                . self::csrf($csrfToken)
                . '<input type="hidden" name="action" value="comment">'
                . '<label class="search-wide"><span>Yorum</span><textarea name="body" maxlength="10000" rows="5" required></textarea></label>'
                . '<div class="search-actions"><button type="submit">Yorumu gönder</button></div></form>';
        } else {
            $body .= '<p class="muted portfolio-engagement-login">Yorum yapmak için oturum aç.</p>';
        }
        $body .= '</section></div><aside class="portfolio-project-sidebar">'
            . '<section class="surface-panel portfolio-owner-card"><header><h2>Proje sahibi</h2></header>'
            . '<a class="portfolio-owner-profile" href="' . self::e($ownerUrl) . '">'
            . self::memberAvatar($ownerName, $basePath, 'portfolio-owner-avatar')
            . '<span><strong>' . self::e($ownerName) . '</strong><small>Forwext üyesi</small></span></a>'
            . '<a class="fx-btn portfolio-owner-profile-button" href="' . self::e($ownerUrl) . '">Profili görüntüle</a></section>'
            . '<section class="surface-panel portfolio-related"><header><h2>Benzer projeler</h2>'
            . '<a href="' . self::e($basePath->prepend('/portfolio')) . '">Tümünü gör →</a></header>';
        if ($relatedProjects === []) {
            $body .= '<p class="muted">Şimdilik başka yayımlanmış proje yok.</p>';
        } else {
            foreach (array_slice($relatedProjects, 0, 5) as $related) {
                $image = $related->media[0] ?? null;
                $body .= '<a class="portfolio-related-item" href="'
                    . self::e($basePath->prepend('/portfolio/' . rawurlencode($related->projectId->value()))) . '">'
                    . ($image === null ? '<span class="portfolio-related-placeholder" aria-hidden="true">▧</span>'
                        : '<img loading="lazy" decoding="async" src="' . self::e($basePath->prepend($image->path)) . '" alt="">')
                    . '<span><strong>' . self::e($related->title) . '</strong><small>'
                    . self::e($related->summary !== '' ? $related->summary : $related->categoryKey) . '</small></span></a>';
            }
        }
        $body .= '</section></aside></div></article>';

        return ProfileHtml::page($project->title, $body, $basePath, breadcrumbs:new BreadcrumbTrail([]), authenticated:$authenticated);
    }

    /** @param list<PortfolioProject> $projects @param list<PortfolioCategory> $categories @param array<string,PortfolioReactionSummary> $reactionSummaries @param array<string,int> $viewCounts */
    public static function manageIndex(
        array $projects,
        array $categories,
        BasePath $basePath,
        bool $authenticated,
        bool $canCreate,
        bool $canManageAll,
        string $sort = 'recent',
        array $reactionSummaries = [],
        array $viewCounts = [],
    ): string {
        $labels = [];
        foreach ($categories as $category) {
            $labels[$category->key] = $category->label;
        }
        usort($projects, static function (PortfolioProject $a, PortfolioProject $b) use ($sort): int {
            return match ($sort) {
                'title' => strnatcasecmp($a->title, $b->title),
                'status' => [$a->state->value, strtolower($a->title)] <=> [$b->state->value, strtolower($b->title)],
                default => $b->updatedAt <=> $a->updatedAt,
            };
        });

        $counts = ['published' => 0, 'pending' => 0, 'draft' => 0, 'rejected' => 0];
        $totalReactions = 0;
        $totalViews = 0;
        foreach ($projects as $project) {
            $counts[$project->state->value] = ($counts[$project->state->value] ?? 0) + 1;
            $totalReactions += $reactionSummaries[$project->projectId->value()]->total ?? 0;
            $totalViews += $viewCounts[$project->projectId->value()] ?? 0;
        }
        $create = $canCreate
            ? '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/portfolio/manage?new=1')) . '">＋ Proje ekle</a>'
            : '';
        $body = '<section class="portfolio-manager discovery-page"><header class="portfolio-manager-hero">'
            . '<div><span class="forum-eyebrow">PORTFÖY · YÖNETİM</span><h1>Portföy <em>Yöneticisi</em></h1>'
            . '<p>Projelerini düzenle, sıralama görünümünü seç ve yayımlanma durumlarını buradan takip et.</p>'
            . $create . '</div><div class="portfolio-manager-hero-stats" aria-label="Proje özeti">'
            . '<div><strong>' . count($projects) . '</strong><span>Toplam proje</span></div>'
            . '<div><strong>' . number_format($totalViews, 0, ',', '.') . '</strong><span>Görüntülenme</span></div>'
            . '<div><strong>' . $totalReactions . '</strong><span>Toplam tepki</span></div>'
            . '</div></header><nav class="portfolio-project-breadcrumbs" aria-label="İçerik yolu">'
            . '<a href="' . self::e($basePath->prepend('/')) . '">Ana sayfa</a><span aria-hidden="true">›</span>'
            . '<a href="' . self::e($basePath->prepend('/portfolio')) . '">Portfolyo</a><span aria-hidden="true">›</span><span>Projelerim</span></nav>';

        if (($counts['pending'] + $counts['rejected']) > 0) {
            $body .= '<div class="notification-settings-notice" role="status">'
                . $counts['pending'] . ' proje inceleme bekliyor · ' . $counts['rejected'] . ' proje düzenleme bekliyor.</div>';
        }

        $body .= '<div class="portfolio-manager-layout"><section class="surface-panel portfolio-manager-list">'
            . '<header class="portfolio-manager-list-head"><div><h2>' . ($canManageAll ? 'Portfolyo projeleri' : 'Projelerim') . '</h2>'
            . '<p>Proje durumunu incele, ayrıntıları düzenle veya yayımlanmış görünümü aç.</p></div>'
            . '<form method="get" action="' . self::e($basePath->prepend('/portfolio/manage')) . '">'
            . '<label><span class="sr-only">Projeleri sırala</span><select name="sort">'
            . self::option('recent', 'Son güncellenen', $sort) . self::option('title', 'Başlığa göre', $sort)
            . self::option('status', 'Duruma göre', $sort) . '</select></label><button type="submit">Sırala</button></form></header>';

        if ($projects === []) {
            $body .= '<div class="surface-empty"><strong>Henüz portföy projen yok.</strong>'
                . '<span>İlk çalışmanı ekleyerek portföyünü oluşturmaya başlayabilirsin.</span>' . $create . '</div>';
        } else {
            $body .= '<div class="portfolio-manager-table-wrap"><table class="portfolio-manager-table"><thead><tr>'
                . '<th scope="col">Proje</th><th scope="col">Durum</th><th scope="col">Görüntülenme</th><th scope="col">Tepki</th><th scope="col">Güncelleme</th><th scope="col">İşlemler</th>'
                . '</tr></thead><tbody>';
            foreach ($projects as $project) {
                $projectUrl = $basePath->prepend('/portfolio/' . rawurlencode($project->projectId->value()));
                $editUrl = $basePath->prepend('/portfolio/manage?project=' . rawurlencode($project->projectId->value()));
                $media = $project->media[0] ?? null;
                $status = match ($project->state->value) {
                    'published' => ['Herkese açık', 'is-published'],
                    'pending' => ['İncelemede', 'is-pending'],
                    'rejected' => ['Düzenleme gerekli', 'is-rejected'],
                    default => ['Taslak', 'is-draft'],
                };
                $body .= '<tr><td><div class="portfolio-manager-project">'
                    . ($media === null ? '<span class="portfolio-manager-thumb portfolio-related-placeholder" aria-hidden="true">▧</span>'
                        : '<img class="portfolio-manager-thumb" loading="lazy" decoding="async" src="' . self::e($basePath->prepend($media->path))
                            . '" alt="' . self::e($media->alt !== '' ? $media->alt : $project->title) . '">')
                    . '<span><a href="' . self::e($projectUrl) . '"><strong>' . self::e($project->title) . '</strong></a>'
                    . '<small>' . self::e($labels[$project->categoryKey] ?? $project->categoryKey) . ' · '
                    . self::e($project->summary !== '' ? $project->summary : $project->slug) . '</small></span></div></td>'
                    . '<td><span class="portfolio-manager-status ' . $status[1] . '">' . $status[0] . '</span></td>'
                    . '<td><span class="portfolio-manager-view-count">' . number_format($viewCounts[$project->projectId->value()] ?? 0, 0, ',', '.') . '</span></td>'
                    . '<td><span class="portfolio-manager-reaction-count" aria-label="' . ($reactionSummaries[$project->projectId->value()]->total ?? 0) . ' tepki">'
                    . ($reactionSummaries[$project->projectId->value()]->total ?? 0) . '</span></td>'
                    . '<td><time datetime="' . self::e($project->updatedAt->format(DATE_ATOM)) . '">'
                    . self::e($project->updatedAt->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('d M Y')) . '</time></td>'
                    . '<td><div class="portfolio-manager-actions"><a class="portfolio-manager-edit" href="' . self::e($editUrl) . '">Düzenle</a>'
                    . '<a class="portfolio-manager-view" href="' . self::e($projectUrl) . '" aria-label="'
                    . self::e($project->title . ' projesini görüntüle') . '">Görüntüle</a></div></td></tr>';
            }
            $body .= '</tbody></table></div>';
        }
        $body .= '</section><aside class="portfolio-manager-aside"><section class="surface-panel portfolio-manager-stats">'
            . '<header><h2>Portföy istatistikleri</h2></header><dl>'
            . '<div><dt>Toplam proje</dt><dd>' . count($projects) . '</dd></div>'
            . '<div><dt>Herkese açık</dt><dd>' . $counts['published'] . '</dd></div>'
            . '<div><dt>Görüntülenme</dt><dd>' . number_format($totalViews, 0, ',', '.') . '</dd></div>'
            . '<div><dt>Toplam tepki</dt><dd>' . $totalReactions . '</dd></div>'
            . '<div><dt>İnceleme bekliyor</dt><dd>' . $counts['pending'] . '</dd></div>'
            . '<div><dt>Taslak</dt><dd>' . $counts['draft'] . '</dd></div>'
            . '<div><dt>Düzenleme gerekli</dt><dd>' . $counts['rejected'] . '</dd></div></dl></section>'
            . '<section class="surface-panel portfolio-manager-tips"><header><h2>İpuçları</h2></header>'
            . '<div><strong>Açıklayıcı içerik yaz</strong><p>Projenin amacını, kullandığın araçları ve süreci özetle.</p></div>'
            . '<div><strong>Görsel ekle</strong><p>Görseller için kısa ve açıklayıcı alternatif metin kullan.</p></div>'
            . '<div><strong>Yayını takip et</strong><p>İnceleme durumu ve son güncelleme bilgisi listede görünür.</p></div></section>'
            . '<a class="portfolio-manager-public-link" href="' . self::e($basePath->prepend('/portfolio')) . '">Portfolyoyu görüntüle →</a>'
            . '</aside></div><section class="portfolio-manager-quick"><h2>Hızlı eylemler</h2><div>'
            . ($canCreate ? '<a href="' . self::e($basePath->prepend('/portfolio/manage?new=1'))
                . '"><span aria-hidden="true">＋</span><strong>Yeni proje ekle</strong><small>Portföyüne yeni bir iş ekle</small><b aria-hidden="true">›</b></a>' : '')
            . '<a href="' . self::e($basePath->prepend('/portfolio/manage?sort=status'))
            . '"><span aria-hidden="true">↕</span><strong>Durumları incele</strong><small>Taslakları ve incelemeleri gör</small><b aria-hidden="true">›</b></a>'
            . '<a href="' . self::e($basePath->prepend('/portfolio'))
            . '"><span aria-hidden="true">◎</span><strong>Portföyü görüntüle</strong><small>Yayımlanmış projelere göz at</small><b aria-hidden="true">›</b></a>'
            . '</div></section></section>';

        return ProfileHtml::page('Portföy yöneticisi', $body, $basePath, breadcrumbs:new BreadcrumbTrail([]), authenticated:$authenticated);
    }

    /**
     * @param list<PortfolioCategory> $categories
     */
    public static function manage(
        array $categories,
        ?PortfolioProject $project,
        BasePath $basePath,
        string $csrfToken,
        bool $canManageAll,
        bool $updated,
        ?string $error = null,
    ): string {
        $action = self::e($basePath->prepend('/portfolio/manage'));
        $notice = $updated
            ? '<div class="notification-settings-notice" role="status">Portfolyo projesi güncellendi.</div>'
            : '';
        if ($error !== null) {
            $notice .= '<div class="auth-entry-error" role="alert">' . self::e($error) . '</div>';
        }

        $categoryOptions = '';
        foreach ($categories as $category) {
            $selected = $project?->categoryKey === $category->key ? ' selected' : '';
            $categoryOptions .= '<option value="' . self::e($category->key) . '"' . $selected . '>'
                . self::e($category->label) . '</option>';
        }

        $tagValue = $project === null ? '' : implode(', ', $project->tags);
        $stateLabel = $project?->state->value ?? 'new';
        $mediaCount = count($project?->media ?? []);
        $tagCount = count($project?->tags ?? []);

        $body = '<section class="module-manage-page discovery-page"><header class="surface-head module-manage-head"><div>'
            . '<span class="forum-eyebrow">PORTFOLYO YÖNETİMİ</span><h1>'
            . ($project === null ? 'Yeni proje' : 'Projeyi düzenle') . '</h1>'
            . '<p>Proje içeriği ortak yazım ve moderasyon hattından geçirilir.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/portfolio/manage')) . '">Projelerime dön</a></header>'
            . $notice
            . '<div class="portfolio-manage-grid"><section class="surface-panel module-manage-panel"><form method="post" action="' . $action . '" class="search-form">'
            . self::csrf($csrfToken)
            . '<input type="hidden" name="action" value="project_save">'
            . '<input type="hidden" name="project_id" value="' . self::e($project?->projectId->value() ?? '') . '">'
            . '<label><span>Kategori</span><select name="category" required>' . $categoryOptions . '</select></label>'
            . '<label><span>Slug</span><input name="slug" maxlength="160" required value="' . self::e($project?->slug ?? '') . '"></label>'
            . '<label class="search-wide"><span>Başlık</span><input name="title" maxlength="180" required value="' . self::e($project?->title ?? '') . '"></label>'
            . '<label class="search-wide"><span>Kısa özet</span><textarea name="summary" maxlength="500" rows="3">'
            . self::e($project?->summary ?? '') . '</textarea></label>'
            . '<label class="search-wide"><span>Açıklama</span><textarea name="description" maxlength="100000" rows="14" required>'
            . self::e($project?->description ?? '') . '</textarea></label>'
            . '<label class="search-wide"><span>Etiketler</span><input name="tags" maxlength="2200" value="' . self::e($tagValue)
            . '" placeholder="php, forum, açık-kaynak"></label>'
            . '<label><input type="checkbox" name="publish" value="1"'
            . ($project?->state->value === 'published' || $project?->state->value === 'pending' ? ' checked' : '')
            . '> Yayımla / incelemeye gönder</label>';

        if ($canManageAll) {
            $body .= '<label><input type="checkbox" name="featured" value="1"'
                . ($project?->featured ? ' checked' : '') . '> Öne çıkar</label>';
        }

        $body .= '<div class="search-actions"><button type="submit">Kaydet</button></div></form></section>'
            . '<aside class="surface-panel portfolio-manage-summary"><div><span class="forum-eyebrow">PROJE DURUMU</span>'
            . '<h2>Yayın özeti</h2></div><dl>'
            . '<div><dt>Durum</dt><dd>' . self::e($stateLabel) . '</dd></div>'
            . '<div><dt>Medya</dt><dd>' . $mediaCount . ' / 12</dd></div>'
            . '<div><dt>Etiket</dt><dd>' . $tagCount . ' / 32</dd></div>'
            . '<div><dt>Yönetim</dt><dd>' . ($canManageAll ? 'Tam yetki' : 'Kendi projesi') . '</dd></div>'
            . '</dl><p>Yayınlama isteği içerik ve moderasyon hattından geçirilir; gerekiyorsa incelemeye alınır.</p></aside></div>';

        if ($project !== null) {
            $mediaAction = self::e($basePath->prepend(
                '/portfolio/' . rawurlencode($project->projectId->value()) . '/media',
            ));
            $body .= '<section class="surface-panel module-manage-section"><header><h2>Proje medyası</h2></header>'
                . '<p class="muted">Görseller ortak MIME/signature, boyut, piksel ve EXIF güvenlik denetiminden geçirilir. En fazla 12 görsel.</p>';
            if ($project->media !== []) {
                $body .= '<div class="portfolio-media">';
                foreach ($project->media as $media) {
                    $body .= '<figure><img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="'
                        . self::e($basePath->prepend($media->path)) . '" alt="' . self::e($media->alt) . '">';
                    if ($media->mediaId !== null) {
                        $body .= '<form method="post" action="' . $mediaAction . '">'
                            . self::csrf($csrfToken)
                            . '<input type="hidden" name="action" value="delete">'
                            . '<input type="hidden" name="media_id" value="' . self::e($media->mediaId->value()) . '">'
                            . '<button class="fx-btn" type="submit">Görseli kaldır</button></form>';
                    }
                    $body .= '</figure>';
                }
                $body .= '</div>';
            }
            $body .= '<form method="post" action="' . $mediaAction . '" enctype="multipart/form-data" class="search-form">'
                . self::csrf($csrfToken)
                . '<input type="hidden" name="action" value="upload">'
                . '<label class="search-wide"><span>Görsel</span><input type="file" name="file" '
                . 'accept="image/jpeg,image/png,image/gif,image/webp" required></label>'
                . '<label class="search-wide"><span>Alternatif metin</span><input name="alt" maxlength="200" '
                . 'placeholder="Görseli erişilebilir biçimde açıklayın"></label>'
                . '<div class="search-actions"><button class="fx-btn fx-btn--primary" type="submit">Görsel yükle</button></div></form></section>';
        }

        if ($canManageAll) {
            $body .= '<details class="surface-panel module-manage-details"><summary><strong>Kategori yönetimi</strong>'
                . '<span>Portfolyo kategorilerini düzenle.</span></summary>'
                . '<form method="post" action="' . $action . '" class="search-form">'
                . self::csrf($csrfToken)
                . '<input type="hidden" name="action" value="category_save">'
                . '<label><span>Anahtar</span><input name="key" maxlength="64" required></label>'
                . '<label><span>Başlık</span><input name="label" maxlength="120" required></label>'
                . '<label class="search-wide"><span>Açıklama</span><textarea name="category_description" maxlength="500"></textarea></label>'
                . '<label><span>Sıra</span><input type="number" name="sort_order" min="0" max="65535" value="100"></label>'
                . '<label><input type="checkbox" name="active" value="1" checked> Aktif</label>'
                . '<div class="search-actions"><button type="submit">Kategoriyi kaydet</button></div></form></details>';
        }
        $body .= '</section>';

        return ProfileHtml::page('Portfolyo Yönetimi', $body, $basePath, authenticated:true);
    }

    private static function projectCard(PortfolioProject $project, string $category, BasePath $basePath, string $view): string
    {
        $href = self::e($basePath->prepend('/portfolio/' . rawurlencode($project->projectId->value())));
        $media = $project->media[0] ?? null;
        $thumb = $media === null
            ? ''
            : '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="'
                . self::e($basePath->prepend($media->path)) . '" alt="' . self::e($media->alt !== '' ? $media->alt : $project->title) . '">';
        $mediaHtml = $thumb === ''
            ? '<a class="portfolio-card-media portfolio-card-media--empty" href="' . $href
                . '" aria-label="' . self::e($project->title) . '"><span aria-hidden="true">◇</span></a>'
            : '<a class="portfolio-card-media" href="' . $href . '">' . $thumb . '</a>';

        $tags = '';
        if ($project->tags !== []) {
            $tags = '<div class="portfolio-card-tags" aria-label="Etiketler">';
            foreach (array_slice($project->tags, 0, 3) as $tag) {
                $tags .= '<span>#' . self::e($tag) . '</span>';
            }
            if (count($project->tags) > 3) {
                $tags .= '<span>+' . (count($project->tags) - 3) . '</span>';
            }
            $tags .= '</div>';
        }

        return '<article class="portfolio-card' . ($view === 'list' ? ' portfolio-card--list' : '') . '">'
            . $mediaHtml . '<div class="portfolio-card-body">'
            . '<div class="portfolio-card-meta"><span>' . self::e($category) . '</span>'
            . ($project->featured ? '<span class="portfolio-card-featured">Öne çıkan</span>' : '') . '</div>'
            . '<h2><a href="' . $href . '">' . self::e($project->title) . '</a></h2>'
            . ($project->summary === '' ? '' : '<p>' . self::e($project->summary) . '</p>')
            . $tags
            . '<footer class="portfolio-card-footer"><span>Güncellendi · '
            . self::e($project->updatedAt->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('d.m.Y')) . '</span><span>'
            . count($project->media) . ' görsel</span></footer>'
            . '</div></article>';
    }

    private static function matchesSearch(PortfolioProject $project, string $search): bool
    {
        $haystack = implode(' ', [$project->title, $project->summary, $project->description, $project->categoryKey, ...$project->tags]);
        return function_exists('mb_stripos') ? mb_stripos($haystack, $search) !== false : stripos($haystack, $search) !== false;
    }

    private static function categoryLabel(string $key): string
    {
        return match (strtolower($key)) {
            'general' => 'Genel',
            'design', 'tasarim', 'tasarım' => 'Tasarım',
            'software', 'development', 'yazilim', 'yazılım', 'geliştirme' => 'Yazılım',
            'content', 'icerik', 'içerik' => 'İçerik',
            'photography', 'photograph', 'fotograf', 'fotoğraf' => 'Fotoğraf',
            'marketing', 'pazarlama' => 'Pazarlama',
            default => function_exists('mb_convert_case')
                ? mb_convert_case(str_replace(['_', '-'], ' ', $key), MB_CASE_TITLE, 'UTF-8')
                : ucfirst(str_replace(['_', '-'], ' ', $key)),
        };
    }

    private static function stateLabel(string $state): string
    {
        return match ($state) {
            'published' => 'Yayımlandı',
            'pending' => 'İncelemede',
            'rejected' => 'Düzenleme gerekli',
            default => 'Taslak',
        };
    }

    private static function reactionLabel(string $reaction): string
    {
        return match (strtolower($reaction)) {
            'like' => 'Beğen',
            'love' => 'Sevgi',
            'haha' => 'Haha',
            'wow' => 'Vay canına',
            'sad' => 'Üzüldüm',
            'angry' => 'Kızdım',
            default => $reaction,
        };
    }

    private static function option(string $value, string $label, string $selected): string
    {
        return '<option value="' . self::e($value) . '"' . ($selected === $value ? ' selected' : '') . '>'
            . self::e($label) . '</option>';
    }

    private static function portfolioQueryPath(
        BasePath $basePath,
        ?string $category,
        bool $featured,
        string $search,
        string $sort,
        string $view,
        int $page,
    ): string {
        $query = array_filter([
            'category' => $category,
            'featured' => $featured ? '1' : null,
            'q' => $search === '' ? null : $search,
            'sort' => $sort === 'newest' ? null : $sort,
            'view' => $view === 'grid' ? null : $view,
            'page' => $page > 1 ? (string) $page : null,
        ], static fn (?string $value): bool => $value !== null);
        $path = $basePath->prepend('/portfolio');
        return $query === [] ? $path : $path . '?' . http_build_query($query);
    }

    private static function filterLink(
        BasePath $basePath,
        string $label,
        ?string $category,
        bool $featuredOnly,
        bool $active,
        string $search,
        string $sort,
        string $view,
        string $icon = '◇',
    ): string {
        $class = $active ? 'portfolio-filter-tab is-active' : 'portfolio-filter-tab';
        $current = $active ? ' aria-current="page"' : '';
        return '<a class="' . $class . '" href="' . self::e(self::portfolioQueryPath($basePath, $category, $featuredOnly, $search, $sort, $view, 1))
            . '"' . $current . '><span aria-hidden="true">' . self::e($icon) . '</span><span>' . self::e($label) . '</span></a>';
    }

    private static function csrf(string $token): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::e($token) . '">';
    }

    private static function memberAvatar(string $username, BasePath $basePath, string $class): string
    {
        $initial = self::e(mb_substr($username, 0, 1, 'UTF-8'));
        $src = self::e(ProfileHtml::memberPath($basePath, $username) . '/avatar');
        return '<span class="' . $class . ' portfolio-owner-avatar-frame" aria-hidden="true">'
            . '<img data-member-avatar-image src="' . $src . '" alt="" loading="lazy" decoding="async">'
            . '<span class="portfolio-owner-avatar-fallback" data-avatar-fallback>' . $initial . '</span></span>';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
