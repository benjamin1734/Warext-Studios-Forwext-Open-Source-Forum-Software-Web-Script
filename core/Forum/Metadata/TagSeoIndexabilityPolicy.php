<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Metadata;

/** Keeps ACP status, page metadata, and sitemap eligibility on one rule. */
final class TagSeoIndexabilityPolicy
{
    public const MINIMUM_INTRO_WORDS = 1000;

    public static function allowsIndexing(bool $requested, string $title, string $description, string $intro): bool
    {
        return $requested
            && trim($title) !== ''
            && trim($description) !== ''
            && trim($intro) !== ''
            && self::wordCount($intro) >= self::MINIMUM_INTRO_WORDS;
    }

    public static function wordCount(string $text): int
    {
        preg_match_all('/[\p{L}\p{N}]+(?:[’\'-][\p{L}\p{N}]+)*/u', $text, $matches);
        return count($matches[0] ?? []);
    }
}
