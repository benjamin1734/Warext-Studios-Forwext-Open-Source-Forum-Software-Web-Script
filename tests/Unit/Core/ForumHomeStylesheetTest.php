<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/tools/build-site-forum-home-css.php';

final class ForumHomeStylesheetTest extends TestCase
{
    public function testOnlyExclusiveRulesAreRemovedInOrder(): void
    {
        $input = '.market-card{color:red}.shared,.market-card{color:blue}'
            . '@media(max-width:600px){.minecraft-card{display:none}.home{color:green}}'
            . '.home{color:black}';
        self::assertSame(
            '.shared,.market-card{color:blue}@media(max-width:600px){.home{color:green}}.home{color:black}',
            forumHomeStylesheet($input),
        );
    }
}
