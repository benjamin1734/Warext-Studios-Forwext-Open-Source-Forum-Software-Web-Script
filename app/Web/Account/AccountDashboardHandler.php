<?php

declare(strict_types=1);

namespace Forwext\App\Web\Account;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Auth\Mfa\MfaFactorAvailability;
use Forwext\Core\Conversation\DirectConversationRepository;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Notification\NotificationException;
use Forwext\Core\Notification\NotificationInboxService;
use Forwext\Core\Notification\Sound\NotificationSoundService;
use Forwext\Core\Profile\Activity\ActivityFeedService;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Profile\ProfileService;
use Forwext\Core\Routing\BasePath;

final readonly class AccountDashboardHandler implements RequestHandlerInterface
{
    public function __construct(
        private ProfileViewerResolver $viewers,
        private UserRepository $users,
        private ProfileService $profiles,
        private BasePath $basePath,
        private ActivityFeedService $activity,
        private DirectConversationRepository $conversations,
        private NotificationInboxService $notifications,
        private NotificationSoundService $notificationSounds,
        private MfaFactorAvailability $mfaFactors,
        private PermissionAuthorizer $permissions,
        private ProfileDirectoryReader $directory,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                'Hesap merkezi',
                'Hesap ayarlarını ve topluluk tercihlerini görmek için giriş yapmalısın.',
                $this->basePath,
            ), 401)->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        $user = $this->users->find($actor);
        if ($user === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                'Hesap merkezi',
                'Hesap özetini görüntülemek için geçerli bir üyelik gerekir.',
                $this->basePath,
            ), 401)->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $profile = $this->profiles->getOrDefault($actor, $now);
        $accountSummary = $this->directory->accountSummary($actor);
        $activity = $this->activity->feed($actor, 6);
        $conversations = $this->permissions->allows($actor, PermissionKey::fromString('conversation.use'))
            ? $this->conversations->summaries($actor, 3)
            : [];
        $unreadNotifications = null;
        try {
            $unreadNotifications = $this->notifications->unreadCount($actor);
        } catch (PermissionDeniedException) {
            // Keep notification information hidden when this account cannot access it.
        }
        $notificationSound = null;
        try {
            $notificationSound = $this->notificationSounds->settings($actor, $now);
        } catch (NotificationException) {
            // The dashboard remains available when sound preferences are disabled.
        }

        return Response::html(AccountDashboardHtml::page(
            $this->basePath,
            $user->username()->display(),
            $profile->avatarPath !== null,
            $activity,
            $conversations,
            $unreadNotifications,
            $notificationSound,
            $this->mfaFactors->methods($actor),
            $accountSummary,
        ))
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }
}
