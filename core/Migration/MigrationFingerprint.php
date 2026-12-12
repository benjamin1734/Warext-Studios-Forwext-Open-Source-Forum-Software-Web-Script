<?php

declare(strict_types=1);

namespace Forwext\Core\Migration;

use ReflectionClass;
use ReflectionException;

final class MigrationFingerprint
{
    public static function calculate(Migration $migration): string
    {
        try {
            $reflection = new ReflectionClass($migration);
        } catch (ReflectionException $exception) {
            throw new MigrationIntegrityException('Unable to reflect migration for fingerprinting.', previous: $exception);
        }

        $file = $reflection->getFileName();
        if (!is_string($file) || !is_file($file)) {
            throw new MigrationIntegrityException('Migration source file is unavailable for fingerprinting.');
        }

        $source = file_get_contents($file);
        if (!is_string($source)) {
            throw new MigrationIntegrityException('Unable to fingerprint migration source file.');
        }

        return self::fromSourceHash($migration, hash('sha256', $source));
    }

    /**
     * Return fingerprints for source files that differ only by LF/CRLF line endings.
     * This keeps migrations portable across Git/Windows checkouts without accepting
     * any change to their actual source text.
     *
     * @return list<string>
     */
    public static function lineEndingVariants(Migration $migration): array
    {
        try {
            $reflection = new ReflectionClass($migration);
        } catch (ReflectionException $exception) {
            throw new MigrationIntegrityException('Unable to reflect migration for fingerprinting.', previous: $exception);
        }

        $file = $reflection->getFileName();
        if (!is_string($file) || !is_file($file)) {
            throw new MigrationIntegrityException('Migration source file is unavailable for fingerprinting.');
        }

        $source = file_get_contents($file);
        if (!is_string($source)) {
            throw new MigrationIntegrityException('Unable to fingerprint migration source file.');
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $source);
        $variants = [
            self::fromSourceHash($migration, hash('sha256', $normalized)),
            self::fromSourceHash($migration, hash('sha256', str_replace("\n", "\r\n", $normalized))),
        ];

        return array_values(array_unique($variants));
    }

    private static function fromSourceHash(Migration $migration, string $hash): string
    {
        return hash('sha256', implode('|', [
            $migration->owner()->key(),
            $migration->id()->value(),
            $migration::class,
            $hash,
        ]));
    }
}
