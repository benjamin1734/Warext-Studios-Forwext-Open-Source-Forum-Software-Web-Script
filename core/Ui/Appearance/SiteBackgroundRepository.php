<?php

declare(strict_types=1);

namespace Forwext\Core\Ui\Appearance;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use InvalidArgumentException;

final readonly class SiteBackgroundRepository
{
    public function __construct(private TransactionalQueryExecutor $database) {}

    /** @return array{image_url:?string,visibility:int,animate:bool} */
    public function current(): array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT image_url,visibility,animate FROM forwext_site_background WHERE setting_id=1',
        ));
        if ($row === null) return ['image_url'=>null,'visibility'=>14,'animate'=>true];
        $url = $row['image_url'] ?? null;
        return [
            'image_url'=>is_string($url) && $url !== '' ? $url : null,
            'visibility'=>max(5,min(30,(int)($row['visibility'] ?? 14))),
            'animate'=>(int)($row['animate'] ?? 1) === 1,
        ];
    }

    public function save(?string $url, int $visibility, bool $animate): void
    {
        if ($url !== null && self::validUrl($url) !== $url) {
            throw new InvalidArgumentException('Background URL is invalid.');
        }
        if ($visibility < 5 || $visibility > 30) throw new InvalidArgumentException('Visibility is invalid.');
        $this->database->execute(new CompiledQuery(
            'INSERT INTO forwext_site_background (setting_id,image_url,visibility,animate) '
            . 'VALUES (1,:image_url,:visibility,:animate) ON DUPLICATE KEY UPDATE '
            . 'image_url=VALUES(image_url),visibility=VALUES(visibility),animate=VALUES(animate)',
            ['image_url'=>$url,'visibility'=>$visibility,'animate'=>$animate],
        ));
    }

    public static function validUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') return null;
        if (self::validUploadedImageUrl($url) === $url) return $url;
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\\"<>]/', $url) === 1) return null;
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host']) || $parts['host'] === '' || isset($parts['user']) || isset($parts['pass'])) return null;
        return $url;
    }

    public static function validUploadedImageUrl(string $url): ?string
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\\"<>?#]/u', $url) === 1 || !str_starts_with($url, '/')) {
            return null;
        }
        $segments = explode('/', trim($url, '/'));
        $filename = array_pop($segments);
        $assetDirectory = array_pop($segments);
        if ($assetDirectory !== 'site-background-image'
            || !is_string($filename)
            || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/D', $filename) !== 1) {
            return null;
        }
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..'
                || preg_match('/^[\pL\pN._~-]+$/uD', $segment) !== 1) {
                return null;
            }
        }
        return $url;
    }

    public static function uploadedImageFilename(?string $url): ?string
    {
        if ($url === null || self::validUploadedImageUrl($url) !== $url) return null;
        $segments = explode('/', trim($url, '/'));
        $filename = array_pop($segments);
        return is_string($filename) ? $filename : null;
    }
}
