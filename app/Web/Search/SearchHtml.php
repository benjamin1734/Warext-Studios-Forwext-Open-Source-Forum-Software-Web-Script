<?php

declare(strict_types=1);

namespace Forwext\App\Web\Search;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Search\DiscoveryUx\GlobalDiscoveryRegistry;
use Forwext\Core\Search\SearchHit;

final class SearchHtml
{
    /**
     * @param list<SearchHit> $hits
     * @param array<string,mixed> $query
     * @param list<string> $savedKeys
     */
    public static function page(
        BasePath $basePath,
        string $text,
        array $hits,
        array $query,
        ?string $error,
        array $savedKeys,
        int $page = 1,
        ?GlobalDiscoveryRegistry $discovery = null,
        string $selectedTab = GlobalDiscoveryRegistry::ALL,
        bool $authenticated = false,
        bool $hasMore = false,
    ): string {
        $discovery ??= GlobalDiscoveryRegistry::withCoreDefaults();
        $action = ProfileHtml::escape($basePath->prepend('/search'));
        $shown = count($hits);
        $category = $selectedTab === GlobalDiscoveryRegistry::ALL ? 'Tüm içerikler' : ($discovery->find($selectedTab)?->label ?? 'Tüm içerikler');
        $headline = $text === '' ? 'Toplulukta ara' : '“' . $text . '” için arama sonuçları';
        $summary = $error ?? ($text === ''
            ? 'Forumlarda, üyelerde ve topluluk modüllerinde aradığını bul.'
            : 'Bu sayfada ' . $shown . ' erişilebilir sonuç listeleniyor. Aradığın bilgiye hızlıca ulaş.');

        $hero = \Forwext\App\Web\Forum\ForumCommunityHeroHtml::render(
            $basePath,
            $headline,
            $summary,
            [
                ['label' => 'Bu sayfada', 'value' => $shown],
                ['label' => 'Arama alanı', 'value' => $category],
                ['label' => 'Sayfa', 'value' => $page],
            ],
            true,
            null,
            [
                [
                    'eyebrow' => 'ARAMA · TOPLULUK · BİLGİ',
                    'title' => $headline,
                    'intro' => $summary,
                    'stats' => [
                        ['label' => 'Bu sayfada', 'value' => $shown],
                        ['label' => 'Arama alanı', 'value' => $category],
                        ['label' => 'Sayfa', 'value' => $page],
                    ],
                ],
                [
                    'eyebrow' => 'BUL · FİLTRELE · İNCELE',
                    'title' => 'Aradığın içeriğe kolayca ulaş.',
                    'intro' => $category . ' görünümünde arama yap, ölçütlerini daralt ve ilgili içeriği aç.',
                    'stats' => [
                        ['label' => 'Gösterilen sonuç', 'value' => $shown],
                        ['label' => 'İçerik türü', 'value' => $category],
                        ['label' => 'Geçerli sayfa', 'value' => $page],
                    ],
                ],
                [
                    'eyebrow' => 'KEŞFET · ÖĞREN · KATIL',
                    'title' => 'Toplulukta yeni bağlantılar bul.',
                    'intro' => 'Forumları, üyeleri ve topluluk alanlarını arayarak ilgini çeken paylaşımları keşfet.',
                    'stats' => [
                        ['label' => 'Bu görünümde', 'value' => $shown],
                        ['label' => 'Seçili alan', 'value' => $category],
                        ['label' => 'Sonuç sayfası', 'value' => $page],
                    ],
                ],
            ],
        );

        $content = '<section class="discovery-page search-page">'
            . '<div class="search-layout"><div class="search-main-column">'
            . '<section class="surface-panel search-panel"><form class="search-form" method="get" action="' . $action . '">'
            . '<input type="hidden" name="tab" value="' . ProfileHtml::escape($selectedTab) . '">'
            . self::preservedFilters($query)
            . '<label class="search-wide"><span>Arama</span><input name="q" maxlength="500" required value="'
            . ProfileHtml::escape($text) . '" placeholder="Ne arıyorsunuz?"></label>'
            . '<details class="search-wide"' . (self::hasAdvancedFilters($query) ? ' open' : '') . '><summary>Gelişmiş arama seçenekleri</summary>'
            . '<p class="search-advanced-hint">Tarih ve kayıtlı arama tercihlerini sağdaki filtrelerden ayarlayabilirsin.</p>';

        if ($savedKeys !== [] && $selectedTab === GlobalDiscoveryRegistry::ALL) {
            $currentSaved = is_string($query['saved'] ?? null) ? (string) $query['saved'] : '';
            $content .= '<label><span>Kayıtlı sorgu</span><select name="saved"><option value="">—</option>';
            foreach ($savedKeys as $key) {
                $selected = $currentSaved === $key ? ' selected' : '';
                $content .= '<option value="' . ProfileHtml::escape($key) . '"' . $selected . '>'
                    . ProfileHtml::escape($key) . '</option>';
            }
            $content .= '</select></label>';
        }

        $content .= '</details>'
            . '<div class="search-actions"><button type="submit">Ara</button><a href="' . $action
            . '">Filtreleri temizle</a></div></form></section>'
            . self::tabs($basePath, $query, $discovery, $selectedTab)
            . self::scopeNotice($basePath, $query, $selectedTab);

        if ($error !== null) {
            $content .= '<div class="search-alert" role="alert">' . ProfileHtml::escape($error) . '</div>';
        } elseif ($text !== '') {
            $content .= '<section class="search-results"><div class="search-result-head"><div>'
                . '<h2>Sonuçlar</h2><p>“' . ProfileHtml::escape($text) . '” araması</p></div>'
                . '<span class="muted">Bu sayfada ' . $shown . ' sonuç · Sayfa ' . $page . '</span></div>'
                . self::results($basePath, $hits, $discovery, $selectedTab, $text)
                . self::pagination($basePath, $query, $page, $hasMore)
                . '</section>';
        }

        $content .= '</div>' . self::filters($basePath, $query, $discovery, $selectedTab, $text)
            . '</div></section>';
        $content = $hero . $content;
        return ProfileHtml::page(
            $text === '' ? 'Ara' : $headline,
            $content,
            $basePath,
            authenticated: $authenticated,
        );
    }

    /** @param array<string,mixed> $query */
    private static function tabs(
        BasePath $basePath,
        array $query,
        GlobalDiscoveryRegistry $registry,
        string $selectedTab,
    ): string {
        $tabs = '<nav class="tabs surface-tabs search-tabs" aria-label="İçerik türleri">'
            . self::tabLink($basePath, $query, GlobalDiscoveryRegistry::ALL, 'Tümü', $selectedTab);
        foreach ($registry->categories() as $category) {
            $tabs .= self::tabLink($basePath, $query, $category->key, $category->label, $selectedTab);
        }
        return $tabs . '</nav>';
    }

    /** @param array<string,mixed> $query */
    private static function tabLink(
        BasePath $basePath,
        array $query,
        string $tab,
        string $label,
        string $selectedTab,
    ): string {
        $params = ['tab' => $tab];
        foreach (['q', 'type', 'forum', 'user', 'prefix', 'tag', 'state', 'thread_type', 'after', 'before', 'range'] as $key) {
            if ($key === 'type' && $tab !== $selectedTab) continue;
            if (is_string($query[$key] ?? null) && $query[$key] !== '') {
                $params[$key] = (string) $query[$key];
            }
        }
        $href = $basePath->prepend('/search') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return '<a' . ($tab === $selectedTab ? ' aria-current="page"' : '') . ' href="'
            . ProfileHtml::escape($href) . '">' . ProfileHtml::escape($label) . '</a>';
    }

    /** @param array<string,mixed> $query */
    private static function preservedFilters(array $query, bool $forFilterForm = false): string
    {
        $html = '';
        $keys = $forFilterForm
            ? ['forum', 'user', 'prefix', 'tag', 'state', 'thread_type']
            : ['type', 'forum', 'user', 'prefix', 'tag', 'state', 'thread_type', 'after', 'before', 'range'];
        foreach ($keys as $key) {
            $value = $query[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $html .= '<input type="hidden" name="' . $key . '" value="' . ProfileHtml::escape($value) . '">';
            }
        }
        return $html;
    }

    /** @param array<string,mixed> $query */
    private static function filters(
        BasePath $basePath,
        array $query,
        GlobalDiscoveryRegistry $registry,
        string $selectedTab,
        string $text,
    ): string {
        $action = ProfileHtml::escape($basePath->prepend('/search'));
        $range = is_string($query['range'] ?? null) ? (string) $query['range'] : 'all';
        if (!in_array($range, ['day', 'week', 'month', 'year'], true) && (($query['after'] ?? '') !== '' || ($query['before'] ?? '') !== '')) $range = 'custom';
        $customBounds = in_array($range, ['day', 'week', 'month', 'year'], true) ? false : true;
        $selectedTypes = is_string($query['type'] ?? null)
            ? array_values(array_filter(array_map('trim', explode(',', (string) $query['type']))))
            : [];
        $allowedTypes = $selectedTab === GlobalDiscoveryRegistry::ALL
            ? $registry->allDocumentTypes()
            : ($registry->find($selectedTab)?->documentTypes ?? $registry->allDocumentTypes());

        $html = '<aside class="search-sidebar" aria-label="Arama filtreleri">'
            . '<form class="surface-panel search-filter-panel" method="get" action="' . $action . '">'
            . '<h2>Arama filtreleri</h2><input type="hidden" name="q" value="' . ProfileHtml::escape($text) . '">'
            . '<input type="hidden" name="tab" value="' . ProfileHtml::escape($selectedTab) . '">'
            . self::preservedFilters($query, true);
        $html .= '<fieldset class="search-filter-group"><legend>İçerik türü</legend>';
        $html .= self::filterRadio('type', '', 'Tüm türler', $selectedTypes === [] ? '' : '__none__');
        foreach ($allowedTypes as $type) {
            $html .= self::filterRadio('type', $type, self::typeLabel($type, $registry), $selectedTypes === [$type] ? $type : ($selectedTypes === [] ? '' : '__none__'));
        }
        $html .= '</fieldset><fieldset class="search-filter-group"><legend>Zaman aralığı</legend><p class="search-filter-help">İçeriğin son güncellenme tarihine göre daralt.</p>';
        foreach ([
            'all' => 'Tümü', 'day' => 'Son 24 saat', 'week' => 'Son hafta',
            'month' => 'Son ay', 'year' => 'Son yıl', 'custom' => 'Özel aralık',
        ] as $key => $label) {
            $html .= self::filterRadio('range', $key, $label, $range);
        }
        $html .= '<div class="search-date-bounds"><label><span>Başlangıç tarihi</span><input type="date" name="after" value="'
            . ($customBounds ? self::queryValue($query, 'after') : '') . '"></label><label><span>Bitiş tarihi</span><input type="date" name="before" value="'
            . ($customBounds ? self::queryValue($query, 'before') : '') . '"></label></div>'
            . '<div class="search-filter-actions"><button class="fx-btn fx-btn--primary" type="submit">Filtreleri uygula</button>'
            . '<a class="fx-btn" href="' . self::clearUrl($basePath, $text, $selectedTab) . '">Filtreleri temizle</a></div>'
            . '</fieldset></form>'
            . '<section class="surface-panel search-category-panel"><h2>Kategoriler</h2><nav aria-label="Arama kategorileri">';
        $html .= self::tabLink($basePath, $query, GlobalDiscoveryRegistry::ALL, 'Tüm içerikler', $selectedTab);
        foreach ($registry->categories() as $category) {
            $html .= self::tabLink($basePath, $query, $category->key, $category->label, $selectedTab);
        }
        return $html . '</nav></section></aside>';
    }

    private static function filterRadio(string $name, string $value, string $label, string $selected): string
    {
        $checked = $value === $selected ? ' checked' : '';
        return '<label class="search-filter-option"><input type="radio" name="' . ProfileHtml::escape($name)
            . '" value="' . ProfileHtml::escape($value) . '"' . $checked . '><span>'
            . ProfileHtml::escape($label) . '</span></label>';
    }

    /** @param array<string,mixed> $query */
    private static function queryValue(array $query, string $key): string
    {
        return ProfileHtml::escape(is_string($query[$key] ?? null) ? (string) $query[$key] : '');
    }

    private static function clearUrl(BasePath $basePath, string $text, string $tab): string
    {
        $params = array_filter(['q' => $text, 'tab' => $tab === GlobalDiscoveryRegistry::ALL ? null : $tab]);
        return ProfileHtml::escape($basePath->prepend('/search') . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)));
    }

    /** @param array<string,mixed> $query */
    private static function scopeNotice(BasePath $basePath, array $query, string $selectedTab): string
    {
        $forum = $query['forum'] ?? null;
        if (!is_string($forum) || trim($forum) === '') {
            return '';
        }

        $params = ['tab' => $selectedTab];
        $text = $query['q'] ?? null;
        if (is_string($text) && $text !== '') {
            $params['q'] = $text;
        }
        $href = $basePath->prepend('/search') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return '<div class="search-scope-notice" role="status"><span>Forum filtresi etkin</span>'
            . '<a href="' . ProfileHtml::escape($href) . '">Tüm forumlarda ara</a></div>';
    }

    /** @param list<SearchHit> $hits */
    private static function results(
        BasePath $basePath,
        array $hits,
        GlobalDiscoveryRegistry $registry,
        string $selectedTab,
        string $searchText,
    ): string {
        $hits = self::removeRedundantThreadHits($hits);
        if ($hits === []) {
            return self::emptyResults($basePath, $searchText, $selectedTab);
        }

        if ($selectedTab !== GlobalDiscoveryRegistry::ALL) {
            $category = $registry->find($selectedTab);
            $label = $category?->label ?? 'Sonuçlar';
            $body = '<section class="search-result-group"><h2>' . ProfileHtml::escape($label) . '</h2>';
            foreach ($hits as $hit) {
                $body .= self::hit($basePath, $hit, $registry, $searchText);
            }
            return $body . '</section>';
        }

        /** @var array<string,list<SearchHit>> $groups */
        $groups = [];
        foreach ($hits as $hit) {
            $category = $registry->categoryForType($hit->documentType);
            if ($category !== null) {
                $groups[$category->key][] = $hit;
            }
        }

        $body = '';
        foreach ($registry->categories() as $category) {
            $group = $groups[$category->key] ?? [];
            if ($group === []) continue;
            $body .= '<section class="search-result-group"><h2>' . ProfileHtml::escape($category->label)
                . ' <small class="muted">(' . count($group) . ')</small></h2>';
            foreach ($group as $hit) {
                $body .= self::hit($basePath, $hit, $registry, $searchText);
            }
            $body .= '</section>';
        }

        if ($body !== '') {
            return $body;
        }

        return self::emptyResults($basePath, $searchText, $selectedTab);
    }

    private static function emptyResults(BasePath $basePath, string $searchText, string $selectedTab): string
    {
        $clear = self::clearUrl($basePath, $searchText, $selectedTab);
        $newSearch = ProfileHtml::escape($basePath->prepend('/search'));
        return '<section class="search-no-results" role="status"><span class="search-no-results-icon" aria-hidden="true">⌕</span>'
            . '<h3>Bu aramada sonuç bulunamadı</h3>'
            . '<p>Arama sözcüğünü kısaltmayı, farklı bir terim denemeyi veya sağdaki filtreleri değiştirmeyi deneyin.</p>'
            . '<div><a class="fx-btn" href="' . $clear . '">Filtreleri temizle</a>'
            . '<a class="fx-btn fx-btn--primary" href="' . $newSearch . '">Yeni arama başlat</a></div></section>';
    }

    /** @param list<SearchHit> $hits @return list<SearchHit> */
    private static function removeRedundantThreadHits(array $hits): array
    {
        $threadsWithMatchingPosts = [];
        foreach ($hits as $hit) {
            if ($hit->documentType === 'post' && $hit->relatedThreadId !== null) {
                $threadsWithMatchingPosts[$hit->relatedThreadId] = true;
            }
        }
        if ($threadsWithMatchingPosts === []) {
            return $hits;
        }

        return array_values(array_filter(
            $hits,
            static fn (SearchHit $hit): bool => $hit->documentType !== 'thread'
                || !isset($threadsWithMatchingPosts[$hit->documentId]),
        ));
    }

    private static function hit(
        BasePath $basePath,
        SearchHit $hit,
        GlobalDiscoveryRegistry $registry,
        string $searchText,
    ): string {
        $label = $hit->title ?? ($hit->documentType . ' #' . $hit->documentId);
        $title = self::highlight($label, $searchText);
        $type = ProfileHtml::escape(self::typeLabel($hit->documentType, $registry));
        $heading = $title;
        if ($hit->documentType === 'user' && $hit->title !== null) {
            $href = ProfileHtml::escape($basePath->prepend('/members/' . rawurlencode($hit->title)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        } elseif ($hit->documentType === 'thread') {
            $href = ProfileHtml::escape($basePath->prepend('/threads/' . rawurlencode($hit->documentId)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        } elseif ($hit->documentType === 'post' && $hit->relatedThreadId !== null) {
            $href = ProfileHtml::escape($basePath->prepend('/threads/' . rawurlencode($hit->relatedThreadId))
                . '#post-' . rawurlencode($hit->documentId));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        } elseif ($hit->documentType === 'faq.article') {
            $href = ProfileHtml::escape($basePath->prepend('/faq/articles/' . rawurlencode($hit->documentId)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        }
        elseif ($hit->documentType === 'portfolio.item') {
            $href = ProfileHtml::escape($basePath->prepend('/portfolio/' . rawurlencode($hit->documentId)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        } elseif ($hit->documentType === 'giveaway.item') {
            $href = ProfileHtml::escape($basePath->prepend('/giveaways/' . rawurlencode($hit->documentId)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        } elseif ($hit->documentType === 'marketplace.listing') {
            $href = ProfileHtml::escape($basePath->prepend('/marketplace/listings/' . rawurlencode($hit->documentId)));
            $heading = '<a href="' . $href . '">' . $title . '</a>';
        }
        return '<article class="search-hit"><div class="search-hit-icon" aria-hidden="true">' . self::typeIcon($hit->documentType)
            . '</div><div class="search-hit-content"><div class="search-hit-type">' . $type . '</div><h3>'
            . $heading . '</h3><p class="search-hit-meta">' . $type . ' · ' . ProfileHtml::escape('#' . $hit->documentId)
            . '</p></div><span class="search-hit-arrow" aria-hidden="true">↗</span></article>';
    }

    private static function highlight(string $value, string $needle): string
    {
        if ($needle === '') return ProfileHtml::escape($value);
        $parts = @preg_split('/(' . preg_quote($needle, '/') . ')/iu', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) return ProfileHtml::escape($value);
        $html = '';
        foreach ($parts as $index => $part) {
            $escaped = ProfileHtml::escape($part);
            $html .= $index % 2 === 1 ? '<mark>' . $escaped . '</mark>' : $escaped;
        }
        return $html;
    }

    private static function typeIcon(string $type): string
    {
        return match (true) {
            in_array($type, ['forum', 'thread', 'post'], true) => '▤',
            $type === 'user' => '●',
            str_starts_with($type, 'support.') => '?',
            str_starts_with($type, 'faq.') => 'i',
            str_starts_with($type, 'portfolio.') => '◇',
            str_starts_with($type, 'marketplace.') => '◈',
            default => '✦',
        };
    }

    /** @param array<string,mixed> $query */
    private static function pagination(BasePath $basePath, array $query, int $page, bool $hasMore): string
    {
        if ($page <= 1 && !$hasMore) {
            return '';
        }

        $links = '';
        if ($page > 1) {
            $previous = $query;
            $previous['page'] = $page - 1;
            $href = $basePath->prepend('/search') . '?' . http_build_query($previous, '', '&', PHP_QUERY_RFC3986);
            $links .= '<a class="fx-btn" href="' . ProfileHtml::escape($href) . '">Önceki</a>';
        }
        if ($hasMore) {
            $next = $query;
            $next['page'] = $page + 1;
            $href = $basePath->prepend('/search') . '?' . http_build_query($next, '', '&', PHP_QUERY_RFC3986);
            $links .= '<a class="fx-btn fx-btn--primary" href="' . ProfileHtml::escape($href) . '">Sonraki</a>';
        }

        return '<nav class="surface-pagination search-pagination" aria-label="Arama sonucu sayfaları">'
            . $links . '</nav>';
    }

    private static function typeLabel(string $type, GlobalDiscoveryRegistry $registry): string
    {
        return match ($type) {
            'forum' => 'Forum',
            'thread' => 'Konu',
            'post' => 'Mesaj',
            'user' => 'Üye',
            'support.ticket' => 'Destek Talebi',
            'support.message' => 'Destek Mesajı',
            'faq.article' => 'SSS',
            'portfolio.item' => 'Portfolyo',
            'giveaway.item' => 'Çekiliş',
            'marketplace.listing' => 'Marketplace',
            default => $registry->categoryForType($type)?->label ?? $type,
        };
    }

    /** @param array<string,mixed> $query */
    private static function hasAdvancedFilters(array $query): bool
    {
        foreach (['after', 'before', 'saved'] as $key) {
            if (is_string($query[$key] ?? null) && trim((string) $query[$key]) !== '') {
                return true;
            }
        }
        return in_array($query['range'] ?? null, ['day', 'week', 'month', 'year', 'custom'], true);
    }
}
