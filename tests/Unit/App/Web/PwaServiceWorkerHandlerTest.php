<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use Forwext\App\Web\PwaServiceWorkerHandler;
use Forwext\Core\Http\HeaderBag;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Request;
use Forwext\Core\Routing\BasePath;
use PHPUnit\Framework\TestCase;

final class PwaServiceWorkerHandlerTest extends TestCase
{
    public function testWorkerHasCorrectMimeScopeAndRevalidation(): void
    {
        $handler = new PwaServiceWorkerHandler(dirname(__DIR__, 4) . '/public/sw.js', new BasePath('/community'));
        $response = $handler->handle(new Request(HttpMethod::Get, '/community/sw.js'));
        self::assertSame(200, $response->status());
        self::assertSame('application/javascript; charset=utf-8', $response->headers()->first('Content-Type'));
        self::assertSame('/community/', $response->headers()->first('Service-Worker-Allowed'));
        self::assertStringContainsString("addEventListener('install'", $response->body());
        $etag = $response->headers()->first('ETag');
        self::assertNotNull($etag);
        $cached = $handler->handle(new Request(HttpMethod::Get, '/community/sw.js', new HeaderBag(['If-None-Match' => 'W/' . $etag])));
        self::assertSame(304, $cached->status());
        self::assertSame('', $cached->body());
    }

    public function testChangedGeneratedAssetInvalidatesItsValidator(): void
    {
        $request = new Request(HttpMethod::Get, '/site-background.css');
        $first = \Forwext\Core\Http\ConditionalAssetResponse::create($request, 'body{color:red}', 'text/css', 'public, max-age=60');
        $conditional = new Request(HttpMethod::Get, '/site-background.css', new HeaderBag(['If-None-Match' => $first->headers()->first('ETag')]));
        $unchanged = \Forwext\Core\Http\ConditionalAssetResponse::create($conditional, 'body{color:red}', 'text/css', 'public, max-age=60');
        $changed = \Forwext\Core\Http\ConditionalAssetResponse::create($conditional, 'body{color:blue}', 'text/css', 'public, max-age=60');
        self::assertSame(304, $unchanged->status());
        self::assertSame(200, $changed->status());
        self::assertNotSame($first->headers()->first('ETag'), $changed->headers()->first('ETag'));
    }

    public function testMissingWorkerFailsWithoutCaching(): void
    {
        $handler = new PwaServiceWorkerHandler(__DIR__ . '/missing-worker.js', new BasePath());
        $response = $handler->handle(new Request(HttpMethod::Get, '/sw.js'));
        self::assertSame(503, $response->status());
        self::assertSame('no-store', $response->headers()->first('Cache-Control'));
    }
}
