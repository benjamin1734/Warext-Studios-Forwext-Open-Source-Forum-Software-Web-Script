<?php

declare(strict_types=1);

namespace Forwext\Core\Http\Error;

final class ErrorPage
{
    public static function forbidden(
        string $homePath = '/',
        string $accountPath = '/account',
        string $language = 'tr',
    ): string
    {
        $safeHome = htmlspecialchars($homePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeAccount = htmlspecialchars($accountPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $english = $language === 'en';
        $themeAttribute = self::themeAttributes();
        $themeStyles = self::themeStyles();

        return '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"' . $themeAttribute . '><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . ($english ? 'Forwext · Access required' : 'Forwext · Erişim izni gerekli') . '</title>'
            . '<style>:root{color-scheme:light}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;'
            . 'padding:24px;background:#f3f7f4;color:#21342a;font:15px/1.55 system-ui,-apple-system,Segoe UI,sans-serif}'
            . '.card{width:min(540px,100%);padding:26px;border:1px solid #dce8df;border-radius:16px;background:#fff;'
            . 'box-shadow:0 22px 65px rgba(20,55,34,.12)}.brand{display:flex;align-items:center;gap:10px;margin-bottom:22px;font-weight:850}'
            . '.mark{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#168b55;color:#fff;font-weight:950}'
            . '.eyebrow{color:#168b55;font-size:11px;font-weight:850;letter-spacing:.08em}h1{margin:4px 0 8px;font-size:25px;line-height:1.2}'
            . 'p{margin:0;color:#66786d}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:18px}.actions a{min-height:40px;display:inline-flex;'
            . 'align-items:center;padding:8px 13px;border:1px solid #dce8df;border-radius:9px;color:#284334;text-decoration:none;font-weight:750}'
            . '.actions a:first-child{border-color:#168b55;background:#168b55;color:#fff}</style>'
            . $themeStyles . '</head><body><main class="card" role="alert"><div class="brand"><span class="mark" aria-hidden="true">F</span>'
            . '<span>Forwext</span></div><span class="eyebrow">' . ($english ? 'ACCESS CONTROL' : 'ERİŞİM KONTROLÜ') . '</span>'
            . '<h1>' . ($english ? 'You do not have permission to view this page' : 'Bu sayfaya erişim iznin yok') . '</h1>'
            . '<p>' . ($english
                ? 'Your account role or group permissions do not allow this action. Contact a community administrator if you need access.'
                : 'Hesabının rolü veya grup izinleri bu işlemi kapsamıyor. Gerekli erişim için topluluk yöneticisine başvurabilirsin.') . '</p>'
            . '<div class="actions"><a href="' . $safeHome . '">' . ($english ? 'Return home' : 'Ana sayfaya dön') . '</a>'
            . '<a href="' . $safeAccount . '">' . ($english ? 'My account' : 'Hesabım') . '</a></div>'
            . '</main></body></html>';
    }

    public static function render(string $reference, string $homePath = '/', string $language = 'tr'): string
    {
        $safeReference = htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeHome = htmlspecialchars($homePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $english = $language === 'en';
        $themeAttribute = self::themeAttributes();
        $themeStyles = self::themeStyles();

        return '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"' . $themeAttribute . '><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . ($english ? 'Forwext · Request failed' : 'Forwext · İstek tamamlanamadı') . '</title>'
            . '<style>:root{color-scheme:light}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;'
            . 'padding:24px;background:#f3f7f4;color:#21342a;font:15px/1.55 system-ui,-apple-system,Segoe UI,sans-serif}'
            . '.error-card{width:min(560px,100%);padding:26px;border:1px solid #dce8df;border-radius:16px;background:#fff;'
            . 'box-shadow:0 22px 65px rgba(20,55,34,.12)}.brand{display:flex;align-items:center;gap:10px;margin-bottom:24px;'
            . 'font-weight:850}.mark{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#168b55;'
            . 'color:#fff;font-weight:950}.eyebrow{color:#168b55;font-size:11px;font-weight:850;letter-spacing:.08em}'
            . 'h1{margin:4px 0 8px;font-size:25px;line-height:1.2}p{margin:0;color:#66786d}.reference{margin-top:18px;'
            . 'padding:10px 12px;border:1px solid #e1e9e3;border-radius:9px;background:#f7faf8;color:#53665a;font:12px/1.5 ui-monospace,monospace;'
            . 'overflow-wrap:anywhere}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:18px}.actions a{min-height:40px;display:inline-flex;'
            . 'align-items:center;padding:8px 13px;border:1px solid #dce8df;border-radius:9px;color:#284334;text-decoration:none;font-weight:750}'
            . '.actions a:first-child{border-color:#168b55;background:#168b55;color:#fff}@media(max-width:520px){.error-card{padding:20px}}</style>'
            . $themeStyles . '</head><body><main class="error-card" role="alert"><div class="brand"><span class="mark" aria-hidden="true">F</span>'
            . '<span>Forwext</span></div><span class="eyebrow">' . ($english ? 'SERVER ERROR' : 'SUNUCU HATASI') . '</span>'
            . '<h1>' . ($english ? 'The request could not be completed' : 'İstek tamamlanamadı') . '</h1>'
            . '<p>' . ($english
                ? 'An unexpected error occurred. You can try again or return to the home page.'
                : 'Bu işlem sırasında beklenmeyen bir hata oluştu. Tekrar deneyebilir veya ana sayfaya dönebilirsin.') . '</p>'
            . '<div class="reference"><strong>' . ($english ? 'Reference:' : 'Referans:') . '</strong> ' . $safeReference . '</div>'
            . '<div class="actions"><a href="' . $safeHome . '">' . ($english ? 'Return home' : 'Ana sayfaya dön') . '</a>'
            . '<a href="">' . ($english ? 'Try again' : 'Tekrar dene') . '</a></div></main></body></html>';
    }

    private static function themeAttributes(): string
    {
        $saved = $_COOKIE['forwext_theme'] ?? 'system';
        $preference = in_array($saved, ['light', 'dark', 'system'], true) ? $saved : 'system';
        $resolved = $preference === 'dark' ? 'dark' : 'light';
        return ' data-forwext-theme="' . $resolved . '" data-forwext-theme-preference="' . $preference . '"';
    }

    private static function themeStyles(): string
    {
        $saved = $_COOKIE['forwext_theme'] ?? 'system';
        $preference = in_array($saved, ['light', 'dark', 'system'], true) ? $saved : 'system';
        if ($preference === 'light') {
            return '';
        }
        $css = ':root{color-scheme:dark}body{background:#080d0a;color:#edf4ef}'
            . '.card,.error-card{border-color:#293a30;background:#111713;box-shadow:0 22px 65px rgba(0,0,0,.3)}'
            . 'p{color:#a7b5ab}.reference{border-color:#34463a;background:#18221b;color:#c0cec4}'
            . '.actions a{border-color:#34463a;color:#e4eee7}';
        return $preference === 'dark'
            ? '<style>' . $css . '</style>'
            : '<style>@media(prefers-color-scheme:dark){' . $css . '}</style>';
    }
}
