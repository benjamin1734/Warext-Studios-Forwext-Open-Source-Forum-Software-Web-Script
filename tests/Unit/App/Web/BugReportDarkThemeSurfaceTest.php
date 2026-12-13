<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web;

use Forwext\App\Web\Bug\BugReportFormHtml;
use Forwext\Core\Routing\BasePath;
use PHPUnit\Framework\TestCase;

final class BugReportDarkThemeSurfaceTest extends TestCase
{
    public function testEmbeddedReportFormKeepsDarkThemeAndAccessibleDarkControls(): void
    {
        $html = BugReportFormHtml::page(
            [],
            'csrf-token',
            new BasePath('/forum'),
            panel: true,
            theme: 'dark',
        );
        $css = (string) file_get_contents(dirname(__DIR__, 4) . '/public/assets/site-dark.css');

        self::assertStringContainsString('data-forwext-theme="dark"', $html);
        self::assertStringContainsString('class="bug-report-panel-document"', $html);
        self::assertStringContainsString('/forum/assets/site-core.css', $html);
        self::assertStringNotContainsString('/forum/assets/site-base.css', $html);
        self::assertStringNotContainsString('/forum/assets/site-dark.css', $html);
        self::assertStringContainsString('body.bug-report-panel-document', $css);
        self::assertStringContainsString('background-color:#0c0e0d!important', $css);
        self::assertStringContainsString('font-family:system-ui,-apple-system,"Segoe UI",sans-serif!important', $css);
    }
}
