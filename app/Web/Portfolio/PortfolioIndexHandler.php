<?php

declare(strict_types=1);

namespace Forwext\App\Web\Portfolio;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Portfolio\PortfolioService;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final readonly class PortfolioIndexHandler implements RequestHandlerInterface
{
    public function __construct(
        private PortfolioService $portfolio,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        try {
            $categories = $this->portfolio->categories();
            $query = $request->query();
            $category = $query['category'] ?? null;
            $category = is_string($category) && $category !== '' ? $category : null;
            if ($category !== null) {
                $known = false;
                foreach ($categories as $candidate) {
                    if ($candidate->key === $category) {
                        $known = true;
                        break;
                    }
                }
                if (!$known) {
                    $category = null;
                }
            }
            $featuredOnly = ($query['featured'] ?? null) === '1';
            $search = $query['q'] ?? '';
            $search = is_string($search)
                ? trim(function_exists('mb_substr') ? mb_substr($search, 0, 100) : substr($search, 0, 100))
                : '';
            $sort = $query['sort'] ?? 'newest';
            $sort = is_string($sort) && in_array($sort, ['newest', 'oldest', 'title'], true) ? $sort : 'newest';
            $view = $query['view'] ?? 'grid';
            $view = is_string($view) && in_array($view, ['grid', 'list'], true) ? $view : 'grid';
            $pageInput = $query['page'] ?? 1;
            $page = is_string($pageInput) || is_int($pageInput)
                ? filter_var($pageInput, FILTER_VALIDATE_INT)
                : false;
            $page = is_int($page) ? max(1, min(1000, $page)) : 1;

            $projects = $this->portfolio->projects($actor, null, false, 100);
            return Response::html(PortfolioHtml::index(
                $projects,
                $categories,
                $this->basePath,
                $actor !== null,
                $actor !== null && $this->portfolio->canCreate($actor),
                $category,
                $featuredOnly,
                $search,
                $sort,
                $view,
                $page,
            ))->withHeader('Cache-Control', $actor === null ? 'public, max-age=60' : 'private, no-store');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }
    }
}
