<?php

declare(strict_types=1);

namespace Forwext\App\Web\CommunityGroup;

use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\CommunityGroup\CommunityGroupMember;
use Forwext\Core\CommunityGroup\CommunityGroupNotFoundException;
use Forwext\Core\CommunityGroup\CommunityGroupEventService;
use Forwext\Core\CommunityGroup\CommunityGroupDiscussionService;
use Forwext\Core\CommunityGroup\CommunityGroupService;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Http\Upload\UploadedFile;
use Forwext\Core\CommunityGroup\CommunityGroupCoverService;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\App\Web\PublicReference\PublicRoutingErrorResponder;
use InvalidArgumentException;
use RuntimeException;
use DateTimeImmutable;
use DateTimeZone;

final readonly class CommunityGroupDetailHandler implements RequestHandlerInterface
{
    public function __construct(
        private CommunityGroupService $groups,
        private CommunityGroupEventService $events,
        private CommunityGroupDiscussionService $discussions,
        private UserRepository $users,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private CommunityGroupCoverService $covers,
        private ?PermissionAuthorizer $staffAuthorizer = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $groupId = self::groupId($request);
        if ($groupId === null) {
            return Response::text('Not Found', 404)->withHeader('Cache-Control', 'no-store');
        }
        $actor = $this->viewers->resolve($request);

        try {
            $group = $this->groups->detail($groupId, $actor);
            if ($request->method() === HttpMethod::Post) {
                if ($actor === null) {
                    return Response::text('Authentication required.', 401)->withHeader('Cache-Control', 'no-store');
                }
                $status = $this->mutate($actor, $groupId, $request);
                return Response::redirect(
                    $this->basePath->prepend(
                        '/groups/' . rawurlencode($groupId->value()) . '?status=' . rawurlencode($status),
                    ),
                    303,
                )->withHeader('Cache-Control', 'no-store');
            }

            $csrf = null;
            if ($actor !== null) {
                $token = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
                if (!is_string($token) || $token === '') {
                    return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
                }
                $csrf = $token;
            }
            $members = $this->groups->members($groupId, $actor);
            $names = [];
            foreach ($members as $member) {
                $user = $this->users->find($member->userId);
                $names[$member->userId->value()] = $user !== null && $user->status() === UserStatus::Active
                    ? $user->username()->display()
                    : 'Hesap kullanılamıyor';
            }
            $membership = $actor === null ? null : $this->groups->membership($groupId, $actor);
            $canManage = $actor !== null && $this->groups->canManage($actor, $group);
            $events = $this->events->upcoming($groupId);
            $discussions = $this->discussions->recent($groupId);
            $eventCreators = [];
            $responses = [];
            foreach ($events as $event) {
                $creator = $this->users->find($event->creatorUserId);
                $eventCreators[$event->eventId->value()] = $creator !== null
                    && $creator->status() === UserStatus::Active
                    ? $creator->username()->display()
                    : 'Hesap kullanılamıyor';
                if ($membership?->active() && $actor !== null) {
                    $responses[$event->eventId->value()] = $this->events->response($event->eventId, $actor);
                }
            }
            $timezone = $actor === null ? 'UTC' : ($this->users->find($actor)?->timezone()->value() ?? 'UTC');

            return Response::html(CommunityGroupHtml::detail(
                $group,
                $members,
                $names,
                $membership,
                $this->basePath,
                $actor !== null,
                $csrf,
                $canManage,
                $actor !== null && $canManage && $this->groups->canManageRoles($actor, $group),
                self::status($request),
                $events,
                $eventCreators,
                $responses,
                $membership?->active() ?? false,
                $timezone,
                $discussions,
                $actor?->value(),
                $this->staffAuthorizer,
            ))->withHeader('Cache-Control', 'private, no-store');
        } catch (CommunityGroupNotFoundException) {
            return (new PublicRoutingErrorResponder($this->basePath))->notFound($request, null);
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (InvalidArgumentException) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        } catch (RuntimeException) {
            return Response::text('Conflict', 409)->withHeader('Cache-Control', 'no-store');
        }
    }

    private function mutate(EntityId $actor, EntityId $groupId, Request $request): string
    {
        $body = $request->parsedBody();
        $action = $body['action'] ?? null;
        if (!is_string($action)) {
            throw new InvalidArgumentException('Community group action is missing.');
        }

        if ($action === 'join') {
            return $this->groups->join($actor, $groupId, $this->groups->now()) === 'active'
                ? 'joined'
                : 'requested';
        }
        if ($action === 'leave') {
            $this->groups->leave($actor, $groupId, $this->groups->now());
            return 'left';
        }
        if ($action === 'manage_member') {
            $memberAction = $body['member_action'] ?? null;
            if (!is_string($memberAction) || !in_array($memberAction, ['approve','promote','demote','remove'], true)) {
                throw new InvalidArgumentException('Community group member action is invalid.');
            }
            $this->groups->manageMembership(
                $actor,
                $groupId,
                self::userId($body['user_id'] ?? null),
                $memberAction,
                $this->groups->now(),
            );
            return 'managed';
        }

        if ($action === 'update') {
            $this->groups->update(
                $actor,
                $groupId,
                self::required($body['name'] ?? null, 120),
                self::optional($body['tagline'] ?? null, 240) ?? '',
                self::required($body['description'] ?? null, 20000),
                self::choice($body['join_policy'] ?? null, ['open','approval','closed']),
                $this->groups->now(),
            );
            return 'settings_saved';
        }

        if ($action === 'upload_cover' || $action === 'upload_icon') {
            $kind = $action === 'upload_cover' ? 'cover' : 'icon';
            $upload = $request->uploads()[$kind] ?? null;
            if (!$upload instanceof UploadedFile || !$upload->isSuccessful()
                || $upload->size < 1 || $upload->size > 12_582_912
                || !is_uploaded_file($upload->temporaryPath)) {
                throw new InvalidArgumentException('Community group cover upload is invalid.');
            }
            $contents = file_get_contents($upload->temporaryPath);
            if (!is_string($contents) || strlen($contents) !== $upload->size) {
                throw new InvalidArgumentException('Community group cover upload cannot be read.');
            }
            $this->covers->replace($actor, $groupId, $kind, $contents);
            return $kind . '_updated';
        }
        if ($action === 'remove_cover' || $action === 'remove_icon') {
            $kind = $action === 'remove_cover' ? 'cover' : 'icon';
            $this->covers->remove($actor, $groupId, $kind);
            return $kind . '_removed';
        }

        if ($action === 'create_event') {
            $user = $this->users->find($actor);
            $timezone = new DateTimeZone($user?->timezone()->value() ?? 'UTC');
            $startsAt = self::localDateTime($body['starts_at'] ?? null, $timezone);
            $endsAt = self::optionalLocalDateTime($body['ends_at'] ?? null, $timezone);
            $this->events->create(
                $actor,
                $groupId,
                self::required($body['title'] ?? null, 120),
                self::required($body['description'] ?? null, 4000),
                self::optional($body['location'] ?? null, 240) ?? '',
                $startsAt,
                $endsAt,
                $this->groups->now(),
            );
            return 'event_created';
        }

        if ($action === 'cancel_event') {
            $this->events->cancel($actor, $groupId, self::userId($body['event_id'] ?? null), $this->groups->now());
            return 'event_cancelled';
        }

        if ($action === 'event_response') {
            $response = $body['response'] ?? null;
            if (!is_string($response) || !in_array($response, ['attending','interested'], true)) {
                throw new InvalidArgumentException('Community group event response is invalid.');
            }
            $this->events->respond(
                $actor,
                $groupId,
                self::userId($body['event_id'] ?? null),
                $response,
                $this->groups->now(),
            );
            return 'event_responded';
        }

        if ($action === 'create_discussion') {
            $this->discussions->create($actor, $groupId, self::required($body['title'] ?? null, 160), self::required($body['body'] ?? null, 12000), $this->groups->now());
            return 'discussion_created';
        }

        if ($action === 'reply_discussion') {
            $this->discussions->reply($actor, $groupId, self::userId($body['discussion_id'] ?? null), self::required($body['body'] ?? null, 6000), $this->groups->now());
            return 'discussion_replied';
        }

        if ($action === 'pin_discussion') {
            $value=$body['pinned']??null;
            if(!is_string($value)||!in_array($value,['0','1'],true))throw new InvalidArgumentException('Discussion pin value is invalid.');
            $this->discussions->setPinned($actor,$groupId,self::userId($body['discussion_id']??null),$value==='1',$this->groups->now());
            return 'discussion_pinned';
        }

        throw new InvalidArgumentException('Community group action is invalid.');
    }

    private static function groupId(Request $request): ?EntityId
    {
        $parameters = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($parameters) ? ($parameters['groupId'] ?? null) : null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            return null;
        }
        return EntityId::fromString($value);
    }

    private static function userId(mixed $value): EntityId
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Community group user id is invalid.');
        }
        return EntityId::fromString($value);
    }

    private static function required(mixed $value, int $max): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Community group field is missing.');
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException('Community group field is invalid.');
        }
        return $value;
    }

    private static function optional(mixed $value, int $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Community group field is invalid.');
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException('Community group field is invalid.');
        }
        return $value === '' ? null : $value;
    }

    /** @param list<string> $choices */
    private static function choice(mixed $value, array $choices): string
    {
        if (!is_string($value) || !in_array($value, $choices, true)) {
            throw new InvalidArgumentException('Community group choice is invalid.');
        }
        return $value;
    }

    private static function localDateTime(mixed $value, DateTimeZone $timezone): DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Community group event date is invalid.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date instanceof DateTimeImmutable || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d\\TH:i') !== $value) {
            throw new InvalidArgumentException('Community group event date is invalid.');
        }
        return $date;
    }

    private static function optionalLocalDateTime(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        return $value === null || $value === '' ? null : self::localDateTime($value, $timezone);
    }

    private static function status(Request $request): ?string
    {
        $value = $request->query()['status'] ?? null;
        return is_string($value) && in_array($value, ['joined','requested','left','managed','created','settings_saved','cover_updated','cover_removed','icon_updated','icon_removed','event_created','event_cancelled','event_responded','discussion_created','discussion_replied','discussion_pinned'], true)
            ? $value
            : null;
    }
}
