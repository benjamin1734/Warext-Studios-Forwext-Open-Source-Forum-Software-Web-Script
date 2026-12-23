<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class ForumHomeStylesheetTest extends TestCase
{
    public function testOnlyDedicatedPageSelectorsAreRemoved(): void
    {
        require_once dirname(__DIR__, 3) . '/tools/build-site-forum-home-css.php';
        $css = '.thread-post-author{color:red}.forum-node{color:blue}'
            . '.admin-title,.forum-node{color:green}'
            . '@media(max-width:760px){.acp-app-sidebar{display:block}.forum-node{display:grid}}';

        $result = forumHomeStylesheet($css);

        self::assertStringNotContainsString('.thread-post-author{', $result);
        self::assertStringNotContainsString('.acp-app-sidebar{', $result);
        self::assertStringContainsString('.forum-node{color:blue}', $result);
        self::assertStringContainsString('.admin-title,.forum-node{color:green}', $result);
        self::assertStringContainsString('.forum-node{display:grid}', $result);
    }
}