<?php

declare(strict_types=1);

namespace Forwext\Core\Moderation\Workspace;

use InvalidArgumentException;

final readonly class ModerationWorkspaceSnapshot
{
    /**
     * @param array<string, int> $counts
     * @param array<string, list<ModerationWorkspaceItem>> $items
     * @param list<ModerationWorkspaceSection> $visibleSections
     */
    public function __construct(
        public array $counts,
        public array $items,
        public array $visibleSections,
    ) {
        foreach (ModerationWorkspaceSection::cases() as $section) {
            if (!array_key_exists($section->value, $this->counts)
                || !array_key_exists($section->value, $this->items)
                || $this->counts[$section->value] < 0
            ) {
                throw new InvalidArgumentException('Moderation workspace snapshot is incomplete.');
            }
        }
        foreach ($this->visibleSections as $section) {
            if (!$section instanceof ModerationWorkspaceSection) {
                throw new InvalidArgumentException('Moderation workspace visible-section list is invalid.');
            }
        }
        if (count($this->visibleSections) !== count(array_unique(array_map(
            static fn (ModerationWorkspaceSection $section): string => $section->value,
            $this->visibleSections,
        )))) {
            throw new InvalidArgumentException('Moderation workspace visible sections must be unique.');
        }
    }

    public function count(ModerationWorkspaceSection $section): int
    {
        return $this->counts[$section->value];
    }

    /** @return list<ModerationWorkspaceItem> */
    public function itemsFor(ModerationWorkspaceSection $section): array
    {
        return $this->items[$section->value];
    }
}
