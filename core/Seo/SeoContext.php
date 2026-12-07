<?php

declare(strict_types=1);

namespace Forwext\Core\Seo;

use Forwext\Core\Http\Canonical\CanonicalUrl;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final readonly class SeoContext
{
    public function __construct(
        private CanonicalUrl $canonicalUrl,
        private string $siteName = 'Forwext',
        private string $siteDescription = 'Forwext — Source-Available Forum Platform',
        private array $keywords = [],
    ) {
        if ($this->siteName === '' || strlen($this->siteName) > 120) {
            throw new InvalidArgumentException('SEO site name must contain 1..120 bytes.');
        }
        if ($this->siteDescription === '' || strlen($this->siteDescription) > 320) {
            throw new InvalidArgumentException('SEO site description must contain 1..320 bytes.');
        }
        if (!array_is_list($this->keywords) || count($this->keywords) > 50) {
            throw new InvalidArgumentException('SEO keywords must be a list of at most 50 phrases.');
        }
        foreach ($this->keywords as $keyword) {
            if (!is_string($keyword) || trim($keyword) === '' || strlen($keyword) > 200
                || preg_match('/[\x00-\x1F\x7F]/', $keyword) === 1
            ) {
                throw new InvalidArgumentException('SEO keyword phrase is invalid.');
            }
        }
    }

    public function siteName(): string
    {
        return $this->siteName;
    }

    public function siteDescription(): string
    {
        return $this->siteDescription;
    }

    /** @return list<string> */
    public function keywords(): array
    {
        return $this->keywords;
    }

    public function basePath(): BasePath
    {
        return $this->canonicalUrl->basePath();
    }

    public function absolute(string $routePath): string
    {
        return $this->canonicalUrl->origin() . $this->canonicalUrl->basePath()->prepend($routePath);
    }
}
