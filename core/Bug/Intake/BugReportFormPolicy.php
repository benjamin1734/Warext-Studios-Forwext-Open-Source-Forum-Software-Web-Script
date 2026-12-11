<?php

declare(strict_types=1);

namespace Forwext\Core\Bug\Intake;

use InvalidArgumentException;

final readonly class BugReportFormPolicy
{
    public const MAX_ATTACHMENT_BYTES = 2 * 1024 * 1024;

    public function __construct(
        public int $maxAttachments = 5,
        public int $maxFieldBytes = 10000,
        public int $maxAttachmentBytes = self::MAX_ATTACHMENT_BYTES,
    ) {
        if ($this->maxAttachments < 1 || $this->maxAttachments > 20 || $this->maxFieldBytes < 1
            || $this->maxAttachmentBytes < 1 || $this->maxAttachmentBytes > self::MAX_ATTACHMENT_BYTES
        ) {
            throw new InvalidArgumentException('Bug report form policy is invalid.');
        }
    }
}
