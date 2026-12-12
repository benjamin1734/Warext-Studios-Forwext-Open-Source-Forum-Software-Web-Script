<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use PHPUnit\Framework\TestCase;

final class FrontendPrimitiveCssTest extends TestCase
{
    public function testSharedPrimitiveStylesAreIncludedInTheGeneratedSiteBundle(): void
    {
        $root = dirname(__DIR__, 4);
        $bundle = (string) file_get_contents($root . '/public/assets/site-core.css');

        foreach ([
            '.card{', '.empty{', '.surface-panel{', '.fx-btn{',
            '.thread-badge{', '.pagination{',
        ] as $selector) {
            self::assertStringContainsString($selector, $bundle, $selector . ' must be present in the shipped stylesheet.');
        }
        self::assertStringContainsString('/* Source: site-components.css */', $bundle);
        self::assertSame(substr_count($bundle, '{'), substr_count($bundle, '}'));
    }
}
