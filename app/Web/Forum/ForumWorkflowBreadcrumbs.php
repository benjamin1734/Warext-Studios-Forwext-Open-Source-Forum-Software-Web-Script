<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use Forwext\Core\Ui\Breadcrumb\BreadcrumbItem;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;

final class ForumWorkflowBreadcrumbs
{
    public static function trail(string $sectionLabel, string $sectionPath, string $pageLabel): BreadcrumbTrail
    {
        return new BreadcrumbTrail([
            new BreadcrumbItem('Ana Sayfa', '/'),
            new BreadcrumbItem($sectionLabel, $sectionPath),
            new BreadcrumbItem($pageLabel),
        ]);
    }
}
