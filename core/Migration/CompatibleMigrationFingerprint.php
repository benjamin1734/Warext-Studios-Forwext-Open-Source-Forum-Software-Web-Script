<?php

declare(strict_types=1);

namespace Forwext\Core\Migration;

interface CompatibleMigrationFingerprint
{
    /** @return list<string> */
    public function compatibleFingerprints(): array;
}
