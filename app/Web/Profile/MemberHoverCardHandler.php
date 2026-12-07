<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\User;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Domain\User\Username;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Profile\ProfileAccessPolicy;
use Forwext\Core\Profile\ProfileDirectoryReader;
use Forwext\Core\Profile\ProfileService;
use Forwext\Core\Profile\ProfileVisibility;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Social\Interaction\SocialInteractionRepository;
use Forwext\Core\Trophy\TrophyRepository;
use InvalidArgumentException;
use Throwable;

final readonly class MemberHoverCardHandler implements RequestHandlerInterface
{
    public function __construct(
        private UserRepository $users,
        private ProfileService $profiles,
        private ProfileAccessPolicy $access,
        private ProfileViewerResolver $viewers,
        private ProfileDirectoryReader $directory,
        private BasePath $basePath,
        private ?SocialInteractionRepository $relationships = null,
        private ?TrophyRepository $trophies = null,
        private ?PermissionAuthorizer $authorizer = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $rawUsername = is_array($parameters) ? ($parameters['username'] ?? null) : null;
        if (!is_string($rawUsername)) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'private, no-store');
        }

        try {
            $username = Username::fromString($rawUsername);
        } catch (InvalidArgumentException) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'private, no-store');
        }

        try {
            $user = $this->users->findByUsername($username);
            if ($user === null || $user->status() !== UserStatus::Active) {
                return Response::text('Not Found', 404)->withHeader('Cache-Control', 'private, no-store');
            }

            $viewerId = $this->viewers->resolve($request);
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $profile = $this->profiles->visibleProfile($user->id(), $viewerId, $now);
            if ($profile === null) {
                return Response::text('Not Found', 404)->withHeader('Cache-Control', 'private, no-store');
            }
        } catch (Throwable $failure) {
            // Keep a card lookup failure inside the hover panel; the client can
            // then offer its themed retry/profile actions instead of a site 500.
            error_log('Forwext member hover card lookup unavailable (' . $failure::class . ').');
            return Response::text('Member card temporarily unavailable', 503)
                ->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('Retry-After', '3');
        }

        try {
            $name = $user->username()->display();
            $cardNameId = 'member-card-name-' . substr(hash('sha256', $user->id()->value()), 0, 12);
            $memberPath = ProfileHtml::memberPath($this->basePath, $name);
            // Keep the preview subject to the same visibility policy as the full profile.
            $signals = ['is_staff' => false, 'presence_visible' => false, 'is_online' => false, 'last_seen_at_utc' => null, 'activity_label' => null];
            if ($profile->profileVisibility === ProfileVisibility::Public) {
                try {
                    $signals = $this->directory->memberSignals(
                        $user->id(),
                        $viewerId !== null,
                        gmdate('Y-m-d H:i:s', time() - 300),
                    );
                } catch (Throwable $failure) {
                    // Presence and staff signals enrich the card; they must not hide
                    // the public profile when optional data cannot be read.
                    error_log('Forwext member hover card signals unavailable (' . $failure::class . '); rendering the basic profile card.');
                }
            }
            $canSeeMedia = $this->access->canViewSection($profile, $profile->mediaVisibility, $viewerId);
            // The media handler enforces visibility; projection hints only control
            // the fallback and must not decide whether the avatar URL is requested.
            $avatar = '<img class="member-hovercard-avatar-image" data-member-avatar-image src="'
                . ProfileHtml::escape($memberPath . '/avatar') . '" alt="" loading="lazy" decoding="async">'
                . '<span class="member-hovercard-avatar-fallback" data-avatar-fallback aria-hidden="true">'
                . ProfileHtml::initial($name) . '</span>';
            $cover = $canSeeMedia && $profile->bannerPath !== null
                ? '<img class="member-hovercard-cover-image" src="' . ProfileHtml::escape($memberPath . '/banner') . '" alt="">'
                : '<div class="member-hovercard-cover-pattern" aria-hidden="true"></div>';

            $details = '<span><span aria-hidden="true">◷</span> Katılım · '
                . ProfileHtml::escape($user->createdAt()->format('d.m.Y')) . '</span>';
            if ($profile->location !== ''
                && $this->access->canViewSection($profile, $profile->locationVisibility, $viewerId)) {
                $details .= '<span><span aria-hidden="true">⌖</span> ' . ProfileHtml::escape($profile->location) . '</span>';
            }
            if ($signals['presence_visible']) {
                $presenceLabel = $signals['is_online']
                    ? 'Şu anda çevrimiçi'
                    : 'Son görülme · ' . self::relativeLastSeen($signals['last_seen_at_utc'], $user->timezone()->value());
                $details .= '<span class="member-hovercard-presence' . ($signals['is_online'] ? ' is-online' : '')
                    . '"><span aria-hidden="true">●</span> ' . ProfileHtml::escape($presenceLabel) . '</span>';
                if ($signals['is_online'] && $signals['activity_label'] !== null) {
                    $details .= '<span class="member-hovercard-activity"><span aria-hidden="true">↗</span> '
                        . ProfileHtml::escape($signals['activity_label']) . '</span>';
                }
            }
            if ($profile->about !== ''
                && $this->access->canViewSection($profile, $profile->aboutVisibility, $viewerId)) {
                $about = mb_substr(trim($profile->about), 0, 180, 'UTF-8');
                if (mb_strlen(trim($profile->about), 'UTF-8') > 180) {
                    $about .= '…';
                }
                $details .= '<p class="member-hovercard-about">' . ProfileHtml::escape($about) . '</p>';
            }
            if ($profile->signature !== ''
                && $this->access->canViewSection($profile, $profile->aboutVisibility, $viewerId)) {
                $signature = trim($profile->signature);
                if (mb_strlen($signature, 'UTF-8') > 180) {
                    $signature = mb_substr($signature, 0, 180, 'UTF-8') . '…';
                }
                $details .= '<p class="member-hovercard-signature"><span>İmza</span>'
                    . ProfileHtml::escape($signature) . '</p>';
            }
            if ($profile->interests !== ''
                && $this->access->canViewSection($profile, $profile->interestsVisibility, $viewerId)) {
                $interests = trim($profile->interests);
                if (mb_strlen($interests, 'UTF-8') > 180) {
                    $interests = mb_substr($interests, 0, 180, 'UTF-8') . '…';
                }
                $details .= '<span class="member-hovercard-interests"><span aria-hidden="true">✦</span> '
                    . ProfileHtml::escape($interests) . '</span>';
            }

            $summary = [
                'thread_count' => 0, 'post_count' => 0, 'reaction_count' => 0,
                'follower_count' => 0, 'following_count' => 0,
            ];
            try {
                $summary = $this->directory->accountSummary($user->id());
        } catch (Throwable $failure) {
            // Preserve the member card while newer statistics migrations are pending.
            error_log('Forwext member hover card statistics unavailable (' . $failure::class . '); using zero counts.');
        }
        $activeTrophies = [];
        if ($this->trophies !== null) {
            try {
                $activeTrophies = $this->trophies->activeForUser($user->id(), 100);
            } catch (Throwable $failure) {
                error_log('Forwext member hover card achievements unavailable (' . $failure::class . '); omitting badges.');
            }
        }
        $stats = [
            ['Konular', $summary['thread_count']],
            ['Mesajlar', $summary['post_count']],
            ['Beğeniler', $summary['reaction_count']],
            ['Takipçiler', $summary['follower_count']],
            ['Takip edilen', $summary['following_count']],
            ['Rozetler', count($activeTrophies)],
        ];
        $statHtml = '';
        foreach ($stats as [$label, $value]) {
            $statHtml .= '<div><strong>' . number_format((int) $value, 0, ',', '.') . '</strong><span>'
                . ProfileHtml::escape($label) . '</span></div>';
        }

        $roles = [];
        try {
            $roles = $this->directory->memberProfileRoleBanners($user->id());
        } catch (Throwable $failure) {
            error_log('Forwext member hover card role banners unavailable (' . $failure::class . '); omitting role banners.');
        }
        $staffRoleVisible = false;
        foreach ($roles as $role) {
            $staffRoleVisible = $staffRoleVisible || $role['kind'] === 'staff';
        }

        $badges = ProfileRoleBannerHtml::render($roles, $this->basePath);
        if ($signals['is_staff'] && !$staffRoleVisible) {
            $badges .= '<span class="member-hovercard-badge member-hovercard-badge--staff">Yetkili ekip</span>';
        }
        $badges .= '<span class="member-hovercard-badge">Topluluk üyesi</span>';
        if ($signals['is_online']) {
            $badges .= '<span class="member-hovercard-badge member-hovercard-badge--online">Çevrimiçi</span>';
        }

        $achievementBadges = '';
        if ($this->trophies !== null) {
            foreach (array_slice($activeTrophies, 0, 4) as $item) {
                $definition = $item['definition'] ?? null;
                if ($definition === null) {
                    continue;
                }
                $icon = $definition->iconPath === null
                    ? '<span class="member-hovercard-achievement-mark" aria-hidden="true">✦</span>'
                    : '<img src="' . ProfileHtml::escape($this->basePath->prepend($definition->iconPath))
                        . '" alt="" loading="lazy" decoding="async">';
                $achievementBadges .= '<span class="member-hovercard-achievement" title="'
                    . ProfileHtml::escape($definition->name) . '">' . $icon . '<span>'
                    . ProfileHtml::escape($definition->name) . '</span></span>';
            }
        }
        $achievementShelf = $achievementBadges === '' ? ''
            : '<div class="member-hovercard-achievements" aria-label="Kazanılan başarımlar">'
                . $achievementBadges . '</div>';

        $actions = '';
        if ($viewerId !== null) {
            if ($viewerId->equals($user->id())) {
                $actions .= '<a class="member-hovercard-action member-hovercard-action--primary" href="'
                    . ProfileHtml::escape($this->basePath->prepend('/account/discipline')) . '">Uyarılarım</a>'
                    . '<a class="member-hovercard-action" href="'
                    . ProfileHtml::escape($this->basePath->prepend('/account/reports')) . '">Raporlarım</a>';
            } else {
                $actions .= '<a class="member-hovercard-action member-hovercard-action--primary" href="'
                    . ProfileHtml::escape($this->basePath->prepend('/account/conversations?to=' . rawurlencode($name) . '#new-conversation'))
                    . '">Özel mesaj gönder</a>';
                if ($this->allowsOptionalAction($viewerId, 'moderation.warning.issue')) {
                    $actions .= '<a class="member-hovercard-action" href="'
                        . ProfileHtml::escape($this->basePath->prepend(
                            '/moderation/discipline/warnings/new?target=' . rawurlencode($name),
                        )) . '">Uyarı ver</a>';
                }
                if ($this->allowsOptionalAction($viewerId, 'moderation.manage')) {
                    $actions .= '<a class="member-hovercard-action" href="'
                        . ProfileHtml::escape($this->basePath->prepend('/moderation'))
                        . '">Moderatör paneli</a>';
                }
            }
        }
        $actions .= '<a class="member-hovercard-action" href="' . ProfileHtml::escape($memberPath)
            . '">Profili görüntüle <span aria-hidden="true">→</span></a>';

        $relationshipControls = '';
        if ($viewerId !== null && $this->relationships !== null && !$viewerId->equals($user->id())) {
            try {
                $following = $this->relationships->isFollowing($viewerId, $user->id());
                $ignoring = $this->relationships->isIgnoring($viewerId, $user->id());
                $relationshipControls = '<div class="member-hovercard-relationships" data-user-relationship data-user-id="'
                    . ProfileHtml::escape($user->id()->value()) . '" data-following="' . ($following ? '1' : '0')
                    . '" data-ignoring="' . ($ignoring ? '1' : '0') . '">'
                    . '<button class="fx-btn" type="button" data-follow-toggle></button>'
                    . '<button class="fx-btn" type="button" data-ignore-toggle></button>'
                    . '<span class="relationship-status" data-relationship-status role="status" aria-live="polite"></span>'
                    . '</div>';
            } catch (Throwable $failure) {
                error_log('Forwext member hover card relationship controls unavailable (' . $failure::class . '); hiding optional controls.');
                $relationshipControls = '';
            }
        }

        $html = '<article class="member-hovercard" data-member-hovercard>'
            . '<div class="member-hovercard-cover">' . $cover
            . '<div class="member-hovercard-cover-content"><div class="member-hovercard-identity">'
            . '<div class="member-hovercard-avatar">' . $avatar . '</div><div class="member-hovercard-heading">'
            . '<div class="member-hovercard-name"><strong id="' . ProfileHtml::escape($cardNameId) . '">'
            . ProfileHtml::escape($name) . '</strong><span>Topluluk profili</span></div>'
            . '<div class="member-hovercard-badges" aria-label="Üye rozetleri">' . $badges . '</div></div>'
            . '<button class="member-hovercard-close" type="button" data-member-hovercard-close aria-label="Kartı kapat"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div>'
            . '<div class="member-hovercard-details">' . $details . '</div></div></div>'
            . '<div class="member-hovercard-main">' . $achievementShelf
            . '<div class="member-hovercard-stats" aria-label="Üye istatistikleri">' . $statHtml . '</div>'
            . '<div class="member-hovercard-actions">' . $actions . '</div>'
            . $relationshipControls . '</div></article>';

        return Response::html($html)
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        } catch (Throwable $failure) {
            error_log('Forwext member hover card rendering failed (' . $failure::class . '); returning a basic profile card.');
            return $this->basicProfileCard($user);
        }
    }

    private function basicProfileCard(User $user): Response
    {
        $name = $user->username()->display();
        $memberPath = ProfileHtml::memberPath($this->basePath, $name);
        $cardNameId = 'member-card-name-' . substr(hash('sha256', $user->id()->value()), 0, 12);
        $avatar = '<img class="member-hovercard-avatar-image" data-member-avatar-image src="'
            . ProfileHtml::escape($memberPath . '/avatar') . '" alt="" loading="lazy" decoding="async">'
            . '<span class="member-hovercard-avatar-fallback" data-avatar-fallback aria-hidden="true">'
            . ProfileHtml::initial($name) . '</span>';
        $html = '<article class="member-hovercard" data-member-hovercard>'
            . '<div class="member-hovercard-cover"><div class="member-hovercard-cover-pattern" aria-hidden="true"></div>'
            . '<div class="member-hovercard-cover-content"><div class="member-hovercard-identity">'
            . '<div class="member-hovercard-avatar">' . $avatar . '</div><div class="member-hovercard-heading">'
            . '<div class="member-hovercard-name"><strong id="' . ProfileHtml::escape($cardNameId) . '">'
            . ProfileHtml::escape($name) . '</strong><span>Topluluk profili</span></div>'
            . '<div class="member-hovercard-badges"><span class="member-hovercard-badge">Topluluk üyesi</span></div></div>'
            . '<button class="member-hovercard-close" type="button" data-member-hovercard-close aria-label="Kartı kapat"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div>'
            . '<div class="member-hovercard-details"><span>Katılım · '
            . ProfileHtml::escape($user->createdAt()->format('d.m.Y')) . '</span></div></div></div>'
            . '<div class="member-hovercard-main"><div class="member-hovercard-actions">'
            . '<a class="member-hovercard-action" href="' . ProfileHtml::escape($memberPath)
            . '">Profili görüntüle</a></div></div></article>';

        return Response::html($html)
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex,nofollow');
    }

    private function allowsOptionalAction(?EntityId $viewerId, string $permission): bool
    {
        if ($viewerId === null || $this->authorizer === null) {
            return false;
        }
        try {
            return $this->authorizer->allows($viewerId, PermissionKey::fromString($permission));
        } catch (Throwable $failure) {
            error_log('Forwext member hover card optional staff actions unavailable (' . $failure::class . '); hiding staff actions.');
            return false;
        }
    }

    private static function relativeLastSeen(?string $rawTimestamp, string $timezone): string
    {
        if ($rawTimestamp === null || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D', $rawTimestamp) !== 1) {
            return 'bilinmiyor';
        }
        $format = str_contains($rawTimestamp, '.') ? '!Y-m-d H:i:s.u' : '!Y-m-d H:i:s';
        $lastSeen = DateTimeImmutable::createFromFormat($format, $rawTimestamp, new DateTimeZone('UTC'));
        if ($lastSeen === false) {
            return 'bilinmiyor';
        }
        $seconds = max(0, time() - $lastSeen->getTimestamp());
        if ($seconds < 60) {
            return 'Az önce';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60) . ' dakika önce';
        }
        if ($seconds < 86400) {
            return intdiv($seconds, 3600) . ' saat önce';
        }
        return $lastSeen->setTimezone(new DateTimeZone($timezone))->format('d.m.Y H:i');
    }
}
