<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web\Profile;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use PHPUnit\Framework\TestCase;

final class ProfileHtmlBugReportLinkTest extends TestCase
{
    public function testAuthenticatedPagesExposeGlobalBugReportAction(): void
    {
        $html = ProfileHtml::page('Test', '<p>Body</p>', new BasePath('/community'), authenticated:true);

        self::assertStringContainsString('data-bug-report-link', $html);
        self::assertStringContainsString('/community/bugs/report', $html);
        self::assertStringContainsString('/community/assets/bug-report-link.js', $html);
        self::assertStringContainsString('/community/assets/site-core.css', $html);
        self::assertStringNotContainsString('/community/assets/site-shell.css', $html);
        self::assertMatchesRegularExpression('/aria-label="(?:Hata bildir|Report a bug)"/', $html);
        self::assertStringContainsString('<svg', $html);
        self::assertStringNotContainsString('>Hata bildir</a>', $html);
        self::assertStringContainsString('data-nav-key="bugs.mine"', $html);
    }

    public function testAnonymousPagesDoNotExposeBugReportAction(): void
    {
        $html = ProfileHtml::page('Test', '<p>Body</p>', new BasePath('/community'), authenticated:false);

        self::assertStringNotContainsString('data-bug-report-link', $html);
        self::assertStringNotContainsString('data-nav-key="bugs.mine"', $html);
    }
}
