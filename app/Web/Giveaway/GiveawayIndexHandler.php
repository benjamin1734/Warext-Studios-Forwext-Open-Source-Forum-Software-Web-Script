<?php

declare(strict_types=1);

namespace Forwext\App\Web\Giveaway;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Giveaway\GiveawayService;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final readonly class GiveawayIndexHandler implements RequestHandlerInterface
{
    public function __construct(
        private GiveawayService $giveaways,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(GiveawayHtml::authenticationRequired($this->basePath), 401)
                ->withHeader('Cache-Control', 'private, no-store');
        }

        try {
            $filter = $request->query()['state'] ?? 'all';
            if (!is_string($filter) || !in_array($filter, ['all','active','completed'], true)) {
                $filter = 'all';
            }
            return Response::html(GiveawayHtml::index(
                $this->giveaways->visible($actor, 100),
                $this->basePath,
                $this->giveaways->canCreate($actor),
                $filter,
            ))->withHeader('Cache-Control', 'private, no-store');
        } catch (PermissionDeniedException) {
            return Response::html(GiveawayHtml::permissionDenied($this->basePath), 403)
                ->withHeader('Cache-Control', 'private, no-store');
        }
    }
}
