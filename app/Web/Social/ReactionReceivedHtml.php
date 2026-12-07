<?php

declare(strict_types=1);

namespace Forwext\App\Web\Social;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Social\Interaction\ReactionReceivedEntry;

final class ReactionReceivedHtml
{
    /** @param list<ReactionReceivedEntry> $items */
    public static function page(array $items, int $page, bool $hasMore, BasePath $basePath): string
    {
        $cards = '';
        foreach ($items as $item) {
            $link = $basePath->prepend('/threads/' . rawurlencode($item->threadId->value()))
                . '#post-' . rawurlencode($item->postId->value());
            $cards .= '<article class="bookmark-card reaction-received-card"><div class="bookmark-card-main">'
                . '<span class="forum-eyebrow">REAKSİYON</span><h2>' . self::e($item->reactionLabel)
                . ' · ' . self::e($item->reactorUsername) . '</h2>'
                . '<div class="bookmark-meta"><span>' . self::e($item->threadTitle) . '</span>'
                . '<span>Mesaj #' . self::e((string) $item->postPosition) . '</span>'
                . '<time datetime="' . self::e($item->reactedAtUtc) . '">' . self::e($item->reactedAtUtc) . '</time></div>'
                . '</div><a class="fx-btn" href="' . self::e($link) . '">Mesaja git</a></article>';
        }
        if ($cards === '') {
            $cards = '<div class="surface-empty bookmark-empty"><strong>Henüz alınan reaksiyon yok.</strong>'
                . '<span>Mesajlarına gelen reaksiyonlar burada listelenecek.</span></div>';
        }
        $pager = '<nav class="surface-pagination bookmark-pagination" aria-label="Reaksiyon sayfaları">';
        if ($page > 1) {
            $pager .= '<a class="fx-btn" href="' . self::e($basePath->prepend('/account/reactions?page=' . ($page - 1))) . '">Önceki</a>';
        }
        if ($hasMore) {
            $pager .= '<a class="fx-btn" href="' . self::e($basePath->prepend('/account/reactions?page=' . ($page + 1))) . '">Sonraki</a>';
        }
        $pager .= '</nav>';
        $content = '<section class="bookmark-center discovery-page"><header class="surface-head bookmark-head">'
            . '<div><span class="forum-eyebrow">HESAP</span><h1>Alınan reaksiyonlar</h1>'
            . '<p>Forum mesajlarına gelen reaksiyonları ve ilgili içerikleri takip et.</p></div>'
            . '<a class="fx-btn" href="' . self::e($basePath->prepend('/account')) . '">Hesabıma dön</a></header>'
            . '<section class="surface-panel bookmark-panel"><div class="bookmark-list">' . $cards . '</div>' . $pager . '</section></section>';
        return ProfileHtml::page('Alınan reaksiyonlar', $content, $basePath, authenticated: true);
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
