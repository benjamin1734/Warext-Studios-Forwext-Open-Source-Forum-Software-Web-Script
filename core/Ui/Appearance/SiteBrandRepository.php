<?php

declare(strict_types=1);

namespace Forwext\Core\Ui\Appearance;

use Forwext\Core\Database\CompiledQuery;
use Forwext\Core\Database\TransactionalQueryExecutor;
use InvalidArgumentException;

final readonly class SiteBrandRepository
{
    public function __construct(private TransactionalQueryExecutor $database) {}

    /** @return array{mark_type:string,mark_value:?string} */
    public function current(): array
    {
        $row = $this->database->fetchOne(new CompiledQuery(
            'SELECT mark_type,mark_value FROM forwext_site_brand WHERE setting_id=1',
        ));
        if ($row === null) return ['mark_type' => 'image', 'mark_value' => null];
        $storedType = $row['mark_type'] ?? null;
        $type = in_array($storedType, ['emoji', 'upload'], true) ? $storedType : 'image';
        $value = $row['mark_value'] ?? null;
        $valid = !is_string($value)
            ? null
            : match ($type) {
                'image' => self::validImageUrl($value),
                'upload' => self::validUploadPath($value),
                default => self::validEmoji($value),
            };
        if (!is_string($value) || $valid !== $value) {
            $value = null;
        }
        return ['mark_type' => $type, 'mark_value' => $value];
    }

    public function save(string $type, ?string $value): void
    {
        if (!in_array($type, ['image', 'upload', 'emoji'], true)) throw new InvalidArgumentException('Brand mark type is invalid.');
        if ($value !== null) {
            $valid = match ($type) {
                'image' => self::validImageUrl($value),
                'upload' => self::validUploadPath($value),
                default => self::validEmoji($value),
            };
            if ($valid !== $value) throw new InvalidArgumentException('Brand mark value is invalid.');
        }
        $this->database->execute(new CompiledQuery(
            'INSERT INTO forwext_site_brand (setting_id,mark_type,mark_value) VALUES (1,:mark_type,:mark_value) '
            . 'ON DUPLICATE KEY UPDATE mark_type=VALUES(mark_type),mark_value=VALUES(mark_value)',
            ['mark_type' => $type, 'mark_value' => $value],
        ));
    }

    public static function validImageUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\\"<>]/', $url) === 1) return null;
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host']) || $parts['host'] === '' || isset($parts['user']) || isset($parts['pass'])) return null;
        return $url;
    }

    public static function validUploadPath(string $path): ?string
    {
        if ($path === '' || strlen($path) > 2048 || $path[0] !== '/' || str_starts_with($path, '//')
            || preg_match('/[\x00-\x20\\"<>?#]/', $path) === 1) return null;
        $segments = explode('/', trim($path, '/'));
        if (count($segments) < 2 || array_slice($segments, -2, 1) !== ['site-brand-logo']) return null;
        foreach (array_slice($segments, 0, -2) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/^[A-Za-z0-9._~-]+$/D', $segment) !== 1) return null;
        }
        if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/D', $segments[array_key_last($segments)]) !== 1) return null;
        return $path;
    }

    public static function validEmoji(string $emoji): ?string
    {
        if (strlen($emoji) > 32 || preg_match('/^[\p{So}\p{Sk}\p{Mn}\x{200D}]+$/u', $emoji) !== 1) return null;
        return $emoji;
    }
}
