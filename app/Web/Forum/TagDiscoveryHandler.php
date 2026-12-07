<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Discovery\DatabaseForumPublicReader;
use Forwext\Core\Forum\Metadata\TagName;
use Forwext\Core\Forum\Metadata\DatabaseTagSeoContentRepository;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;

final readonly class TagDiscoveryHandler implements RequestHandlerInterface
{
    public function __construct(
        private ForumNodeRepository $nodes,
        private DatabaseForumPublicReader $reader,
        private BasePath $basePath,
        private DatabaseTagSeoContentRepository $tagSeo,
    ) {
    }

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['tag'] ?? null) : null;
        if (!is_string($value)) {
            return $this->notFound();
        }
        try {
            $tag = TagName::fromString($value);
        } catch (InvalidArgumentException) {
            return $this->notFound();
        }

        $pageValue = $request->query()['page'] ?? '1';
        if (!is_string($pageValue) || preg_match('/^[1-9][0-9]{0,5}$/D', $pageValue) !== 1) {
            return Response::text('Bad Request', 400)->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $page = (int) $pageValue;

        $hierarchy = new ForumNodeHierarchy($this->nodes->all());
        $visibleForumIds = [];
        foreach ($hierarchy->all() as $node) {
            if ($node->type() === ForumNodeType::Forum && $hierarchy->isDiscoverable($node->id())) {
                $visibleForumIds[] = $node->id();
            }
        }

        $result = $this->reader->threadsByTag($visibleForumIds, $tag, $page, 30);
        if ($result['total'] === 0 || $page > $result['pages']) {
            return $this->notFound();
        }

        $seoContent = $this->tagSeo->seoForName($tag);
        $intro = $seoContent === null ? '' : self::paragraphs($seoContent['intro_text']);
        $tagTitle = 'Etiket: ' . $tag->value();
        $hero = ForumCommunityHeroHtml::render(
            $this->basePath,
            $tagTitle,
            'Bu etiketi kullanan herkese açık konuları keşfet.',
            [['label' => 'Herkese açık konu', 'value' => $result['total']]],
            true,
            '<div class="forum-home-hero-actions"><a class="fx-btn fx-btn--primary" href="'
                . ProfileHtml::escape($this->basePath->prepend('/forums')) . '">Forumlara dön</a></div>',
            [
                ['eyebrow' => 'FORUM ETİKETİ', 'title' => $tagTitle, 'intro' => 'Bu etiketi kullanan herkese açık konuları keşfet.', 'stats' => [
                    ['label' => 'Herkese açık konu', 'value' => $result['total']],
                ]],
                ['eyebrow' => 'KONU KEŞFET', 'title' => 'İlgini çeken tartışmalara katıl.', 'intro' => 'Etiketli konuları incele, yanıtları takip et ve topluluğa katkı ver.', 'stats' => [
                    ['label' => 'Etiketli konu', 'value' => $result['total']],
                ]],
                ['eyebrow' => 'PAYLAŞ · ÖĞREN · GELİŞ', 'title' => 'Bir sonraki fikrini burada bul.', 'intro' => 'Forwext topluluğundaki güncel konuşmaları keşfet.', 'stats' => [
                    ['label' => 'Görüntülenebilir konu', 'value' => $result['total']],
                ]],
            ],
        );
        $body = '<section class="tag-discovery-page">'
            . ($intro === '' ? '' : '<div class="surface-panel tag-discovery-intro">' . $intro . '</div>')
            . '<section class="tag-discovery-results" aria-label="Etiketli konular">';
        foreach ($result['rows'] as $thread) {
            $forum = $hierarchy->find(EntityId::fromString($thread['forum_node_id']));
            if ($forum === null) {
                continue;
            }
            $threadUrl = $this->basePath->prepend('/threads/' . rawurlencode($thread['thread_id']));
            $forumUrl = $this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()));
            $author = $thread['author_username'] === null
                ? 'Silinmiş üye'
                : $thread['author_username'];
            $body .= '<article class="tag-discovery-item"><div><a class="tag-discovery-title" href="'
                . ProfileHtml::escape($threadUrl) . '">' . ProfileHtml::escape($thread['title']) . '</a>'
                . '<p><a href="' . ProfileHtml::escape($forumUrl) . '">' . ProfileHtml::escape($forum->title()) . '</a>'
                . '<span aria-hidden="true"> · </span>' . ProfileHtml::escape($author)
                . '<span aria-hidden="true"> · </span>' . ProfileHtml::escape(self::date($thread['activity_at']))
                . '</p></div><span class="tag-discovery-replies">'
                . number_format(max(0, $thread['post_count'] - 1), 0, ',', '.') . ' yanıt</span></article>';
        }
        $body .= '</section>' . $this->pagination($tag, $page, $result['pages']) . '</section>';

        $body = $hero . $body;

        return Response::html(ProfileHtml::page(
            'Etiket: ' . $tag->value(),
            $body,
            $this->basePath,
            breadcrumbs: new BreadcrumbTrail([
                new BreadcrumbItem('Ana Sayfa', '/'),
                new BreadcrumbItem('Forumlar', '/forums'),
                new BreadcrumbItem('Etiket: ' . $tag->value()),
            ]),
        ))->withHeader('Cache-Control', 'public, max-age=60')
            ->withHeader('X-Robots-Tag', $page === 1 ? 'index, follow' : 'noindex, follow');
    }

    private function pagination(TagName $tag, int $page, int $pages): string
    {
        if ($pages <= 1) {
            return '';
        }
        $path = $this->basePath->prepend('/tags/' . rawurlencode($tag->value()));
        $html = '<nav class="tag-discovery-pagination" aria-label="Etiketli konu sayfaları">';
        if ($page > 1) {
            $html .= '<a rel="prev" href="' . ProfileHtml::escape($path . '?page=' . ($page - 1)) . '">← Önceki</a>';
        }
        $html .= '<span>' . number_format($page, 0, ',', '.') . ' / ' . number_format($pages, 0, ',', '.') . '</span>';
        if ($page < $pages) {
            $html .= '<a rel="next" href="' . ProfileHtml::escape($path . '?page=' . ($page + 1)) . '">Sonraki →</a>';
        }
        return $html . '</nav>';
    }

    private function notFound(): Response
    {
        return Response::text('Not Found', 404)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private static function date(string $value): string
    {
        try {
            return (new \DateTimeImmutable($value))->format('d.m.Y H:i');
        } catch (\Throwable) {
            return '';
        }
    }

    private static function paragraphs(string $text): string
    {
        $blocks = preg_split('/\R{2,}/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($blocks === []) {
            return '';
        }
        $html = '';
        foreach ($blocks as $block) {
            $paragraph = trim((string) preg_replace('/\R/u', ' ', $block));
            if ($paragraph !== '') {
                $html .= '<p>' . ProfileHtml::escape($paragraph) . '</p>';
            }
        }
        return $html;
    }
}
