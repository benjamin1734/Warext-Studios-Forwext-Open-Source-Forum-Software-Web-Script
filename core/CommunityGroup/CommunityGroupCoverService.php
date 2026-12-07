<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Storage\StorageDriver;
use Forwext\Core\Storage\StoragePath;
use Forwext\Core\Storage\StorageVisibility;
use InvalidArgumentException;
use Throwable;

final readonly class CommunityGroupCoverService
{
    private const MAX_BYTES = 12_582_912;

    public function __construct(
        private CommunityGroupRepository $repository,
        private CommunityGroupService $groups,
        private StorageDriver $storage,
    ) {
    }

    public function replace(EntityId $actor, EntityId $groupId, string $kind, string $contents): void
    {
        self::assertKind($kind);
        $group = $this->managedGroup($actor, $groupId);
        $image = $this->inspect($contents);
        $newPath = sprintf('groups/%s/%s/%s.%s', $groupId->value(), $kind, hash('sha256', $contents), $image['extension']);
        $path = StoragePath::fromString($newPath);
        $this->storage->put($path, $contents, StorageVisibility::Private, $image['mime']);
        try {
            $this->repository->updateMediaPath($groupId, $kind, $newPath, $this->groups->now());
        } catch (Throwable $exception) {
            try { $this->storage->delete($path, StorageVisibility::Private); } catch (Throwable) { }
            throw $exception;
        }
        $oldPath = $kind === 'cover' ? $group->coverPath : $group->iconPath;
        if ($oldPath !== null && $oldPath !== $newPath) {
            try { $this->storage->delete(StoragePath::fromString($oldPath), StorageVisibility::Private); } catch (Throwable) { }
        }
    }

    public function remove(EntityId $actor, EntityId $groupId, string $kind): void
    {
        self::assertKind($kind);
        $group = $this->managedGroup($actor, $groupId);
        $oldPath = $kind === 'cover' ? $group->coverPath : $group->iconPath;
        if ($oldPath === null) { return; }
        $this->repository->updateMediaPath($groupId, $kind, null, $this->groups->now());
        try { $this->storage->delete(StoragePath::fromString($oldPath), StorageVisibility::Private); } catch (Throwable) { }
    }

    public function read(EntityId $groupId, string $kind): ?CommunityGroupCover
    {
        self::assertKind($kind);
        $group = $this->repository->byId($groupId);
        $path = $kind === 'cover' ? $group?->coverPath : $group?->iconPath;
        if ($group === null || !$group->isActive() || $path === null) { return null; }
        $contents = $this->storage->read(StoragePath::fromString($path), StorageVisibility::Private);
        $image = $this->inspect($contents);
        return new CommunityGroupCover($contents, $image['mime']);
    }

    private static function assertKind(string $kind): void
    {
        if (!in_array($kind, ['cover','icon'], true)) {
            throw new InvalidArgumentException('Community group media kind is invalid.');
        }
    }

    private function managedGroup(EntityId $actor, EntityId $groupId): CommunityGroup
    {
        $group = $this->groups->detail($groupId, $actor);
        if (!$this->groups->canManage($actor, $group)) {
            throw new InvalidArgumentException('Community group cover change is not permitted.');
        }
        return $group;
    }

    /** @return array{mime:string,extension:string} */
    private function inspect(string $contents): array
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Group cover exceeds the allowed size.');
        }
        $info = @getimagesizefromstring($contents);
        $mime = is_array($info) ? ($info['mime'] ?? null) : null;
        $dimensions = is_array($info) ? ((int) ($info[0] ?? 0) * (int) ($info[1] ?? 0)) : 0;
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!is_string($mime) || !isset($extensions[$mime]) || $dimensions < 1 || $dimensions > 40_000_000) {
            throw new InvalidArgumentException('Group cover must be a valid JPEG, PNG or WebP image.');
        }
        return ['mime'=>$mime,'extension'=>$extensions[$mime]];
    }
}
