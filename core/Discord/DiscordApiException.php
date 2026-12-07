<?php

declare(strict_types=1);

namespace Forwext\Core\Discord;

use RuntimeException;

final class DiscordApiException extends RuntimeException
{
    public function __construct(public readonly int $httpStatus, string $message)
    {
        parent::__construct($message);
    }
}
