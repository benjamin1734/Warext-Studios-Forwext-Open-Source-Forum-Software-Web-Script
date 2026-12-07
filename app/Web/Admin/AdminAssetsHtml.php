<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use Forwext\App\Web\AssetUrl;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final class AdminAssetsHtml
{
    public static function breadcrumbTrail(string $label, ?string $sectionLabel = null): BreadcrumbTrail
    {
        $items = [
            new BreadcrumbItem('Yönetim paneli', '/admin'),
        ];
        if ($sectionLabel !== null && trim($sectionLabel) !== '') {
            $items[] = new BreadcrumbItem(trim($sectionLabel), '/admin');
        }
        $items[] = new BreadcrumbItem($label);

        return new BreadcrumbTrail($items);
    }

    public static function staffWorkflowBreadcrumbTrail(
        string $sectionLabel,
        string $sectionPath,
        string $pageLabel,
    ): BreadcrumbTrail {
        return new BreadcrumbTrail([
            new BreadcrumbItem('Yönetim paneli', '/admin'),
            new BreadcrumbItem($sectionLabel, $sectionPath),
            new BreadcrumbItem($pageLabel),
        ]);
    }

    public static function headAssets(BasePath $basePath): string
    {
        $href = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/admin.css'));

        $script = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/admin-navigation.js'));

        $formSafetyScript = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/admin-form-safety.js'));

        $rolePreviewScript = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/role-appearance-preview.js'));
        $rolePresetScript = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/admin-role-presets.js'));
        $tagSeoScript = ProfileHtml::escape(AssetUrl::versioned($basePath, 'assets/admin-tag-seo.js'));

        return '<link rel="stylesheet" href="' . $href . '">'
            . '<script src="' . $script . '" defer></script>'
            . '<script src="' . $formSafetyScript . '" defer></script>'
            . '<script src="' . $rolePreviewScript . '" defer></script>'
            . '<script src="' . $rolePresetScript . '" defer></script>'
            . '<script src="' . $tagSeoScript . '" defer></script>';
    }
}
