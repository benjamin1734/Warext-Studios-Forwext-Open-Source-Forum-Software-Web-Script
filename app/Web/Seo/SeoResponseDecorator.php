<?php

declare(strict_types=1);

namespace Forwext\App\Web\Seo;

use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Faq\Seo\DatabaseFaqSeoReader;
use Forwext\Core\Seo\Discovery\DatabasePublicProfileSeoReader;
use Forwext\Core\Seo\Discovery\DatabaseForumContentSeoReader;
use Forwext\Core\Seo\SeoContext;
use Forwext\Core\Seo\SeoHeadRenderer;
use Forwext\Core\Seo\SeoMetadata;
use Forwext\Core\Forum\Metadata\TagName;
use Forwext\Core\Forum\Metadata\DatabaseTagSeoContentRepository;

final readonly class SeoResponseDecorator
{
    public function __construct(
        private SeoContext $context,
        private ?DatabasePublicProfileSeoReader $profiles = null,
        private ?DatabaseFaqSeoReader $faq = null,
        private ?DatabaseForumContentSeoReader $forumContent = null,
        private ?DatabaseTagSeoContentRepository $tagSeo = null,
    ) {
    }

    public function decorate(Request $request, Response $response): Response
    {
        $path = self::requestPath($request);
        $routePath = $path === null ? null : $this->context->basePath()->strip($path);
        $query = $request->query();
        $isLaterTagPage = $routePath !== null
            && preg_match('#^/tags/[^/]+$#D', $routePath) === 1
            && is_scalar($query['page'] ?? null)
            && (int) $query['page'] > 1;
        $metadata = $response->status() === 200 && $routePath !== null && !$isLaterTagPage
            ? $this->metadataFor($routePath)
            : null;

        $decorated = $this->injectHtmlMetadata($response, $metadata);
        if ($metadata === null || !$metadata->indexable) {
            return $decorated->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        return $decorated;
    }

    private function metadataFor(string $routePath): ?SeoMetadata
    {
        if ($routePath === '/') {
            $url = $this->context->absolute('/');
            return new SeoMetadata(
                $this->context->siteName() . ' — Source-Available Forum Platform',
                $this->context->siteDescription(),
                $url,
                true,
                'website',
                [[
                    '@context' => 'https://schema.org',
                    '@type' => 'WebSite',
                    'name' => $this->context->siteName(),
                    'url' => $url,
                ]],
            );
        }

        if ($routePath === '/members') {
            $url = $this->context->absolute('/members');
            return new SeoMetadata(
                'Üyeler · ' . $this->context->siteName(),
                'Herkese açık ' . $this->context->siteName() . ' üye dizini.',
                $url,
                true,
                'website',
                [[
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => 'Üyeler',
                    'url' => $url,
                ]],
            );
        }

        if (preg_match('#^/tags/([^/]+)$#D', $routePath, $matches) === 1) {
            try {
                $tag = TagName::fromString(rawurldecode($matches[1]));
            } catch (\InvalidArgumentException) {
                return null;
            }
            $canonicalPath = '/tags/' . rawurlencode($tag->value());
            $url = $this->context->absolute($canonicalPath);
            $curated = $this->tagSeo?->seoForName($tag);
            if ($curated === null || !$curated['indexable'] || $curated['seo_title'] === ''
                || $curated['seo_description'] === '' || $curated['intro_text'] === ''
            ) {
                return null;
            }
            $description = $curated['seo_description'];
            return new SeoMetadata(
                self::limitedTitle($curated['seo_title']),
                $description,
                $url,
                true,
                'website',
                [[
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $curated['seo_title'],
                    'description' => $description,
                    'keywords' => [$tag->value()],
                    'url' => $url,
                ]],
            );
        }

        if (preg_match('#^/forums/([^/]+)$#D', $routePath, $matches) === 1) {
            $forum = $this->forumContent?->findForum($matches[1]);
            if ($forum === null || $forum['title'] === '' || $forum['slug'] === '') {
                return null;
            }
            $url = $this->context->absolute('/forums/' . rawurlencode($forum['slug']));
            $description = self::summary($forum['description'], 'Herkese açık forum tartışmaları: ' . $forum['title'] . '.');
            return new SeoMetadata(
                self::limitedTitle($forum['title'] . ' · ' . $this->context->siteName()),
                $description,
                $url,
                true,
                'website',
                [[
                    '@context' => 'https://schema.org',
                    '@type' => 'DiscussionForum',
                    'name' => $forum['title'],
                    'description' => $description,
                    'url' => $url,
                ]],
            );
        }

        if (preg_match('#^/threads/([a-f0-9]{32})$#D', $routePath, $matches) === 1) {
            $thread = $this->forumContent?->findThread($matches[1]);
            if ($thread === null || $thread['title'] === '') {
                return null;
            }
            $url = $this->context->absolute('/threads/' . $thread['thread_id']);
            $description = self::summary($thread['description'], $thread['title'] . ' — ' . $thread['forum_title']);
            return new SeoMetadata(
                self::limitedTitle($thread['title'] . ' · ' . $this->context->siteName()),
                $description,
                $url,
                true,
                'article',
                [[
                    '@context' => 'https://schema.org',
                    '@type' => 'DiscussionForumPosting',
                    'headline' => $thread['title'],
                    'articleBody' => $description,
                    'datePublished' => $thread['created_at'],
                    'dateModified' => $thread['updated_at'],
                    'discussionUrl' => $url,
                    'url' => $url,
                    'isPartOf' => [
                        '@type' => 'DiscussionForum',
                        'name' => $thread['forum_title'],
                        'url' => $this->context->absolute('/forums/' . rawurlencode($thread['forum_slug'])),
                    ],
                    'keywords' => $thread['tags'],
                ]],
            );
        }

        if (preg_match('#^/members/([^/]+)$#D', $routePath, $matches) === 1) {
            $profile = $this->profiles?->findByUsername($matches[1]);
            return $profile === null ? null : $this->profileMetadata($profile->username, $profile->canonicalPath());
        }

        if (preg_match('#^/u/([^/]+)$#D', $routePath, $matches) === 1) {
            $profile = $this->profiles?->findBySlug($matches[1]);
            return $profile === null ? null : $this->profileMetadata($profile->username, $profile->canonicalPath());
        }

        if ($routePath === '/faq') {
            $url = $this->context->absolute('/faq');
            return new SeoMetadata(
                'Sık Sorulan Sorular · ' . $this->context->siteName(),
                $this->context->siteName() . ' sık sorulan sorular ve yardım içerikleri.',
                $url,
                true,
                'website',
                [[
                    '@context'=>'https://schema.org',
                    '@type'=>'CollectionPage',
                    'name'=>'Sık Sorulan Sorular',
                    'url'=>$url,
                ]],
            );
        }

        if (preg_match('#^/faq/([^/]+)/([^/]+)$#D', $routePath, $matches) === 1) {
            $record = $this->faq?->find(rawurldecode($matches[1]), rawurldecode($matches[2]));
            if ($record === null) {
                return null;
            }
            $url = $this->context->absolute($record->canonicalPath());
            $description = $record->seoDescription ?? self::summary($record->answer);
            return new SeoMetadata(
                $record->seoTitle ?? $record->question,
                $description,
                $url,
                true,
                'article',
                [[
                    '@context'=>'https://schema.org',
                    '@type'=>'FAQPage',
                    'mainEntity'=>[[
                        '@type'=>'Question',
                        'name'=>$record->question,
                        'acceptedAnswer'=>[
                            '@type'=>'Answer',
                            'text'=>$record->answer,
                        ],
                    ]],
                    'url'=>$url,
                ]],
            );
        }

        return null;
    }

    private function profileMetadata(string $username, string $canonicalPath): SeoMetadata
    {
        $url = $this->context->absolute($canonicalPath);
        return new SeoMetadata(
            $username . ' · ' . $this->context->siteName(),
            $username . ' kullanıcısının herkese açık ' . $this->context->siteName() . ' profili.',
            $url,
            true,
            'profile',
            [[
                '@context' => 'https://schema.org',
                '@type' => 'Person',
                'name' => $username,
                'url' => $url,
            ]],
        );
    }

    private static function summary(string $answer, string $fallback = 'Sık sorulan soru ve yardım içeriği.'): string
    {
        $plain = html_entity_decode(strip_tags($answer), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\[(?:[^\]]+)\]/u', ' ', $plain) ?? $plain;
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));
        if ($plain === '') {
            return $fallback;
        }
        if (strlen($plain) <= 320) {
            return $plain;
        }
        $short = substr($plain, 0, 317);
        while ($short !== '' && preg_match('//u', $short) !== 1) {
            $short = substr($short, 0, -1);
        }
        return rtrim($short) . '...';
    }

    private static function limitedTitle(string $title): string
    {
        if (strlen($title) <= 200) {
            return $title;
        }
        $short = substr($title, 0, 197);
        while ($short !== '' && preg_match('//u', $short) !== 1) {
            $short = substr($short, 0, -1);
        }
        return rtrim($short) . '...';
    }

    private function injectHtmlMetadata(Response $response, ?SeoMetadata $metadata): Response
    {
        $contentType = $response->headers()->first('content-type');
        if ($contentType === null || !str_starts_with(strtolower($contentType), 'text/html')) {
            return $response;
        }

        $body = $response->body();
        if (str_contains($body, 'data-forwext-seo="1"')) {
            return $response;
        }

        $position = stripos($body, '</head>');
        if ($position === false) {
            return $response;
        }

        $fragment = SeoHeadRenderer::render($metadata, $this->context->keywords());
        $body = substr($body, 0, $position) . $fragment . substr($body, $position);

        return new Response($body, $response->status(), $response->headers());
    }

    private static function requestPath(Request $request): ?string
    {
        $path = parse_url($request->uri(), PHP_URL_PATH);
        return is_string($path) && $path !== '' ? $path : null;
    }
}
