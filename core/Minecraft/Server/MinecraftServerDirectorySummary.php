<?php

declare(strict_types=1);

namespace Forwext\Core\Minecraft\Server;

use InvalidArgumentException;

final readonly class MinecraftServerDirectorySummary
{
    /** @param array<string,int> $editionCounts */
    public function __construct(
        public int $totalServers,
        public int $onlineServers,
        public int $knownOnlinePlayers,
        public array $editionCounts,
    ) {
        if ($this->totalServers < 0 || $this->onlineServers < 0 || $this->knownOnlinePlayers < 0
            || $this->onlineServers > $this->totalServers) {
            throw new InvalidArgumentException('Minecraft server directory summary is invalid.');
        }
        foreach (['java','bedrock','crossplay'] as $edition) {
            if (!isset($this->editionCounts[$edition]) || !is_int($this->editionCounts[$edition])
                || $this->editionCounts[$edition] < 0) {
                throw new InvalidArgumentException('Minecraft server edition summary is invalid.');
            }
        }
    }
}
