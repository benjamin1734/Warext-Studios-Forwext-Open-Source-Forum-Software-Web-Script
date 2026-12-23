<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\App\Web\Profile;

use Forwext\App\Web\Profile\SiteLanguage;
use PHPUnit\Framework\TestCase;

final class CountLabelTest extends TestCase
{
    public function testFaqCountsUseLocaleSpecificForms(): void
    {
        self::assertSame('1 soru', SiteLanguage::countLabel('faq.questions', 1, 'tr'));
        self::assertSame('2 soru', SiteLanguage::countLabel('faq.questions', 2, 'tr'));
        self::assertSame('1 question', SiteLanguage::countLabel('faq.questions', 1, 'en'));
        self::assertSame('0 questions', SiteLanguage::countLabel('faq.questions', 0, 'en'));
        self::assertSame('2 articles', SiteLanguage::countLabel('faq.articles', 2, 'en'));
    }
}