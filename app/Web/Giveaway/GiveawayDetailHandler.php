<?php

declare(strict_types=1);

namespace Forwext\App\Web\Giveaway;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Giveaway\GiveawayException;
use Forwext\Core\Giveaway\GiveawayFingerprint;
use Forwext\Core\Giveaway\GiveawayParticipationService;
use Forwext\Core\Giveaway\GiveawayService;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;

final readonly class GiveawayDetailHandler implements RequestHandlerInterface
{
    public function __construct(
        private GiveawayService $giveaways,
        private GiveawayParticipationService $participation,
        private GiveawayFingerprint $fingerprint,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
    ) {
    }

    public function handle(Request $request): Response
    {
        $giveawayId = $this->giveawayId($request);
        if ($giveawayId === null) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }

        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::text('Authentication required.', 401)->withHeader('Cache-Control', 'no-store');
        }

        try {
            $giveaway = $this->giveaways->find($actor, $giveawayId);
            $entry = $this->participation->entry($actor, $giveawayId);
            $policy = $this->participation->requirements($actor, $giveawayId);
            $decision = null;
            $token = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            $csrf = is_string($token) && $token !== '' ? $token : null;
            if ($entry === null && $csrf !== null && $this->participation->canEnter($actor)) {
                [$network, $device] = GiveawayRequestFingerprint::fromRequest($request, $this->fingerprint);
                $decision = $this->participation->decision($actor, $giveawayId, $network, $device, new DateTimeImmutable('now', new DateTimeZone('UTC')));
            }
            return Response::html(GiveawayHtml::detail(
                $giveaway,
                $policy,
                $entry,
                $decision,
                $this->basePath,
                $this->giveaways->canManageGiveaway($actor, $giveaway),
                $this->participation->canEnter($actor),
                $csrf,
                ($request->query()['entered'] ?? null) === '1',
                is_string($request->query()['entry_error'] ?? null)
                    ? $request->query()['entry_error'] : null,
            ))->withHeader('Cache-Control', 'private, no-store');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (GiveawayException) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
    }

    private function giveawayId(Request $request): ?EntityId
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['giveawayId'] ?? null) : null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            return null;
        }
        return EntityId::fromString($value);
    }
}
