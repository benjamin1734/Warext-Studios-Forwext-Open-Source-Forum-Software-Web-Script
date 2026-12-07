<?php

declare(strict_types=1);

namespace Forwext\App\Web\Support;

use Forwext\App\Web\Forum\ForumWorkflowBreadcrumbs;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final class SupportFlowStatusHtml
{
    public static function authenticationRequired(BasePath $basePath, string $title, string $message): Response
    {
        $body = '<section class="discovery-page"><div class="surface-panel surface-empty">'
            . '<span class="forum-eyebrow">HESAP</span><h1>Oturum gerekli</h1><p>'
            . ProfileHtml::escape($message) . '</p><div class="surface-empty-actions">'
            . '<a class="fx-btn fx-btn--primary" href="' . ProfileHtml::escape($basePath->prepend('/login'))
            . '">Giriş yap</a><a class="fx-btn" href="' . ProfileHtml::escape($basePath->prepend('/register'))
            . '">Kayıt ol</a></div></div></section>';

        return Response::html(ProfileHtml::page(
            $title,
            $body,
            $basePath,
            breadcrumbs: ForumWorkflowBreadcrumbs::trail('Yardım Merkezi', '/help', $title),
        ), 401)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }

    public static function response(
        BasePath $basePath,
        int $status,
        string $title,
        string $message,
        string $returnPath,
        string $returnLabel,
        ?int $retryAfter = null,
    ): Response {
        $body = '<section class="discovery-page"><header class="surface-head"><div>'
            . '<span class="forum-eyebrow">YARDIM MERKEZİ</span><h1>' . ProfileHtml::escape($title) . '</h1>'
            . '<p>' . ProfileHtml::escape($message) . '</p></div>'
            . '<a class="fx-btn fx-btn--primary" href="' . ProfileHtml::escape($basePath->prepend($returnPath)) . '">'
            . ProfileHtml::escape($returnLabel) . '</a></header></section>';
        $response = Response::html(ProfileHtml::page(
            $title,
            $body,
            $basePath,
            breadcrumbs: ForumWorkflowBreadcrumbs::trail('Yardım Merkezi', '/help', $title),
            authenticated: true,
        ), $status)
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');

        if ($retryAfter !== null) {
            $response = $response->withHeader('Retry-After', (string) max(1, $retryAfter));
        }

        return $response;
    }
}
