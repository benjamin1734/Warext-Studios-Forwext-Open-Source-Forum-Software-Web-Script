<?php

declare(strict_types=1);

namespace Forwext\Core\Install;

use RuntimeException;

final class DatabaseServerCompatibility
{
    public static function assertSupported(string $serverVersion): void
    {
        $serverVersion = trim($serverVersion);
        $isMariaDb = stripos($serverVersion, 'mariadb') !== false;
        $pattern = $isMariaDb
            ? '/(\d+\.\d+\.\d+)\s*-MariaDB/i'
            : '/^(?:[^\d]*)(\d+\.\d+(?:\.\d+)?)/';

        if (preg_match($pattern, $serverVersion, $matches) !== 1) {
            throw new RuntimeException(
                'Forwext could not identify the database server version. No database schema changes were applied.',
            );
        }

        $detectedVersion = $matches[1];
        $minimum = $isMariaDb ? '10.6' : '8.0';
        if (version_compare($detectedVersion, $minimum, '<')) {
            $serverName = $isMariaDb ? 'MariaDB' : 'MySQL-compatible server';
            throw new RuntimeException(sprintf(
                'Unsupported database server: %s %s. Forwext requires %s %s or newer. No database schema changes were applied.',
                $serverName,
                $detectedVersion,
                $serverName,
                $minimum,
            ));
        }
    }
}
