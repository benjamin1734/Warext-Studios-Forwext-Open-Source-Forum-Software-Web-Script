<?php

declare(strict_types=1);

namespace Forwext\App\Web\Auth;

use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Admin\AdminAssetsHtml;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final class StaffAccessDeniedResponse
{
    public static function create(BasePath $basePath, bool $hasAdminAccess, ?string $returnPath = null): Response
    {
        $safeThreadPath = is_string($returnPath)
            && preg_match('#^/threads/[a-f0-9]{32}$#D', $returnPath) === 1;
        $returnPath = in_array($returnPath, ['/admin', '/moderation', '/'], true) || $safeThreadPath
            ? $returnPath
            : ($hasAdminAccess ? '/admin' : '/');
        $returnLabel = match ($returnPath) {
            '/admin' => 'Yönetim paneline dön',
            '/moderation' => 'Moderasyon merkezine dön',
            default => $safeThreadPath ? 'Konuya dön' : 'Ana sayfaya dön',
        };
        $content = '<section class="discovery-page"><header class="surface-head">'
            . '<div><span class="forum-eyebrow">YETKİ DENETİMİ</span>'
            . '<h1>Yetkiniz yok</h1>'
            . '<p>Bu alanı görüntülemek veya işlem yapmak için hesabınızda gerekli yetki bulunmuyor. Erişim gerekiyorsa yönetim ekibiyle iletişime geçin.</p></div>'
            . '<a class="fx-btn" href="' . ProfileHtml::escape($basePath->prepend($returnPath)) . '">'
            . $returnLabel
            . '</a></header></section>';
        $isAdminReturn = $hasAdminAccess && $returnPath === '/admin';
        $breadcrumbs = $isAdminReturn ? AdminAssetsHtml::breadcrumbTrail('Erişim reddedildi') : null;
        $assets = $isAdminReturn ? AdminAssetsHtml::headAssets($basePath) : '';

        return Response::html(ProfileHtml::page(
            'Yetkiniz yok',
            $content,
            $basePath,
            breadcrumbs: $breadcrumbs,
            authenticated: true,
            headAssets: $assets,
        ), 403)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }
}
