<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Domain\User\Username;
use Forwext\Core\Http\HeaderBag;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Profile\ProfileMediaKind;
use Forwext\Core\Profile\ProfileMediaService;
use Forwext\Core\Profile\ProfileException;
use Forwext\Core\Routing\Router;
use Forwext\Core\Storage\StorageException;
use InvalidArgumentException;

final readonly class ProfileMediaHandler implements RequestHandlerInterface
{
    public function __construct(
        private UserRepository $users,
        private ProfileMediaService $media,
        private ProfileViewerResolver $viewers,
        private ProfileMediaKind $kind,
    ) {
    }

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['username'] ?? null) : null;
        if (!is_string($value)) {
            return self::notFound();
        }

        try {
            $username = Username::fromString($value);
        } catch (InvalidArgumentException) {
            return self::notFound();
        }

        $user = $this->users->findByUsername($username);
        if ($user === null || $user->status() !== UserStatus::Active) {
            return self::notFound();
        }

        try {
            $media = $this->media->read($user->id(), $this->viewers->resolve($request), $this->kind);
        } catch (StorageException|ProfileException) {
            // Avatars are used in many shared UI surfaces. Keep those surfaces
            // complete if a stored object is missing or no longer decodes;
            // banners remain optional media and use a real 404 when unavailable.
            return $this->unavailableMedia($user->username()->display());
        }
        if ($media === null) {
            return $this->unavailableMedia($user->username()->display());
        }

        return new Response(
            $media->contents,
            200,
            new HeaderBag([
                'Content-Type' => $media->contentType,
                'Content-Length' => (string) strlen($media->contents),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]),
        );
    }

    private static function notFound(): Response
    {
        return Response::text('Not Found', 404)
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function unavailableMedia(string $username): Response
    {
        if ($this->kind !== ProfileMediaKind::Avatar) {
            return self::notFound();
        }

        return self::fallbackAvatar($username);
    }

    private static function fallbackAvatar(string $username): Response
    {
        $initial = preg_match('/^./us', $username, $matches) === 1 ? $matches[0] : '?';
        $initial = htmlspecialchars($initial, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40">'
            . '<rect width="40" height="40" rx="20" fill="#e8f2eb"/>'
            . '<text x="20" y="21" text-anchor="middle" dominant-baseline="central" '
            . 'font-family="system-ui,sans-serif" font-size="20" font-weight="750" fill="#147648">'
            . $initial . '</text></svg>';

        return new Response($svg, 200, new HeaderBag([
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Length' => (string) strlen($svg),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }
}
