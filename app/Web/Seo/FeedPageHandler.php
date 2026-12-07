<?php

declare(strict_types=1);

namespace Forwext\App\Web\Seo;

use Forwext\App\Web\Forum\ForumCommunityHeroHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Seo\Discovery\PublicDiscoveryEntry;
use Forwext\Core\Seo\Discovery\PublicDiscoveryService;
use Forwext\Core\Seo\SeoContext;

final readonly class FeedPageHandler implements RequestHandlerInterface
{
    public function __construct(
        private PublicDiscoveryService $discovery,
        private SeoContext $context,
    ) {
    }

    public function handle(Request $request): Response
    {
        $rss = self::escape($this->context->basePath()->prepend('/feed.rss'));
        $atom = self::escape($this->context->basePath()->prepend('/feed.atom'));
        $help = self::escape($this->context->basePath()->prepend('/help/rss'));
        $entries = $this->discovery->feedEntries(50);
        $rows = '';

        foreach ($entries as $entry) {
            $rows .= self::entry($entry, $this->context);
        }
        if ($rows === '') {
            $rows = '<div class="public-feed-empty"><span aria-hidden="true">↗</span>'
                . '<h2>Akışta henüz içerik yok</h2>'
                . '<p>Yeni herkese açık içerikler paylaşıldığında burada görünecek.</p></div>';
        }

        $description = 'Herkese açık yeni içerikleri oku veya RSS ya da Atom akışını kullandığın uygulamaya ekle.';
        $stats = [
            ['label' => 'Son içerik', 'value' => count($entries)],
            ['label' => 'Akış biçimi', 'value' => 2],
            ['label' => 'Yardım kaynağı', 'value' => 1],
        ];
        $heroActions = '<div class="forum-home-hero-actions public-feed-actions" data-feed-copy-group>'
            . '<button class="fx-btn fx-btn--primary" type="button" data-feed-copy-url="' . $rss . '">RSS bağlantısını kopyala</button>'
            . '<button class="fx-btn" type="button" data-feed-copy-url="' . $atom . '">Atom bağlantısını kopyala</button>'
            . '<span class="public-feed-copy-status" data-feed-copy-status role="status" aria-live="polite"></span>'
            . '</div>';
        $hero = ForumCommunityHeroHtml::render(
            $this->context->basePath(),
            'Topluluk akışı',
            $description,
            $stats,
            true,
            $heroActions,
            [
                ['eyebrow' => 'FORWEXT · TOPLULUK AKIŞI', 'title' => 'Topluluk akışı', 'intro' => $description, 'stats' => $stats],
                ['eyebrow' => 'RSS · ATOM · GÜNCEL İÇERİK', 'title' => 'Yeni paylaşımları takip et.', 'intro' => 'RSS veya Atom adresini kopyala ve tercih ettiğin akış okuyucusuna ekle.', 'stats' => $stats],
                ['eyebrow' => 'KEŞFET · OKU · PAYLAŞ', 'title' => 'Herkese açık içerikler tek akışta.', 'intro' => 'Toplulukta yayımlanan son içerikleri okuyup ilgini çeken sayfalara geç.', 'stats' => $stats],
            ],
        );
        $content = '<section class="public-feed discovery-page">' . $hero
            . '<p class="public-feed-note">Düğmeler RSS veya Atom adresini kopyalar; bu adresi akış okuyucuna ekleyebilirsin. Aşağıdaki liste, içeriklerin okunabilir önizlemesidir. '
            . '<a href="' . $help . '">Akışları nasıl kullanırım?</a></p>'
            . '<section class="surface-panel public-feed-list" aria-label="Son içerikler">'
            . '<header class="public-feed-list-head"><div><h2>Son içerikler</h2>'
            . '<p>Topluluktaki herkese açık paylaşımlar</p></div><span>' . count($entries) . ' içerik</span></header>'
            . $rows . '</section></section>';

        $copyScript = '<script src="' . self::escape($this->context->basePath()->prepend('/assets/feed-copy.js')) . '" defer></script>';
        $html = ProfileHtml::page('Topluluk akışı', $content . $copyScript, $this->context->basePath());

        return Response::html($html)->withHeader('Cache-Control', 'public, max-age=60');
    }

    private static function entry(PublicDiscoveryEntry $entry, SeoContext $context): string
    {
        $url = self::escape($context->absolute($entry->path));
        $date = $entry->updatedAt?->format('d.m.Y H:i');
        $meta = $date !== null ? '<time>' . self::escape($date) . '</time>' : '';

        return '<article class="public-feed-item"><div class="public-feed-item-main"><a href="' . $url . '">'
            . self::escape($entry->title) . '</a>'
            . ($entry->summary !== '' ? '<p>' . self::escape($entry->summary) . '</p>' : '')
            . '</div><div class="public-feed-item-meta"><span>Forwext topluluğu</span>' . $meta . '</div></article>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
