<?php

declare(strict_types=1);

namespace Forwext\App\Web\Community;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Analytics\AnalyticsEvent;
use Forwext\Core\Analytics\AnalyticsEventRecorder;
use Forwext\Core\Bug\Diagnostic\BugBrowserDeviceClassifier;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Presence\PresenceService;
use Throwable;

final readonly class PresenceHeartbeatHandler implements RequestHandlerInterface
{
    public function __construct(
        private ProfileViewerResolver $viewers,
        private PresenceService $presence,
        private PresenceRequestGuard $guard,
        private ?AnalyticsEventRecorder $analytics=null,
        private ?BugBrowserDeviceClassifier $devices=null,
        private ?string $sessionCookieName=null,
    ) {
    }

    public function handle(Request $request): Response
    {
        if (!$this->guard->allows($request)) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }
        try {
            $actor = $this->viewers->resolve($request);
            if ($actor !== null) {
                $activity = $this->activity($request);
                $this->presence->heartbeat($actor, $activity['type'], $activity['id']);
                if ($this->analytics !== null && $this->devices !== null) {
                    $session = $this->sessionCookieName === null
                        ? null
                        : $request->cookie($this->sessionCookieName);
                    $device = $this->devices->classify(
                        $request->headers()->first('user-agent'),
                    )->deviceClass;
                    $this->analytics->recordBestEffort(new AnalyticsEvent(
                        'user.active',
                        actorUserId: $actor,
                        sessionId: is_string($session) && $session !== '' ? $session : null,
                        dimensions: ['device' => $device],
                    ));
                }
            }
        } catch (Throwable $failure) {
            error_log('Forwext presence heartbeat unavailable (' . $failure::class . ').');
            return Response::text('Presence temporarily unavailable.', 503)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('Retry-After', '3')
                ->withHeader('X-Content-Type-Options', 'nosniff');
        }
        return (new Response('', 204))->withHeader('Cache-Control', 'no-store');
    }

    /** @return array{type:?string,id:?string} */
    private function activity(Request $request): array
    {
        if (!$request->isJson()) {
            return ['type'=>null,'id'=>null];
        }
        $body = $request->json(512);
        if (!is_array($body)) {
            return ['type'=>null,'id'=>null];
        }
        $type = $body['activity_type'] ?? null;
        $id = $body['activity_id'] ?? null;
        if ($type === 'home' && $id === null) {
            return ['type'=>'home','id'=>null];
        }
        if (in_array($type, ['forums','forum','marketplace','servers','members','online-members','staff','member-profile','help','groups','portfolio','giveaways'], true) && $id === null) {
            return ['type'=>$type,'id'=>null];
        }
        if (in_array($type, ['thread','listing','server'], true)
            && is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1) {
            return ['type'=>$type,'id'=>$id];
        }
        return ['type'=>null,'id'=>null];
    }
}
