<?php

declare(strict_types=1);

namespace Forwext\Core\Update;

use JsonException;

final readonly class UpdateFileTransaction
{
    public function __construct(
        private string $projectRoot,
        private string $snapshotRoot,
    ) {
        if ($this->projectRoot === '' || $this->snapshotRoot === '') {
            throw new UpdateException('Update file transaction paths are invalid.');
        }
    }

    public function apply(VerifiedUpdatePackage $package): UpdateFileSnapshot
    {
        $this->assertRoot($this->projectRoot, false);
        $this->assertRoot($this->snapshotRoot, true);

        $alreadyPresent = [];
        foreach ($package->manifest->add as $path) {
            $target = $this->target($path);
            $this->assertNoSymlinkParents($target);
            if (file_exists($target) || is_link($target)) {
                if (is_link($target) || !is_file($target)) {
                    throw new UpdateException('Update add target already exists and is not a regular file: ' . $path);
                }

                $existingHash = hash_file('sha256', $target);
                $expectedHash = $package->manifest->checksums[$path] ?? null;
                if (
                    !is_string($existingHash)
                    || !is_string($expectedHash)
                    || !hash_equals($expectedHash, $existingHash)
                ) {
                    throw new UpdateException('Update add target already exists with different contents: ' . $path);
                }

                // A generated file may already exist on an older installation.
                // Treat an identical add as idempotent and leave it out of the
                // rollback-created list so rollback cannot delete user files.
                $alreadyPresent[$path] = true;
            }
        }
        foreach (array_merge($package->manifest->replace, $package->manifest->delete) as $path) {
            $target = $this->target($path);
            $this->assertNoSymlinkParents($target);
            if (!is_file($target) || is_link($target)) {
                throw new UpdateException('Update source file is missing or unsafe: ' . $path);
            }
        }

        $id = bin2hex(random_bytes(16));
        $directory = rtrim($this->snapshotRoot, '/\\') . '/' . $id;
        if (!@mkdir($directory, 0700, true)) {
            throw new UpdateException('Update file snapshot directory cannot be created.');
        }

        try {
            $backups = [];
            foreach (array_merge($package->manifest->replace, $package->manifest->delete) as $path) {
                $source = $this->target($path);
                $backup = $directory . '/files/' . $path;
                $this->ensureParent($backup);
                if (!@copy($source, $backup)) {
                    throw new UpdateException('Update file snapshot could not copy: ' . $path);
                }
                @chmod($backup, 0600);
                $hash = hash_file('sha256', $backup);
                if (!is_string($hash)) {
                    throw new UpdateException('Update file snapshot checksum failed.');
                }
                $backups[$path] = $hash;
            }
            ksort($backups, SORT_STRING);

            $added = array_values(array_filter(
                $package->manifest->add,
                static fn (string $path): bool => !isset($alreadyPresent[$path]),
            ));
            $snapshot = new UpdateFileSnapshot($id, $directory, $added, $backups);
            $this->writeSnapshotManifest($snapshot, $package);
        } catch (\Throwable $failure) {
            $this->removeIncompleteSnapshot($directory);
            throw $failure;
        }

        try {
            foreach ($package->manifest->changedFiles() as $path) {
                if (isset($alreadyPresent[$path])) {
                    continue;
                }
                $this->atomicWrite($this->target($path), $package->payload($path));
            }
            foreach ($package->manifest->delete as $path) {
                $target = $this->target($path);
                if (!@unlink($target)) {
                    throw new UpdateException('Update could not delete obsolete file: ' . $path);
                }
            }
            $this->normalizePublicAssetDirectoryPermissions();
        } catch (\Throwable $failure) {
            try {
                $this->rollback($snapshot);
            } catch (\Throwable $rollbackFailure) {
                throw new UpdateException(
                    'Update file application failed and automatic file rollback also failed.',
                    previous: $rollbackFailure,
                );
            }
            throw new UpdateException('Update file application failed; original files were restored.', previous: $failure);
        }

        return $snapshot;
    }

    public function rollback(UpdateFileSnapshot $snapshot): void
    {
        $this->verifySnapshot($snapshot);

        foreach ($snapshot->added as $path) {
            $target = $this->target($path);
            $this->assertNoSymlinkParents($target);
            if (is_link($target)) {
                throw new UpdateException('Update rollback add target became a symbolic link.');
            }
            if (is_file($target) && !@unlink($target)) {
                throw new UpdateException('Update rollback could not remove added file: ' . $path);
            }
        }

        foreach ($snapshot->backups as $path => $expectedHash) {
            $backup = $snapshot->directory . '/files/' . $path;
            if (!is_file($backup) || is_link($backup)) {
                throw new UpdateException('Update rollback snapshot file is missing or unsafe.');
            }
            $actualHash = hash_file('sha256', $backup);
            if (!is_string($actualHash) || !hash_equals($expectedHash, $actualHash)) {
                throw new UpdateException('Update rollback snapshot checksum mismatch.');
            }
            $payload = @file_get_contents($backup);
            if ($payload === false) {
                throw new UpdateException('Update rollback snapshot file cannot be read.');
            }
            $this->atomicWrite($this->target($path), $payload);
        }
    }

    private function writeSnapshotManifest(UpdateFileSnapshot $snapshot, VerifiedUpdatePackage $package): void
    {
        $payload = json_encode([
            'schema'=>1,
            'id'=>$snapshot->id,
            'source_version'=>$package->manifest->sourceVersion->value(),
            'target_version'=>$package->manifest->targetVersion->value(),
            'added'=>$snapshot->added,
            'backups'=>$snapshot->backups,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;

        $this->atomicWrite($snapshot->directory . '/snapshot-manifest.json', $payload, 0600);
    }

    private function verifySnapshot(UpdateFileSnapshot $snapshot): void
    {
        $manifestPath = $snapshot->directory . '/snapshot-manifest.json';
        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new UpdateException('Update rollback snapshot manifest is missing or unsafe.');
        }
        $raw = @file_get_contents($manifestPath);
        if ($raw === false) {
            throw new UpdateException('Update rollback snapshot manifest cannot be read.');
        }
        try {
            $manifest = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UpdateException('Update rollback snapshot manifest is corrupt.', previous: $exception);
        }
        if (
            !is_array($manifest)
            || ($manifest['schema'] ?? null) !== 1
            || ($manifest['id'] ?? null) !== $snapshot->id
            || ($manifest['added'] ?? null) !== $snapshot->added
            || ($manifest['backups'] ?? null) !== $snapshot->backups
        ) {
            throw new UpdateException('Update rollback snapshot manifest does not match the active transaction.');
        }
    }

    private function target(string $relative): string
    {
        return rtrim($this->projectRoot, '/\\') . '/' . $relative;
    }

    private function assertRoot(string $directory, bool $create): void
    {
        if (is_link($directory)) {
            throw new UpdateException('Update transaction root may not be a symbolic link.');
        }
        if ($create && !is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new UpdateException('Update transaction root cannot be created.');
        }
        if (!is_dir($directory)) {
            throw new UpdateException('Update transaction root is unavailable.');
        }
    }

    private function assertNoSymlinkParents(string $path): void
    {
        $root = rtrim($this->projectRoot, '/\\');
        $relative = substr($path, strlen($root) + 1);
        if (!is_string($relative) || $relative === '') {
            throw new UpdateException('Update target path is invalid.');
        }

        $cursor = $root;
        $parts = explode('/', str_replace('\\', '/', dirname($relative)));
        foreach ($parts as $part) {
            if ($part === '.' || $part === '') {
                continue;
            }
            $cursor .= '/' . $part;
            if (is_link($cursor)) {
                throw new UpdateException('Update target traverses a symbolic link.');
            }
        }
    }

    private function ensureParent(string $path): void
    {
        $directory = dirname($path);
        if (is_link($directory)) {
            throw new UpdateException('Update staging directory may not be a symbolic link.');
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new UpdateException('Update staging directory cannot be created.');
        }
    }

    /** Remove only a newly-created snapshot that failed before file changes began. */
    private function removeIncompleteSnapshot(string $directory): void
    {
        $root = rtrim($this->snapshotRoot, '/\\');
        if (
            !str_starts_with($directory, $root . '/')
            || is_link($directory)
            || !is_dir($directory)
        ) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            if ($entry->isLink() || !$entry->isDir()) {
                @unlink($path);
            } else {
                @rmdir($path);
            }
        }
        @rmdir($directory);
    }

    private function atomicWrite(string $path, string $payload, int $mode = 0644): void
    {
        $this->assertNoSymlinkParentsForAnyRoot($path);
        $this->ensureParent($path);
        if (is_link($path)) {
            throw new UpdateException('Update target may not be a symbolic link.');
        }

        $temporary = $path . '.forwext-update-' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            if (@file_put_contents($temporary, $payload, LOCK_EX) !== strlen($payload)) {
                throw new UpdateException('Update could not stage a target file.');
            }
            @chmod($temporary, $mode);
            if (!@rename($temporary, $path)) {
                throw new UpdateException('Update could not atomically publish a target file.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Static assets must be traversable by the web server even when the
     * application files were extracted with owner-only directory modes.
     * Keep this repair scoped to the public asset tree; private storage stays
     * untouched.
     */
    private function normalizePublicAssetDirectoryPermissions(): void
    {
        $publicRoot = rtrim($this->projectRoot, '/\\') . '/public';
        $assetsRoot = $publicRoot . '/assets';
        foreach ([$publicRoot, $assetsRoot] as $directory) {
            if (is_link($directory) || !is_dir($directory)) {
                throw new UpdateException('Public asset directory is missing or unsafe.');
            }
        }

        foreach ([$publicRoot, $assetsRoot] as $directory) {
            if (!@chmod($directory, 0755)) {
                throw new UpdateException('Public asset directory permissions could not be repaired.');
            }
        }

        foreach ([$this->projectRoot . '/.htaccess', $publicRoot . '/.htaccess'] as $serverRules) {
            if (is_file($serverRules) && !is_link($serverRules) && !@chmod($serverRules, 0644)) {
                throw new UpdateException('Web server routing file permissions could not be repaired.');
            }
        }

        $pending = [$assetsRoot];
        while ($pending !== []) {
            $directory = array_pop($pending);
            $entries = @scandir($directory);
            if (!is_array($entries)) {
                throw new UpdateException('Public asset directory cannot be inspected.');
            }
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $child = $directory . DIRECTORY_SEPARATOR . $name;
                if (is_link($child)) {
                    continue;
                }
                if (is_dir($child)) {
                    if (!@chmod($child, 0755)) {
                        throw new UpdateException('Public asset directory permissions could not be repaired.');
                    }
                    $pending[] = $child;
                    continue;
                }
                if (is_file($child) && !@chmod($child, 0644)) {
                    throw new UpdateException('Public asset file permissions could not be repaired.');
                }
            }
        }
    }

    private function assertNoSymlinkParentsForAnyRoot(string $path): void
    {
        $root = str_starts_with($path, rtrim($this->snapshotRoot, '/\\') . '/')
            ? rtrim($this->snapshotRoot, '/\\')
            : rtrim($this->projectRoot, '/\\');
        $relative = substr($path, strlen($root) + 1);
        $cursor = $root;
        foreach (explode('/', str_replace('\\', '/', dirname((string) $relative))) as $part) {
            if ($part === '.' || $part === '') {
                continue;
            }
            $cursor .= '/' . $part;
            if (is_link($cursor)) {
                throw new UpdateException('Update target traverses a symbolic link.');
            }
        }
    }
}
