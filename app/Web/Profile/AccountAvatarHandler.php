<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Http\HeaderBag;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Profile\ProfileMediaKind;
use Forwext\Core\Profile\ProfileMediaService;
use Forwext\Core\Profile\ProfileException;
use Forwext\Core\Storage\StorageException;

final readonly class AccountAvatarHandler implements RequestHandlerInterface
{
    public function __construct(
        private UserRepository $users,
        private ProfileMediaService $media,
        private ProfileViewerResolver $viewers,
    ) {}

    public function handle(Request $request): Response
    {
        $viewerId = $this->viewers->resolve($request);
        if ($viewerId === null) return Response::text('Not Found', 404);
        $user = $this->users->find($viewerId);
        try {
            $avatar = $user === null ? null : $this->media->read($viewerId, $viewerId, ProfileMediaKind::Avatar);
        } catch (StorageException|ProfileException) {
            // Keep the signed-in navigation usable when a stored avatar object is
            // missing or damaged; the generated initial below remains a safe
            // visual fallback.
            $avatar = null;
        }
        if ($avatar !== null) {
            return new Response($avatar->contents, 200, new HeaderBag([
                'Content-Type' => $avatar->contentType,
                'Content-Length' => (string) strlen($avatar->contents),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]));
        }

        $name = $user?->username()->display() ?? '?';
        $initial = preg_match('/^./us', $name, $matches) === 1 ? $matches[0] : '?';
        $initial = htmlspecialchars($initial, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        $fallback = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" rx="20" fill="#dff0e6"/><text x="20" y="21" text-anchor="middle" dominant-baseline="central" font-family="system-ui,sans-serif" font-size="20" font-weight="750" fill="#16804d">' . $initial . '</text></svg>';
        return new Response($fallback, 200, new HeaderBag([
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }
}
