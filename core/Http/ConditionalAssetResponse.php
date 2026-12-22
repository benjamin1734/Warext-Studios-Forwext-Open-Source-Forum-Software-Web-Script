<?php

declare(strict_types=1);

namespace Forwext\Core\Http;

/** Content-addressed validators for publicly cacheable generated assets. */
final class ConditionalAssetResponse
{
    public static function create(Request $request, string $body, string $type, string $cacheControl): Response
    {
        $etag = '"' . hash('sha256', $body) . '"';
        $matches = false;
        foreach (explode(',', $request->headers()->line('If-None-Match') ?? '') as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/' . $etag) {
                $matches = true;
                break;
            }
        }
        $response = $matches ? new Response('', 304) : new Response($body);
        return $response->withHeader('Content-Type', $type)
            ->withHeader('Cache-Control', $cacheControl)
            ->withHeader('ETag', $etag)
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
