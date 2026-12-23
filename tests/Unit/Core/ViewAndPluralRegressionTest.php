<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Ui;

use Forwext\Core\Ui\ViewRenderer;
use Forwext\Core\I18n\Translator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewAndPluralRegressionTest extends TestCase
{
    public function testThemeOverridesFallBackAndEscape(): void
    {
        $root = sys_get_temp_dir() . '/forwext-view-' . bin2hex(random_bytes(8));
        mkdir($root . '/default', 0755, true);
        mkdir($root . '/theme', 0755, true);
        file_put_contents($root . '/default/card.php', '<?= $e($name) ?>');
        file_put_contents($root . '/default/fallback.php', 'fallback');
        file_put_contents($root . '/theme/card.php', 'theme:<?= $e($name) ?>');
        try {
            $renderer = new ViewRenderer($root . '/default', $root . '/theme');
            self::assertSame('theme:&lt;x&gt;', $renderer->render('card', ['name' => '<x>']));
            self::assertSame('fallback', $renderer->render('fallback'));
            $this->expectException(\InvalidArgumentException::class);
            $renderer->render('../card');
        } finally {
            unlink($root . '/default/card.php');
            unlink($root . '/default/fallback.php');
            unlink($root . '/theme/card.php');
            rmdir($root . '/default');
            rmdir($root . '/theme');
            rmdir($root);
        }
    }

    public function testPluralUsesCountAndLocale(): void
    {
        $root = sys_get_temp_dir() . '/forwext-lang-' . bin2hex(random_bytes(8));
        mkdir($root . '/tr', 0755, true);
        mkdir($root . '/en', 0755, true);
        file_put_contents($root . '/tr/test.php', "<?php return ['items.one'=>'{count} öğe', 'items.other'=>'{count} öğe'];");
        file_put_contents($root . '/en/test.php', "<?php return ['items.one'=>'{count} item', 'items.other'=>'{count} items'];");
        try {
            $translator = new Translator($root);
            self::assertSame('1 item', $translator->plural('test', 'items', 1, locale: 'en'));
            self::assertSame('0 items', $translator->plural('test', 'items', 0, locale: 'en'));
            self::assertSame('2 öğe', $translator->plural('test', 'items', 2));
        } finally {
            unlink($root . '/tr/test.php');
            unlink($root . '/en/test.php');
            rmdir($root . '/tr');
            rmdir($root . '/en');
            rmdir($root);
        }
    }
}
