<?php

declare(strict_types=1);

namespace Forwext\App\Web\PublicReference;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\RoutingErrorResponder;

final readonly class PublicRoutingErrorResponder implements RoutingErrorResponder
{
    public function __construct(private BasePath $basePath = new BasePath())
    {
    }

    public function notFound(Request $request, ?string $relativePath): Response
    {
        return $this->page(
            'Sayfa bulunamadı',
            'Aradığın sayfa bulunamadı.',
            'Bağlantı değişmiş veya içerik kaldırılmış olabilir. Forumlara göz atabilir ya da ana sayfaya dönebilirsin.',
            404,
        );
    }

    public function methodNotAllowed(Request $request, string $relativePath, array $allowedMethods): Response
    {
        return $this->page(
            'İşlem desteklenmiyor',
            'Bu işlem burada kullanılamıyor.',
            'İstek yöntemi bu sayfayla uyumlu değil. Ana sayfaya dönebilir veya forumlara göz atabilirsin.',
            405,
        )->withHeader('Allow', implode(', ', $allowedMethods));
    }

    private function page(string $title, string $heading, string $message, int $status): Response
    {
        $home = self::escape($this->basePath->prepend('/'));
        $forums = self::escape($this->basePath->prepend('/forums'));
        $content = '<section class="site-not-found" aria-labelledby="site-error-title">'
            . '<div class="site-not-found__code" aria-hidden="true">' . $status . '</div>'
            . '<div class="site-not-found__body"><span class="forum-eyebrow">FORWEXT · BİLGİ</span>'
            . '<h1 id="site-error-title">' . self::escape($heading) . '</h1>'
            . '<p>' . self::escape($message) . '</p>'
            . '<div class="site-not-found__actions">'
            . '<a class="fx-btn fx-btn--primary" href="' . $home . '">Ana sayfaya dön</a>'
            . '<a class="fx-btn" href="' . $forums . '">Forumlara göz at</a>'
            . '</div></div></section>';

        return Response::html(ProfileHtml::page($title, $content, $this->basePath), $status)
            ->withHeader('Cache-Control', 'no-store');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
