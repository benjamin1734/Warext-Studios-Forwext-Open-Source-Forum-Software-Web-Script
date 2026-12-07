<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\Core\Admin\Dashboard\AdminActionQueueItem;
use Forwext\Core\Admin\Dashboard\AdminDashboardSnapshot;
use Forwext\Core\Admin\Navigation\AdminNavigationItem;
use Forwext\Core\Routing\BasePath;

final class AdminDashboardHtml
{
    public static function page(
        AdminDashboardSnapshot $snapshot,
        BasePath $basePath,
        string $csrf,
    ): string {
        $action = self::escape($basePath->prepend('/admin'));
        $dashboardUrl = self::escape($basePath->prepend('/admin'));
        $favoriteKeys = [];
        foreach ($snapshot->favorites as $favorite) {
            $favoriteKeys[$favorite->key] = true;
        }

        $accessibleCount = 0;
        foreach ($snapshot->sections as $items) {
            $accessibleCount += count($items);
        }
        $quickAccess = self::quickAccessSection($snapshot->sections, $action, $csrf, $snapshot->search);
        $queueTotal = 0;
        foreach ($snapshot->actionQueues as $queue) {
            $queueTotal += $queue->count;
        }

        $searchResults = '';
        if ($snapshot->search !== '') {
            $searchResults = '<section class="acp-panel acp-search-results"><div class="acp-heading"><div><h2>Arama sonuçları</h2>'
                . '<p class="acp-muted">Yalnız erişim yetkin olan yönetim alanları gösterilir.</p></div>'
                . '<div class="acp-heading-actions"><span class="acp-count">' . count($snapshot->searchResults) . '</span>'
                . '<a class="acp-button" href="' . $dashboardUrl . '">Aramayı temizle</a></div></div>';
            if ($snapshot->searchResults === []) {
                $searchResults .= '<p class="acp-empty">“' . self::escape($snapshot->search)
                    . '” için erişilebilir bir yönetim alanı bulunamadı.</p>';
            } else {
                $searchResults .= '<div class="acp-directory">';
                foreach ($snapshot->searchResults as $item) {
                    $searchResults .= self::navigationRow(
                        $item,
                        isset($favoriteKeys[$item->key]),
                        $action,
                        $csrf,
                        $snapshot->search,
                    );
                }
                $searchResults .= '</div>';
            }
            $searchResults .= '</section>';
        }

        $queues = '<section class="acp-panel acp-queue-panel"><div class="acp-heading"><div><h2>İşlem gerekenler</h2>'
            . '<p class="acp-muted">Yalnız görüntüleme iznin olan kuyruklar listelenir.</p></div>'
            . '<span class="acp-count">' . $queueTotal . '</span></div>';
        if ($snapshot->actionQueues === []) {
            $queues .= '<p class="acp-empty">Bu hesap için erişilebilir işlem kuyruğu bulunmuyor.</p>';
        } else {
            $queues .= '<div class="acp-queue-strip">';
            foreach ($snapshot->actionQueues as $queue) {
                $queues .= self::queueRow($queue, $action, $csrf);
            }
            $queues .= '</div>';
        }
        $queues .= '</section>';

        $favorites = self::collectionSection(
            'Favoriler',
            'Sık kullandığın yönetim alanları. Erişim kaybedilen alanlar otomatik olarak görünmez.',
            $snapshot->favorites,
            $favoriteKeys,
            $action,
            $csrf,
            $snapshot->search,
        );
        $recent = self::collectionSection(
            'Son kullanılanlar',
            'Yalnız POST + CSRF ile gerçekten açtığın yönetim alanlarının son listesi.',
            $snapshot->recent,
            $favoriteKeys,
            $action,
            $csrf,
            $snapshot->search,
        );

        $sections = '<section class="acp-module-directory" aria-labelledby="acp-module-directory-title">'
            . '<header class="acp-heading"><div><h2 id="acp-module-directory-title">Yönetim alanları</h2>'
            . '<p class="acp-muted">Kategoriye göre göz at. Yalnız erişim iznin olan sayfalar listelenir.</p></div>'
            . '<span class="acp-count">' . $accessibleCount . '</span></header>';
        foreach ($snapshot->sections as $sectionKey => $items) {
            $sectionId = 'acp-section-' . self::escape($sectionKey);
            $sectionLabel = $snapshot->sectionLabel($sectionKey);
            $sections .= '<details class="acp-panel acp-directory-section" id="' . $sectionId . '">'
                . '<summary class="acp-section-summary"><span><strong>' . self::escape($sectionLabel) . '</strong>'
                . '<small>Bu kategoride erişim iznin olan yönetim sayfaları</small></span>'
                . '<span class="acp-section-count">' . count($items) . ' araç <i aria-hidden="true">⌄</i></span></summary>'
                . '<div class="acp-directory">';
            foreach ($items as $item) {
                $sections .= self::navigationRow(
                    $item,
                    isset($favoriteKeys[$item->key]),
                    $action,
                    $csrf,
                    $snapshot->search,
                );
            }
            $sections .= '</div></details>';
        }
        $sections .= '</section>';

        return '<section class="acp-dashboard acp-dashboard--dense">'
            . '<header class="acp-hero"><div><span class="acp-eyebrow">FORWEXT · YÖNETİM</span>'
            . '<h1>Yönetim Merkezi</h1><p class="acp-muted">Topluluğu, üyeleri ve site işleyişini tek bir düzenli çalışma alanından yönet.</p>'
            . '<div class="acp-hero-context" aria-label="Yönetim kapsamı"><span>Yetkili olduğun araçlar</span>'
            . '<span aria-hidden="true">·</span><span>' . $accessibleCount . ' yönetim alanı</span>'
            . '<span aria-hidden="true">·</span><span>' . count($snapshot->sections) . ' çalışma grubu</span></div></div>'
            . '<form class="acp-search" method="get" action="' . $action . '">'
            . '<label class="sr-only" for="acp-search">Yönetim alanlarında ara</label>'
            . '<input id="acp-search" name="q" maxlength="80" value="' . self::escape($snapshot->search)
            . '" placeholder="Kullanıcı, tema, ödeme, destek…">'
            . '<button type="submit">Ara</button></form></header>'
            . '<div class="acp-dashboard-workspace acp-dashboard-workspace--single">'
            . '<div class="acp-dashboard-workspace-main">'
            . $searchResults
            . $quickAccess
            . $queues
            . $favorites
            . $recent
            . $sections
            . '</div></div>'
            . '</section>';
    }

    /** @param array<string, list<AdminNavigationItem>> $sections */
    private static function quickAccessSection(array $sections, string $action, string $csrf, string $search): string
    {
        if ($search !== '') {
            return '';
        }

        $priority = [
            'admin.users',
            'admin.access',
            'admin.forums',
            'admin.moderation',
            'admin.support',
        ];
        $quickLabels = [
            'admin.users' => 'Üye hesapları',
            'admin.access' => 'Rol ve izinler',
            'admin.forums' => 'Forum yapısı',
            'admin.moderation' => 'Moderasyon özeti',
            'admin.support' => 'Destek kuyruğu',
        ];
        $visible = [];
        foreach ($sections as $items) {
            foreach ($items as $item) {
                $visible[$item->key] = $item;
            }
        }

        $html = '';
        foreach ($priority as $key) {
            if (!isset($visible[$key])) {
                continue;
            }
            $item = $visible[$key];
            $html .= '<article class="acp-quick-access-item"><div class="acp-quick-access-copy">'
                . '<span>' . self::escape($item->section->label()) . '</span>'
                . '<h2>' . self::escape($quickLabels[$key] ?? $item->label) . '</h2>'
                . '<p>' . self::escape($item->description) . '</p></div>'
                . self::postButton($action, $csrf, 'open', $item->key, 'Aç', 'acp-button primary')
                . '</article>';
        }

        if ($html === '') {
            return '';
        }

        return '<section class="acp-quick-access" aria-labelledby="acp-quick-access-title">'
            . '<header><h2 id="acp-quick-access-title">Hızlı erişim</h2>'
            . '<p>En sık kullanılan yönetim alanları. Yalnız yetkin olan bağlantılar gösterilir.</p></header>'
            . '<div class="acp-quick-access-grid">' . $html . '</div></section>';
    }

    /**
     * @param list<AdminNavigationItem> $items
     * @param array<string,bool> $favoriteKeys
     */
    private static function collectionSection(
        string $title,
        string $description,
        array $items,
        array $favoriteKeys,
        string $action,
        string $csrf,
        string $search,
    ): string {
        if ($items === []) {
            return '';
        }

        $html = '<section class="acp-panel acp-collection"><div class="acp-heading"><div><h2>'
            . self::escape($title) . '</h2><p class="acp-muted">' . self::escape($description)
            . '</p></div><span class="acp-count">' . count($items) . '</span></div><div class="acp-directory">';
        foreach ($items as $item) {
            $html .= self::navigationRow(
                $item,
                isset($favoriteKeys[$item->key]),
                $action,
                $csrf,
                $search,
            );
        }

        return $html . '</div></section>';
    }

    private static function navigationRow(
        AdminNavigationItem $item,
        bool $favorite,
        string $action,
        string $csrf,
        string $search,
    ): string {
        return '<article class="acp-directory-row"><div class="acp-directory-main"><div class="acp-directory-kicker">'
            . '<span>' . self::escape($item->section->label()) . '</span><code>' . self::escape($item->path) . '</code></div>'
            . '<h3>' . self::escape($item->label) . '</h3><p>' . self::escape($item->description) . '</p></div>'
            . '<div class="acp-directory-actions">'
            . self::postButton($action, $csrf, 'open', $item->key, 'Aç', 'acp-button primary')
            . self::postButton(
                $action,
                $csrf,
                'toggle_favorite',
                $item->key,
                $favorite ? 'Favoriden çıkar' : 'Favoriye ekle',
                'acp-button favorite',
                $search,
                $favorite,
            )
            . '</div></article>';
    }

    private static function queueRow(
        AdminActionQueueItem $queue,
        string $action,
        string $csrf,
    ): string {
        return '<article class="acp-queue-row"><div class="acp-queue-number">' . $queue->count . '</div>'
            . '<div class="acp-queue-copy"><h3>' . self::escape($queue->label) . '</h3><p>'
            . self::escape($queue->description) . '</p></div>'
            . '<div class="acp-queue-action">'
            . self::postButton($action, $csrf, 'open', $queue->navigationKey, 'Aç', 'acp-button primary')
            . '</div></article>';
    }

    private static function overviewStat(string $label, int $value, string $description): string
    {
        return '<article class="acp-overview-stat"><span>' . self::escape($label) . '</span><strong>'
            . $value . '</strong><small>' . self::escape($description) . '</small></article>';
    }

    private static function postButton(
        string $action,
        string $csrf,
        string $operation,
        string $navigationKey,
        string $label,
        string $class,
        string $search = '',
        ?bool $pressed = null,
    ): string {
        return '<form method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::escape($csrf) . '">'
            . '<input type="hidden" name="action" value="' . self::escape($operation) . '">'
            . '<input type="hidden" name="navigation_key" value="' . self::escape($navigationKey) . '">'
            . ($search !== '' ? '<input type="hidden" name="search" value="' . self::escape($search) . '">' : '')
            . '<button class="' . self::escape($class) . '" type="submit"'
            . ($pressed !== null ? ' aria-pressed="' . ($pressed ? 'true' : 'false') . '"' : '')
            . '>' . self::escape($label) . '</button></form>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
