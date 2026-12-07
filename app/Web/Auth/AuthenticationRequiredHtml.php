<?php

declare(strict_types=1);

namespace Forwext\App\Web\Auth;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;

final class AuthenticationRequiredHtml
{
    public static function page(string $title, string $description, BasePath $basePath): string
    {
        $body = '<section class="auth-required-page discovery-page"><div class="surface-panel surface-empty">'
            . '<span class="forum-eyebrow">HESAP</span><h1>Oturum gerekli</h1><p>'
            . self::e($description) . '</p><div class="surface-empty-actions">'
            . '<a class="fx-btn fx-btn--primary" href="' . self::e($basePath->prepend('/login'))
            . '">Giriş yap</a><a class="fx-btn" href="' . self::e($basePath->prepend('/register'))
            . '">Kayıt ol</a></div></div></section>';

        return ProfileHtml::page($title, $body, $basePath);
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
