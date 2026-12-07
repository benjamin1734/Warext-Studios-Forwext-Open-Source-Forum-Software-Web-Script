<?php

declare(strict_types=1);

namespace Forwext\Core\CommunityGroup;

final readonly class CommunityGroupCover
{
    public function __construct(public string $contents, public string $contentType)
    {
    }
}
