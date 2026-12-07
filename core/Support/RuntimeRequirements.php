<?php

declare(strict_types=1);

namespace Forwext\Core\Support;

final class RuntimeRequirements
{
    public const VERSION_REQUIREMENT = 'PHP 8.4.26+ (8.4) or PHP 8.5.11+';
    public const REQUIRED_EXTENSIONS = ['openssl', 'pdo', 'pdo_mysql', 'json', 'mbstring', 'intl', 'fileinfo', 'zip'];

    public static function phpSupported(?int $versionId = null): bool
    {
        $versionId ??= PHP_VERSION_ID;
        return $versionId >= 80511 || ($versionId >= 80426 && $versionId < 80500);
    }

    public static function versionSupported(string $version): bool
    {
        return version_compare($version, '8.5.11', '>=')
            || (version_compare($version, '8.4.26', '>=') && version_compare($version, '8.5.0', '<'));
    }

    /** @return list<string> */
    public static function missingRequiredExtensions(): array
    {
        return array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            static fn (string $extension): bool => !extension_loaded($extension),
        ));
    }
}
