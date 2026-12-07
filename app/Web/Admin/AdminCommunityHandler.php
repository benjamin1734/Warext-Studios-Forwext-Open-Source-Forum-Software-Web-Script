<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Forwext\App\Web\Audit\HttpAuditRequestId;
use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Admin\Community\AdminCommunitySection;
use Forwext\Core\Admin\Community\AdminCommunityService;
use Forwext\Core\Audit\AuditRecorder;
use Forwext\Core\Domain\Access\Appearance\RoleAppearance;
use Forwext\Core\Domain\Access\Appearance\RoleAppearanceAnimation;
use Forwext\Core\Domain\Access\Appearance\RoleAppearanceIcon;
use Forwext\Core\Domain\Access\Appearance\RoleAppearancePattern;
use Forwext\Core\Domain\Access\Appearance\RoleColor;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Access\RoleKind;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Domain\User\UserStatus;
use Forwext\Core\Forum\Node\ForumDefaultThreadSort;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeLinkTarget;
use Forwext\Core\Forum\Node\ForumNodeSlug;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\Node\ForumNodeVisibility;
use Forwext\Core\Forum\Node\ForumSettings;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Metadata\ForumMetadataAdminService;
use Forwext\Core\Forum\Metadata\ForumMetadataRepository;
use Forwext\Core\Forum\Metadata\MetadataOperationException;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Http\Upload\UploadedFile;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;
use ValueError;

final readonly class AdminCommunityHandler implements RequestHandlerInterface
{
    public function __construct(
        private AdminCommunityService $community,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private AdminCommunitySection $section,
        private string $projectRoot,
        private ForumNodeRepository $forumNodes,
        private ForumMetadataRepository $forumMetadata,
        private PermissionAuthorizer $authorizer,
        private AuditRecorder $forumMetadataAudit,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                $this->section->label() . ' · Yönetim',
                'Topluluk yönetim araçlarına erişmek için giriş yapmalısın.',
                $this->basePath,
            ), 401)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        }

        try {
            $csrf = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
            if (!is_string($csrf) || $csrf === '') {
                return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
            }

            if ($request->method() === HttpMethod::Post) {
                return $this->mutate($actor, $request);
            }

            $snapshot = $this->snapshot($actor, $request);
            $content = AdminCommunityHtml::page($this->section, $snapshot, $this->basePath, $csrf, $actor);

            return Response::html(ProfileHtml::page(
                $this->section->label() . ' · Yönetim',
                $content,
                $this->basePath,
                breadcrumbs: new BreadcrumbTrail([
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem('Yönetim paneli', '/admin'),
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem('Topluluk'),
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem($this->section->label()),
                ]),
                authenticated: true,
                viewerId: $actor->value(),
                staffAuthorizer: $this->authorizer,
                headAssets: AdminAssetsHtml::headAssets($this->basePath),
            ))
                ->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (InvalidArgumentException|DomainException|MetadataOperationException|ValueError) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        }
    }

    /** @return array<string,mixed> */
    private function snapshot(EntityId $actor, Request $request): array
    {
        $query = $request->query();
        $uxQuery = self::queryString($query, 'q', 80);

        return match ($this->section) {
            AdminCommunitySection::Users => [
                'users'=>$this->community->usersSnapshot(
                    $actor,
                    $uxQuery,
                    self::optionalHexId($query['user'] ?? null),
                    self::queryPage($query),
                    self::userStatusFilter($query),
                    self::userPerPage($query),
                    self::optionalStoredId($query['group'] ?? null),
                    self::optionalStoredId($query['role'] ?? null),
                ),
                'access'=>array_merge(
                    $this->community->userAssignmentOptions($actor),
                    [
                        'can_view_discipline'=>$this->authorizer->allows(
                            $actor,
                            \Forwext\Core\Domain\Access\Permission\PermissionKey::fromString('moderation.discipline.view'),
                        ),
                        'can_issue_warning'=>$this->authorizer->allows(
                            $actor,
                            \Forwext\Core\Domain\Access\Permission\PermissionKey::fromString('moderation.warning.issue'),
                        ),
                    ],
                ),
            ],
            AdminCommunitySection::Access => [
                'access'=>array_merge($this->community->accessSnapshot(
                    $actor,
                    self::optionalStoredId($query['group'] ?? null),
                    self::optionalStoredId($query['role'] ?? null),
                    self::optionalHexId($query['analyze_user'] ?? null),
                    self::queryString($query, 'permission', 96),
                    self::optionalHexId($query['node'] ?? null),
                    self::optionalHexId($query['scope_node'] ?? null),
                ), ['ux_query'=>$uxQuery]),
            ],
            AdminCommunitySection::Forums => ['forums'=>$this->forumSnapshot(
                $actor,
                self::optionalHexId($query['node'] ?? null),
                $uxQuery,
            )],
            AdminCommunitySection::Content => [
                'operations'=>$this->community->contentSnapshot($actor),
            ],
            AdminCommunitySection::Moderation => [
                'operations'=>$this->community->moderationSnapshot($actor),
            ],
        };
    }

    /** @return array<string,mixed> */
    private function forumSnapshot(EntityId $actor, ?EntityId $selectedNodeId, string $uxQuery): array
    {
        $snapshot = array_merge(
            $this->community->forumsSnapshot($actor, $selectedNodeId),
            ['ux_query' => $uxQuery],
        );
        $selected = $snapshot['selected'] ?? null;
        $snapshot['metadata_configuration'] = $selected instanceof ForumNode
            && $selected->type() === ForumNodeType::Forum
                ? $this->forumMetadata->configuration($selected->id())
                : null;

        return $snapshot;
    }

    private function mutate(EntityId $actor, Request $request): Response
    {
        $body = $request->parsedBody();
        $action = $body['action'] ?? null;
        if (!is_string($action)) {
            throw new InvalidArgumentException('ACP community action is missing.');
        }

        $requestId = HttpAuditRequestId::fromRequest($request);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($this->section === AdminCommunitySection::Users) {
            $userId = self::requiredHexId($body, 'user_id');
            if ($action === 'replace_access') {
                $primary = self::optionalString($body, 'primary_group_id', 191);
                $this->community->replaceUserAccess(
                    $actor,
                    $userId,
                    $primary,
                    self::stringList($body['secondary_group_ids'] ?? [], 100, 191),
                    self::stringList($body['role_ids'] ?? [], 100, 191),
                    $requestId,
                    $now,
                );
            } elseif ($action === 'change_status') {
                $this->community->changeUserStatus(
                    $actor,
                    $userId,
                    UserStatus::from(self::requiredString($body, 'status', 32)),
                    self::requiredString($body, 'reason', 120),
                    $requestId,
                    $now,
                );
            } else {
                throw new InvalidArgumentException('Unknown ACP user action.');
            }

            return $this->redirect('/admin/users?user=' . rawurlencode($userId->value())
                . self::userListReturnQuery($request));
        }

        if ($this->section === AdminCommunitySection::Access) {
            if ($action === 'save_group') {
                $id = $this->community->saveGroup(
                    $actor,
                    self::optionalString($body, 'group_id', 191),
                    self::requiredString($body, 'group_key', 64),
                    self::requiredString($body, 'name', 100),
                    self::integer($body, 'sort_order', 0, 65535, 0),
                    $requestId,
                    $now,
                );
                return $this->redirect('/admin/access#group-' . rawurlencode($id));
            }
            if ($action === 'save_role') {
                $template = self::optionalString($body, 'role_template', 64) ?? '';
                $starterRules = $template === ''
                    ? []
                    : AdminRoleStarterCatalog::rules($template, $body['starter_permissions'] ?? []);
                $starterNodeRules = $template === ''
                    ? []
                    : AdminRoleStarterCatalog::nodeRules($template, $body['starter_node_permissions'] ?? []);
                $starterNodeId = self::optionalHexId($body['starter_node_id'] ?? null);
                if ($starterNodeRules !== [] && $starterNodeId === null) {
                    throw new InvalidArgumentException('Forum başlangıç izinleri için bir forum seçmelisin.');
                }
                foreach ($starterRules as $permission => $rule) {
                    if ($rule['effect'] !== 'allow') {
                        continue;
                    }
                    $decision = $this->authorizer->resolve($actor, PermissionKey::fromString($permission));
                    if (!$decision->isAllowed()) {
                        throw new PermissionDeniedException($decision);
                    }
                }
                foreach ($starterNodeRules as $permission => $rule) {
                    if ($rule['effect'] !== 'allow') {
                        continue;
                    }
                    $decision = $this->authorizer->resolve(
                        $actor,
                        PermissionKey::fromString($permission),
                        $starterNodeId,
                    );
                    if (!$decision->isAllowed()) {
                        throw new PermissionDeniedException($decision);
                    }
                }
                $id = $this->community->saveRoleWithAccessRules(
                    $actor,
                    self::optionalString($body, 'role_id', 191),
                    self::requiredString($body, 'role_key', 64),
                    self::requiredString($body, 'name', 100),
                    RoleKind::from(self::requiredString($body, 'kind', 16)),
                    self::integer($body, 'priority', 0, 65535, 0),
                    $starterRules,
                    $requestId,
                    $now,
                    $starterNodeId,
                    $starterNodeRules,
                );
                return $this->redirect('/admin/access?role=' . rawurlencode($id));
            }
            if ($action === 'save_appearance') {
                $roleId = self::requiredStoredId($body, 'role_id');
                $uploads = $request->uploads();
                $uploadedImage = $uploads['role_icon_image'] ?? null;
                $customIcon = null;
                $storedIconPath = null;
                try {
                    if ($uploadedImage !== null && !$uploadedImage instanceof UploadedFile) {
                        throw new InvalidArgumentException('Role icon image upload is malformed.');
                    }
                    $requestedCustomIcon = self::optionalString($body, 'custom_icon', 255);
                    $customIcon = $uploadedImage instanceof UploadedFile && $uploadedImage->error !== UPLOAD_ERR_NO_FILE
                        ? ($storedIconPath = $this->storeRoleIconImage($uploadedImage))
                        : ($requestedCustomIcon
                            ?? (self::checked($body, 'clear_custom_icon')
                                ? null
                                : self::allowedExistingRoleIcon(self::optionalString($body, 'existing_custom_icon', 255))));
                    $appearance = new RoleAppearance(
                        EntityId::fromString($roleId),
                        self::color(self::optionalString($body, 'text_color', 7)),
                        self::color(self::optionalString($body, 'gradient_from', 7)),
                        self::color(self::optionalString($body, 'gradient_to', 7)),
                        self::integer($body, 'gradient_angle', 0, 360, 90),
                        self::enumOrNull(RoleAppearanceIcon::class, self::optionalString($body, 'icon', 32)),
                        self::optionalString($body, 'banner_text', 64),
                        self::color(self::optionalString($body, 'banner_color', 7)),
                        RoleAppearancePattern::from(self::requiredString($body, 'pattern', 32)),
                        RoleAppearanceAnimation::from(self::requiredString($body, 'animation', 32)),
                        self::checked($body, 'show_mobile'),
                        self::checked($body, 'show_profile'),
                        self::checked($body, 'show_posts'),
                        $customIcon,
                    );
                    $this->community->saveRoleAppearance($actor, $appearance, $requestId, $now);
                } catch (\Throwable $exception) {
                    if ($storedIconPath !== null) {
                        @unlink(rtrim($this->projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'public'
                            . str_replace('/', DIRECTORY_SEPARATOR, $storedIconPath));
                    }
                    throw $exception;
                }
                return $this->redirect('/admin/access?role=' . rawurlencode($roleId));
            }
            if ($action === 'save_permission_rules') {
                $subjectType = self::requiredString($body, 'subject_type', 16);
                $subjectId = self::requiredStoredId($body, 'subject_id');
                $ruleInput = $body['permission_rules'] ?? [];
                if (!is_array($ruleInput) || count($ruleInput) > 1000) {
                    throw new InvalidArgumentException('Permission rule payload is invalid.');
                }
                $rules = [];
                foreach ($ruleInput as $key => $value) {
                    if (!is_string($key) || !is_array($value)) {
                        throw new InvalidArgumentException('Permission rule entry is invalid.');
                    }
                    $effect = self::requiredString($value, 'effect', 16);
                    $limit = self::optionalString($value, 'numeric_limit', 12);
                    $rules[$key] = [
                        'effect'=>$effect,
                        'numeric_limit'=>$limit === null ? null : self::integer(
                            ['limit'=>$limit], 'limit', 0, 2147483647, 0,
                        ),
                    ];
                }
                $this->community->saveAccessRules($actor, $subjectType, $subjectId, $rules, $requestId, $now);
                return $this->redirect('/admin/access?' . $subjectType . '=' . rawurlencode($subjectId));
            }
            if ($action === 'save_node_permission_rules') {
                $subjectType = self::requiredString($body, 'subject_type', 16);
                $subjectId = self::requiredStoredId($body, 'subject_id');
                $nodeId = self::requiredHexId($body, 'node_id');
                $ruleInput = $body['permission_rules'] ?? [];
                if (!is_array($ruleInput) || count($ruleInput) > 1000) {
                    throw new InvalidArgumentException('Forum permission rule payload is invalid.');
                }
                $rules = [];
                foreach ($ruleInput as $key => $value) {
                    if (!is_string($key) || !is_array($value)) {
                        throw new InvalidArgumentException('Forum permission rule entry is invalid.');
                    }
                    $effect = self::requiredString($value, 'effect', 16);
                    $limit = self::optionalString($value, 'numeric_limit', 12);
                    $rules[$key] = [
                        'effect'=>$effect,
                        'numeric_limit'=>$limit === null ? null : self::integer(
                            ['limit'=>$limit], 'limit', 0, 2147483647, 0,
                        ),
                    ];
                }
                $this->community->saveAccessRules($actor, $subjectType, $subjectId, $rules, $requestId, $now, $nodeId);
                return $this->redirect('/admin/access?' . $subjectType . '=' . rawurlencode($subjectId)
                    . '&scope_node=' . rawurlencode($nodeId->value()));
            }

            throw new InvalidArgumentException('Unknown ACP access action.');
        }

        if ($this->section === AdminCommunitySection::Forums && $action === 'save_node') {
            $node = self::forumNodeFromBody($body);
            $this->community->saveForumNode($actor, $node, $requestId, $now);

            return $this->redirect('/admin/forums?node=' . rawurlencode($node->id()->value()));
        }

        if ($this->section === AdminCommunitySection::Forums && $action === 'save_tag_settings') {
            $forumId = self::requiredHexId($body, 'forum_node_id');
            $forumSnapshot = $this->community->forumsSnapshot($actor, $forumId);
            $forum = $forumSnapshot['selected'] ?? null;
            if (!$forum instanceof ForumNode || $forum->type() !== ForumNodeType::Forum) {
                throw new InvalidArgumentException('Etiket ayarları yalnızca forumlarda değiştirilebilir.');
            }

            $before = $this->forumMetadata->configuration($forumId);
            $tagsEnabled = self::checked($body, 'tags_enabled');
            $allowNewTags = $tagsEnabled && self::checked($body, 'allow_new_tags');
            $maxTags = $tagsEnabled
                ? self::integer($body, 'max_tags', 1, 20, max(1, $before->maxTags()))
                : 0;
            (new ForumMetadataAdminService(
                $this->forumNodes,
                $this->forumMetadata,
                new PermissionGate($this->authorizer, $actor),
                $this->forumMetadataAudit,
            ))->configureForum(
                $forumId,
                $before->prefixGroupIds(),
                $before->threadFieldKeys(),
                $tagsEnabled,
                $allowNewTags,
                $maxTags,
                $requestId,
                $now,
            );

            return $this->redirect('/admin/forums?node=' . rawurlencode($forumId->value()));
        }

        throw new InvalidArgumentException('This ACP section has no supported mutation.');
    }

    /** @param array<string,mixed> $body */
    private function storeRoleIconImage(UploadedFile $upload): string
    {
        if (!$upload->isSuccessful() || $upload->size < 1 || $upload->size > 1_048_576
            || !is_uploaded_file($upload->temporaryPath)) {
            throw new InvalidArgumentException('Role icon image upload is invalid or exceeds 1 MB.');
        }
        $bytes = @file_get_contents($upload->temporaryPath);
        if (!is_string($bytes) || strlen($bytes) !== $upload->size) {
            throw new InvalidArgumentException('Role icon image could not be read.');
        }
        $image = @getimagesizefromstring($bytes);
        if (!is_array($image) || !isset($image['mime'], $image[0], $image[1])
            || $image[0] < 1 || $image[1] < 1 || $image[0] > 1024 || $image[1] > 1024) {
            throw new InvalidArgumentException('Role icon image must be at most 1024 by 1024 pixels.');
        }
        $extension = match ($image['mime']) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => throw new InvalidArgumentException('Only PNG, JPEG, and WebP role icons are supported.'),
        };

        $directory = rtrim($this->projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'role-icons';
        $uploadsRoot = dirname($directory);
        if (is_link($uploadsRoot) || is_link($directory)) {
            throw new InvalidArgumentException('Role icon upload directory may not be a symbolic link.');
        }
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new InvalidArgumentException('Role icon upload directory is unavailable.');
        }
        if (!is_writable($directory)) {
            throw new InvalidArgumentException('Role icon upload directory is not writable.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!is_uploaded_file($upload->temporaryPath) || !@move_uploaded_file($upload->temporaryPath, $target)) {
            throw new InvalidArgumentException('Role icon image could not be stored.');
        }

        return '/uploads/role-icons/' . $filename;
    }

    private static function allowedExistingRoleIcon(?string $value): ?string
    {
        return $value !== null && preg_match('#^/uploads/role-icons/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#D', $value) === 1
            ? $value
            : null;
    }

    private static function forumNodeFromBody(array $body): ForumNode
    {
        $rawId = self::optionalString($body, 'node_id', 32);
        $id = $rawId === null
            ? EntityId::fromString(bin2hex(random_bytes(16)))
            : self::hexId($rawId);
        $parent = self::optionalString($body, 'parent_id', 32);
        $parentId = $parent === null ? null : self::hexId($parent);
        $type = ForumNodeType::from(self::requiredString($body, 'node_type', 16));
        $title = self::requiredString($body, 'title', 150);
        $slug = ForumNodeSlug::fromString(self::requiredString($body, 'slug', 100));
        $description = self::optionalString($body, 'description', 500) ?? '';
        $sort = self::integer($body, 'sort_order', 0, 4294967295, 0);
        $visibility = ForumNodeVisibility::from(self::requiredString($body, 'visibility', 16));

        return match ($type) {
            ForumNodeType::Category => ForumNode::category(
                $id,
                $parentId,
                $title,
                $slug,
                $description,
                $sort,
                $visibility,
            ),
            ForumNodeType::Forum => ForumNode::forum(
                $id,
                $parentId,
                $title,
                $slug,
                new ForumSettings(
                    self::checked($body, 'allow_new_threads'),
                    self::checked($body, 'allow_replies'),
                    self::checked($body, 'require_thread_approval'),
                    self::checked($body, 'require_post_approval'),
                    ForumDefaultThreadSort::from(self::requiredString($body, 'default_thread_sort', 24)),
                    self::integer($body, 'threads_per_page', 5, 100, 20),
                ),
                $description,
                $sort,
                $visibility,
            ),
            ForumNodeType::Page => ForumNode::page(
                $id,
                $parentId,
                $title,
                $slug,
                self::optionalString($body, 'page_content', 65535) ?? '',
                $description,
                $sort,
                $visibility,
            ),
            ForumNodeType::Link => ForumNode::link(
                $id,
                $parentId,
                $title,
                $slug,
                ForumNodeLinkTarget::fromString(self::requiredString($body, 'link_target', 2048)),
                self::checked($body, 'link_new_window'),
                $description,
                $sort,
                $visibility,
            ),
        };
    }

    private function redirect(string $path): Response
    {
        return Response::redirect($this->basePath->prepend($path), 303)
            ->withHeader('Cache-Control', 'no-store');
    }

    private static function userListReturnQuery(Request $request): string
    {
        $query = $request->query();
        $parts = [];
        $search = $query['q'] ?? null;
        if (is_string($search) && strlen($search) <= 80 && preg_match('//u', $search) === 1 && $search !== '') {
            $parts[] = 'q=' . rawurlencode($search);
        }
        $page = $query['page'] ?? null;
        if (is_string($page) && preg_match('/^[1-9][0-9]{0,5}$/D', $page) === 1 && (int) $page > 1 && (int) $page <= 100000) {
            $parts[] = 'page=' . rawurlencode($page);
        }
        $status = $query['status'] ?? null;
        if (is_string($status) && $status !== 'all' && UserStatus::tryFrom($status) !== null) {
            $parts[] = 'status=' . rawurlencode($status);
        }
        $perPage = $query['per_page'] ?? null;
        if (is_string($perPage) && in_array($perPage, ['25', '50', '100'], true) && $perPage !== '50') {
            $parts[] = 'per_page=' . rawurlencode($perPage);
        }
        $group = $query['group'] ?? null;
        if (is_string($group) && strlen($group) <= 191
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $group) === 1
        ) {
            $parts[] = 'group=' . rawurlencode($group);
        }
        $role = $query['role'] ?? null;
        if (is_string($role) && strlen($role) <= 191
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $role) === 1
        ) {
            $parts[] = 'role=' . rawurlencode($role);
        }

        return $parts === [] ? '' : '&' . implode('&', $parts);
    }

    /** @param array<string,mixed> $query */
    private static function userStatusFilter(array $query): string
    {
        $status = $query['status'] ?? 'all';
        if (!is_string($status) || ($status !== 'all' && UserStatus::tryFrom($status) === null)) {
            throw new InvalidArgumentException('ACP user status filter is invalid.');
        }

        return $status;
    }

    /** @param array<string,mixed> $query */
    private static function userPerPage(array $query): int
    {
        $perPage = $query['per_page'] ?? '50';
        if (!is_string($perPage) || !in_array($perPage, ['25', '50', '100'], true)) {
            throw new InvalidArgumentException('ACP user page size is invalid.');
        }

        return (int) $perPage;
    }

    /** @param array<string,mixed> $query */
    /** @param array<string,mixed> $query */
    private static function queryPage(array $query): int
    {
        $raw = $query['page'] ?? '1';
        if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,5}$/D', $raw) !== 1) {
            throw new InvalidArgumentException('ACP user page is invalid.');
        }
        $page = (int) $raw;
        if ($page > 100000) {
            throw new InvalidArgumentException('ACP user page is out of range.');
        }

        return $page;
    }

    private static function queryString(array $query, string $key, int $max): string
    {
        $value = $query[$key] ?? '';
        if (!is_string($value) || strlen($value) > $max || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('ACP query value is invalid.');
        }

        return $value;
    }

    private static function optionalHexId(mixed $value): ?EntityId
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('ACP id is invalid.');
        }

        return self::hexId($value);
    }

    private static function hexId(string $value): EntityId
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $value) !== 1) {
            throw new InvalidArgumentException('ACP id is invalid.');
        }

        return EntityId::fromString($value);
    }

    /** @param array<string,mixed> $body */
    private static function requiredHexId(array $body, string $key): EntityId
    {
        return self::hexId(self::requiredString($body, $key, 32));
    }

    private static function optionalStoredId(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || strlen($value) > 191
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $value) !== 1
        ) {
            throw new InvalidArgumentException('ACP stored id is invalid.');
        }

        return $value;
    }

    /** @param array<string,mixed> $body */
    private static function requiredStoredId(array $body, string $key): string
    {
        $value = self::requiredString($body, $key, 191);
        return self::optionalStoredId($value)
            ?? throw new InvalidArgumentException('ACP stored id is invalid.');
    }

    /** @param array<string,mixed> $body */
    private static function requiredString(array $body, string $key, int $max): string
    {
        $value = $body[$key] ?? null;
        if (!is_string($value)) {
            throw new InvalidArgumentException('ACP field is invalid: ' . $key);
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > $max || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('ACP field is invalid: ' . $key);
        }

        return $value;
    }

    /** @param array<string,mixed> $body */
    private static function optionalString(array $body, string $key, int $max): ?string
    {
        $value = $body[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || strlen($value) > $max || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('ACP optional field is invalid: ' . $key);
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** @param array<string,mixed> $body */
    private static function integer(array $body, string $key, int $min, int $max, int $default): int
    {
        if (!array_key_exists($key, $body) || $body[$key] === '') {
            return $default;
        }
        $value = filter_var($body[$key], FILTER_VALIDATE_INT);
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException('ACP integer field is invalid: ' . $key);
        }

        return $value;
    }

    /** @param array<string,mixed> $body */
    private static function checked(array $body, string $key): bool
    {
        return ($body[$key] ?? null) === '1'
            || ($body[$key] ?? null) === 1
            || ($body[$key] ?? null) === true;
    }

    /** @return list<string> */
    private static function stringList(mixed $value, int $maxItems, int $maxLength): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value) || count($value) > $maxItems) {
            throw new InvalidArgumentException('ACP multi-value field is invalid.');
        }
        $result = [];
        foreach ($value as $entry) {
            if (!is_string($entry) || $entry === '' || strlen($entry) > $maxLength) {
                throw new InvalidArgumentException('ACP multi-value entry is invalid.');
            }
            $result[] = $entry;
        }

        return $result;
    }

    private static function color(?string $value): ?RoleColor
    {
        return $value === null ? null : RoleColor::fromHex($value);
    }

    /**
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return T|null
     */
    private static function enumOrNull(string $enum, ?string $value): ?\BackedEnum
    {
        if ($value === null) {
            return null;
        }
        $result = $enum::tryFrom($value);
        if (!$result instanceof $enum) {
            throw new InvalidArgumentException('ACP enum value is invalid.');
        }

        return $result;
    }
}
