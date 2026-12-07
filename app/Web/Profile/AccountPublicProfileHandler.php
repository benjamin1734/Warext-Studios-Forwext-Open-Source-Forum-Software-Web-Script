<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Routing\BasePath;

final readonly class AccountPublicProfileHandler implements RequestHandlerInterface
{
    public function __construct(
        private UserRepository $users,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {}

    public function handle(Request $request): Response
    {
        $viewerId = $this->viewers->resolve($request);
        if ($viewerId === null) return Response::redirect($this->basePath->prepend('/login'), 302);
        $user = $this->users->find($viewerId);
        if ($user === null) return Response::text('Not Found', 404);
        return Response::redirect($this->basePath->prepend('/members/' . rawurlencode($user->username()->display())), 302)
            ->withHeader('Cache-Control', 'private, no-store');
    }
}
