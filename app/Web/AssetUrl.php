<?php

declare(strict_types=1);

namespace Forwext\App\Web;

use Forwext\Core\Routing\BasePath;

/** Builds cache-safe URLs for first-party public assets. */
final class AssetUrl
{
    public static function versioned(BasePath $basePath, string $assetPath): string
    {
        $assetPath = ltrim($assetPath, '/');
        if (
            $assetPath === ''
            || str_contains($assetPath, '..')
            || str_contains($assetPath, "\\")
            || !str_starts_with($assetPath, 'assets/')
        ) {
            throw new \InvalidArgumentException('Asset path must point to a first-party public asset.');
        }

        $publicRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $filePath = $publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $assetPath);
        $fingerprint = is_file($filePath) && !is_link($filePath)
            ? substr(hash_file('sha256', $filePath) ?: '', 0, 16)
            : '';

        if ($fingerprint === '') {
            throw new \RuntimeException('Cannot fingerprint public asset: ' . $assetPath);
        }

        return $basePath->prepend('/' . $assetPath) . '?v=' . $fingerprint;
    }

    public static function versionMarkup(string $markup): string
    {
        $result = preg_replace_callback(
            '/(?P<attribute>\b(?:src|href)\s*=\s*)(?P<quote>["\'])(?P<url>[^"\']+)(?P=quote)/i',
            static function (array $match): string {
                $url = html_entity_decode($match['url'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $parts = parse_url($url);
                $path = is_array($parts) ? ($parts['path'] ?? null) : null;
                if (!is_string($path) || isset($parts['scheme']) || isset($parts['host'])) {
                    return $match[0];
                }

                $assetMarker = '/assets/';
                $markerPosition = strpos($path, $assetMarker);
                if ($markerPosition === false) {
                    return $match[0];
                }

                $basePath = substr($path, 0, $markerPosition);
                $assetPath = 'assets/' . substr($path, $markerPosition + strlen($assetMarker));
                try {
                    $versioned = self::versioned(new BasePath($basePath), $assetPath);
                } catch (\InvalidArgumentException|\RuntimeException) {
                    return $match[0];
                }

                return $match['attribute'] . $match['quote'] . $versioned . $match['quote'];
            },
            $markup,
        );

        return is_string($result) ? $result : $markup;
    }
}
