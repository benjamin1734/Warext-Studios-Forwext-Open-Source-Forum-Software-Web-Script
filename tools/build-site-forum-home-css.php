<?php

declare(strict_types=1);

/**
 * Build a smaller forum-home stylesheet. Preserve rule order and all shared
 * selectors. Only omit rules whose every selector starts with a detail-page
 * class. Conditional groups are processed recursively.
 */
function forumHomeStylesheet(string $css): string
{
    $depth = 0;
    $start = 0;
    $opening = null;
    $quote = null;
    $comment = false;
    $escaped = false;
    $changes = [];
    $length = strlen($css);
    for ($i = 0; $i < $length; $i++) {
        $char = $css[$i];
        $pair = substr($css, $i, 2);
        if ($comment) {
            if ($pair === '*/') { $comment = false; $i++; }
        } elseif ($quote !== null) {
            if ($escaped) $escaped = false;
            elseif ($char === chr(92)) $escaped = true;
            elseif ($char === $quote) $quote = null;
        } elseif ($pair === '/*') {
            $comment = true;
            $i++;
        } elseif ($char === '"' || $char === "'") {
            $quote = $char;
        } elseif ($char === '{') {
            if ($depth === 0) $opening = $i;
            $depth++;
        } elseif ($char === '}' && --$depth === 0) {
            if ($opening !== null) {
                $selector = substr($css, $start, $opening - $start);
                $selector = trim(preg_replace('~^\s*(?:/\*.*?\*/\s*)*~s', '', $selector) ?? $selector);
                if (preg_match('/^@(media|supports|container)\b/i', $selector)) {
                    $body = substr($css, $opening + 1, $i - $opening - 1);
                    $updated = forumHomeStylesheet($body);
                    if ($updated !== $body) $changes[] = [$opening + 1, strlen($body), $updated];
                } elseif ($selector !== '' && $selector[0] === '.') {
                    $detailOnly = true;
                    foreach (explode(',', $selector) as $part) {
                        if (!preg_match('/^\.(?:market-|marketplace-|minecraft-|store-product-|store-order-|admin-|acp-|thread-post-|thread-view-|thread-quick-reply-|thread-pagination-|forum-thread-|forum-view-|account-dashboard-)[a-zA-Z0-9_-]+/', trim($part))) {
                            $detailOnly = false;
                            break;
                        }
                    }
                    if ($detailOnly) $changes[] = [$start, $i + 1 - $start, ''];
                }
            }
            $start = $i + 1;
            $opening = null;
        }
    }
    if ($depth !== 0 || $quote !== null || $comment) throw new RuntimeException('Unbalanced stylesheet.');
    foreach (array_reverse($changes) as [$offset, $size, $replacement]) {
        $css = substr_replace($css, $replacement, $offset, $size);
    }
    return $css;
}
