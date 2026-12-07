<?php

declare(strict_types=1);

namespace Forwext\App\Web\Moderation;

use Forwext\App\Web\Auth\StaffAccessDeniedResponse;
use Forwext\App\Web\Profile\AuthSessionProfileViewerResolver;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Profile\StaffNavigation;
use Forwext\App\Web\Report\ReportServiceFactory;
use Forwext\Core\Audit\CoreAuditService;
use Forwext\Core\Audit\DatabaseAuditEventStore;
use Forwext\Core\Auth\Credential\DatabaseCredentialStore;
use Forwext\Core\Auth\Session\AuthSessionManager;
use Forwext\Core\Config\ConfigLoader;
use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Database\DatabaseConfig;
use Forwext\Core\Database\DatabaseConnection;
use Forwext\Core\Database\PdoConnectionFactory;
use Forwext\Core\Domain\Access\DatabaseUserAccessAssignmentProvider;
use Forwext\Core\Domain\Access\Permission\DatabasePermissionRuleRepository;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionEngine;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Event\DomainEventDispatcher;
use Forwext\Core\Domain\User\DatabaseUserRepository;
use Forwext\Core\Forum\Moderation\ContentModerationService;
use Forwext\Core\Forum\Moderation\DatabaseContentModerationRepository;
use Forwext\Core\Forum\Moderation\DatabaseModerationAuditStore;
use Forwext\Core\Forum\Moderation\ModerationOperationException;
use Forwext\Core\Forum\Moderation\ModerationReasonCode;
use Forwext\Core\Forum\Moderation\ModerationRequestId;
use Forwext\Core\Forum\Node\DatabaseForumNodeRepository;
use Forwext\Core\Http\Canonical\CanonicalUrl;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Moderation\Approval\ApprovalQueueRegistry;
use Forwext\Core\Moderation\Approval\ApprovalQueueService;
use Forwext\Core\Moderation\Approval\ForumApprovalQueueProvider;
use Forwext\Core\Portfolio\Moderation\PortfolioApprovalQueueProvider;
use Forwext\Core\Search\Lifecycle\DatabaseSearchIndexChangeStore;
use Forwext\Core\Moderation\Abuse\AbuseModerationService;
use Forwext\Core\Moderation\Abuse\AbuseOperationException;
use Forwext\Core\Moderation\Abuse\DatabaseAbuseRepository;
use Forwext\Core\Moderation\Discipline\DatabaseDisciplineAuthenticationAvailability;
use Forwext\Core\Moderation\Discipline\DatabaseDisciplineRepository;
use Forwext\Core\Moderation\Discipline\DisciplineActionType;
use Forwext\Core\Moderation\Discipline\DisciplineOperationException;
use Forwext\Core\Moderation\Discipline\DisciplineService;
use Forwext\Core\Moderation\Discipline\NotificationDisciplineNotifier;
use Forwext\Core\Moderation\Oversight\DatabaseModerationOversightStore;
use Forwext\Core\Moderation\Oversight\DatabaseOversightReviewerDirectory;
use Forwext\Core\Moderation\Oversight\DatabaseOversightReviewRepository;
use Forwext\Core\Moderation\Oversight\ModerationOversightService;
use Forwext\Core\Moderation\Oversight\ModerationOversightVerifier;
use Forwext\Core\Moderation\Oversight\OversightOperationException;
use Forwext\Core\Moderation\Oversight\OversightSelfReviewDeniedException;
use Forwext\Core\Moderation\Report\DatabaseReportRepository;
use Forwext\Core\Moderation\Report\ReportGroupNotFoundException;
use Forwext\Core\Moderation\Task\DatabaseModerationTaskRepository;
use Forwext\Core\Moderation\Task\ModerationTaskNotFoundException;
use Forwext\Core\Moderation\Task\ModerationTaskService;
use Forwext\Core\Moderation\Workspace\AbuseWorkspaceSource;
use Forwext\Core\Moderation\Workspace\ApprovalQueueWorkspaceSource;
use Forwext\Core\Moderation\Workspace\DisciplineWorkspaceSource;
use Forwext\Core\Moderation\Workspace\ModerationTaskWorkspaceSource;
use Forwext\Core\Moderation\Workspace\ModerationWorkspaceService;
use Forwext\Core\Moderation\Workspace\ReportWorkspaceSource;
use Forwext\Core\Notification\DatabaseNotificationRepository;
use Forwext\Core\Notification\NotificationDispatcher;
use Forwext\Core\Notification\NotificationRegistry;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\RuntimeCanonicalUrlResolver;
use Forwext\Core\Security\Secret\EncryptedFileSecretStore;
use Forwext\Core\Security\Secret\EnvironmentOrFileSecretKeyProvider;
use Forwext\Core\Security\Secret\SecretCipher;
use Forwext\Core\Security\Secret\SecretKey;
use Forwext\Core\Session\DatabaseSessionStore;
use Forwext\Core\Session\FileSessionStore;
use Forwext\Core\Session\SessionStore;
use InvalidArgumentException;
use RuntimeException;
use ValueError;

final class ModerationApplicationFactory
{
    private ConfigRepository $config;
    private CanonicalUrl $canonicalUrl;
    private BasePath $basePath;
    private ?DatabaseConnection $database = null;
    private ?ProfileViewerResolver $viewers = null;
    private ?PermissionAuthorizer $authorizer = null;

    public function __construct(private string $projectRoot)
    {
        if ($this->projectRoot === '') {
            throw new RuntimeException('Project root cannot be empty.');
        }
        $this->config = (new ConfigLoader())->load(
            $this->projectRoot . '/config/defaults.php',
            $this->projectRoot . '/config/generated.php',
        );
        $this->canonicalUrl = new CanonicalUrl(RuntimeCanonicalUrlResolver::resolve(
            $this->config->requireString('routing.canonical_url'),
        ));
        $this->basePath = $this->canonicalUrl->basePath();
    }

    public function handle(Request $request): ?Response
    {
        $path = parse_url($request->uri(), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }
        $routePath = $this->basePath->strip($path);
        if ($routePath === null || ($routePath !== '/moderation' && !str_starts_with($routePath, '/moderation/'))) {
            return null;
        }

        // Thread freshness is served by the main web router. Let those registered
        // endpoints continue there instead of treating them as unknown moderation URLs.
        if (in_array($routePath, ['/moderation/freshness', '/moderation/freshness/policy'], true)) {
            return null;
        }

        $actorId = $this->viewerResolver()->resolve($request);
        if ($actorId === null) {
            return $this->secure(Response::text('Unauthorized', 401));
        }

        $gate = new PermissionGate($this->permissionAuthorizer(), $actorId);
        $database = $this->database();
        $taskRepository = new DatabaseModerationTaskRepository($database);
        $reportRepository = new DatabaseReportRepository($database);
        $nodes = new DatabaseForumNodeRepository($database);
        $users = new DatabaseUserRepository($database);
        $oversightStore = new DatabaseModerationOversightStore($database);
        $audit = new DatabaseModerationAuditStore($database, $oversightStore);
        $coreAudit = new CoreAuditService(new DatabaseAuditEventStore($database), $gate);
        $oversightReviews = new DatabaseOversightReviewRepository($database);
        $oversightReviewers = new DatabaseOversightReviewerDirectory($database, $this->permissionAuthorizer());
        $oversightService = new ModerationOversightService(
            $database,
            $oversightStore,
            $oversightReviews,
            new ModerationOversightVerifier($oversightStore),
            $gate,
        );
        $disciplineRepository = new DatabaseDisciplineRepository($database);
        $abuseRepository = new DatabaseAbuseRepository($database);
        $disciplineNotifications = new NotificationRegistry();
        NotificationDisciplineNotifier::registerDefinitions($disciplineNotifications);
        $disciplineService = new DisciplineService(
            $database,
            $disciplineRepository,
            $users,
            $gate,
            $audit,
            new NotificationDisciplineNotifier(new NotificationDispatcher(
                $disciplineNotifications,
                new DatabaseNotificationRepository($database),
            )),
            new DomainEventDispatcher(),
        );
        $contentModeration = new ContentModerationService(
            $nodes,
            new DatabaseContentModerationRepository($database, $audit),
            $gate,
        );
        $approvalRegistry = new ApprovalQueueRegistry([
            new ForumApprovalQueueProvider($database, $nodes, $gate, $contentModeration),
            new PortfolioApprovalQueueProvider(
                $database,
                $gate,
                new DatabaseSearchIndexChangeStore($database),
                new \Forwext\Core\Audit\CoreAuditRecorder(
                    $database,
                    new DatabaseAuditEventStore($database),
                ),
            ),
        ]);
        $approvalService = new ApprovalQueueService($approvalRegistry, $gate);
        $abuseService = new AbuseModerationService(
            $database,
            $abuseRepository,
            $contentModeration,
            $gate,
            $audit,
        );
        $guard = new ModerationRequestGuard($this->canonicalUrl);
        $canManage = $gate->allows(PermissionKey::fromString('moderation.manage'));
        $canViewAudit = $gate->allows(PermissionKey::fromString('audit.view'));
        $canViewWorkspace = $gate->allows(PermissionKey::fromString('moderation.access'));
        $handler = new ModerationWorkspaceHandler(
            new ModerationWorkspaceService($gate, [
                ...($canManage ? [
                    new ReportWorkspaceSource($database, $reportRepository),
                    new ApprovalQueueWorkspaceSource($approvalRegistry),
                ] : []),
                new DisciplineWorkspaceSource(
                    $disciplineRepository,
                    $gate,
                    \Forwext\Core\Moderation\Workspace\ModerationWorkspaceSection::Warnings,
                    [DisciplineActionType::Warning, DisciplineActionType::Restriction],
                ),
                new DisciplineWorkspaceSource(
                    $disciplineRepository,
                    $gate,
                    \Forwext\Core\Moderation\Workspace\ModerationWorkspaceSection::Bans,
                    [DisciplineActionType::Suspension, DisciplineActionType::Ban],
                ),
                new AbuseWorkspaceSource($abuseRepository, $gate),
                ...($canManage ? [new ModerationTaskWorkspaceSource($taskRepository)] : []),
            ]),
            new ModerationTaskService(
                $database,
                $taskRepository,
                $gate,
                $audit,
            ),
            $guard,
            $this->basePath,
            $canManage,
            $canViewAudit,
        );
        $auditHandler = new CoreAuditHandler($coreAudit, $this->basePath, $canViewWorkspace);
        $oversightHandler = new OversightHandler(
            $oversightService,
            $guard,
            $this->basePath,
            new OversightCapabilities($gate->allows(PermissionKey::fromString('audit.review'))),
            $oversightReviewers,
            $canViewWorkspace,
        );
        $reportHandler = new ReportModerationHandler(
            ReportServiceFactory::create($database, $this->permissionAuthorizer(), $gate),
            $guard,
            $this->basePath,
            $canManage,
            $canViewAudit,
        );
        $approvalHandler = new ApprovalQueueHandler(
            $approvalService,
            $guard,
            $this->basePath,
            $canManage,
            $canViewAudit,
        );
        $disciplineHandler = new DisciplineHandler(
            $disciplineService,
            $users,
            $guard,
            $this->basePath,
            new DisciplineCapabilities(
                $gate->allows(PermissionKey::fromString(DisciplineService::WARNING_ISSUE_PERMISSION)),
                $gate->allows(PermissionKey::fromString(DisciplineService::WARNING_MANAGE_PERMISSION)),
                $gate->allows(PermissionKey::fromString(DisciplineService::RESTRICTION_MANAGE_PERMISSION)),
                $gate->allows(PermissionKey::fromString(DisciplineService::BAN_MANAGE_PERMISSION)),
                $gate->allows(PermissionKey::fromString(DisciplineService::REVOKE_PERMISSION)),
            ),
            $canViewAudit,
        );
        $abuseHandler = new AbuseHandler(
            $abuseService,
            $guard,
            $this->basePath,
            new AbuseCapabilities(
                $gate->allows(PermissionKey::fromString(AbuseModerationService::MANAGE_RULES_PERMISSION)),
                $gate->allows(PermissionKey::fromString(AbuseModerationService::CLEANUP_PERMISSION)),
            ),
            $canViewAudit,
        );

        try {
            if ($routePath === '/moderation') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($handler->view(), $actorId);
            }

            if ($routePath === '/moderation/oversight') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($oversightHandler->view($request), $actorId);
            }

            if (preg_match('#^/moderation/oversight/cases/([0-9a-f]{32})$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($oversightHandler->viewCase($matches[1]), $actorId);
            }

            if ($routePath === '/moderation/oversight/cases') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $oversightHandler->openCase($request);
            }

            if (preg_match('#^/moderation/oversight/cases/([0-9a-f]{32})/resolve$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $oversightHandler->resolveCase($request, $matches[1]);
            }

            if ($routePath === '/moderation/oversight/flags') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $oversightHandler->flag($request);
            }

            if (preg_match('#^/moderation/oversight/flags/([0-9a-f]{32})/resolve$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $oversightHandler->resolveFlag($request, $matches[1]);
            }

            if ($routePath === '/moderation/audit') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($auditHandler->view($request), $actorId);
            }

            if ($routePath === '/moderation/appeals') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                if (!$gate->allows(PermissionKey::fromString('moderation.appeal.review'))) {
                    return $this->permissionDenied($gate);
                }
                $appeals = $database->fetchAll(new \Forwext\Core\Database\CompiledQuery(
                    "SELECT ap.appeal_id,ap.action_id,ap.message,ap.submitted_at_utc,u.username,a.action_type,a.reason_text,staff.username AS staff_username,"
                    . "a.actor_user_id,a.expires_at_utc,a.revoked_at_utc FROM forwext_discipline_appeals ap "
                    . "INNER JOIN forwext_users u ON u.user_id=ap.user_id "
                    . "INNER JOIN forwext_discipline_actions a ON a.action_id=ap.action_id "
                    . "LEFT JOIN forwext_users staff ON staff.user_id=a.actor_user_id "
                    . "WHERE ap.status='pending' ORDER BY ap.submitted_at_utc ASC LIMIT 100",
                ));
                $cards = '';
                foreach ($appeals as $appeal) {
                    $id = (string) $appeal['appeal_id'];
                    $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $cards .= '<article class="surface-panel" style="padding:20px;margin:12px 0"><h2>' . $e((string) $appeal['username'])
                        . ' · ' . $e((string) $appeal['action_type']) . '</h2><p>' . $e((string) $appeal['reason_text'])
                        . '</p><p><strong>İtiraz:</strong> ' . nl2br($e((string) $appeal['message'])) . '</p><small>İşlemi yapan: '
                        . $e((string) ($appeal['staff_username'] ?? 'Sistem')) . ' · Gönderim: ' . $e((string) $appeal['submitted_at_utc'])
                        . ' UTC</small><form method="post" class="search-form" data-moderation-form action="'
                        . $e($this->basePath->prepend('/moderation/appeals/' . rawurlencode($id) . '/decision')) . '">'
                        . '<label><span>Karar</span><select name="decision_key"><option value="uphold">İşlemi koru ve itirazı reddet</option>'
                        . '<option value="overturn">İtirazı kabul et ve işlemi geri al</option></select></label>'
                        . '<label><span>Karar notu</span><textarea name="decision_note" required maxlength="1000"></textarea></label>'
                        . '<button type="submit">Kararı kaydet</button></form></article>';
                }
                if ($cards === '') {
                    $cards = '<section class="surface-panel" style="padding:24px">Bekleyen moderasyon itirazı yok.</section>';
                }
                $body = '<main class="discovery-page"><header class="surface-head"><span class="forum-eyebrow">MODERASYON</span>'
                    . '<h1>İtiraz kuyruğu</h1><p>İşlemi yapan yetkili kendi kararını inceleyemez. Kabul kararı yürürlükteki işlemi geri alır.</p></header>'
                    . $cards . '<script src="' . htmlspecialchars($this->basePath->prepend('/assets/moderation-workspace.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" defer></script></main>';
                return $this->withStaffNavigation($this->secure(Response::html($body)), $actorId);
            }

            if (preg_match('#^/moderation/appeals/([0-9a-f]{32})/decision$#D', $routePath, $appealMatch) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                if (!$guard->allows($request)) {
                    return $this->threadActionDeniedResponse($request, $gate);
                }
                if (!$gate->allows(PermissionKey::fromString('moderation.appeal.review'))) {
                    return $this->permissionDenied($gate);
                }
                $appealId = $appealMatch[1];
                $body = $request->parsedBody();
                $decision = $body['decision_key'] ?? null;
                $note = $body['decision_note'] ?? null;
                if (!is_string($decision) || !in_array($decision, ['uphold','overturn'], true)
                    || !is_string($note) || trim($note) === '' || strlen(trim($note)) > 1000
                ) {
                    throw new InvalidArgumentException('Appeal decision is invalid.');
                }
                $appeal = $database->fetchOne(new \Forwext\Core\Database\CompiledQuery(
                    "SELECT ap.appeal_id,ap.action_id,ap.user_id,a.actor_user_id,a.expires_at_utc,a.revoked_at_utc "
                    . "FROM forwext_discipline_appeals ap INNER JOIN forwext_discipline_actions a ON a.action_id=ap.action_id "
                    . "WHERE ap.appeal_id=:id AND ap.status='pending'",
                    ['id'=>$appealId],
                ));
                if ($appeal === null) {
                    throw new InvalidArgumentException('Appeal was already decided or was not found.');
                }
                if ($appeal['actor_user_id'] !== null && hash_equals((string) $appeal['actor_user_id'], $actorId->value())) {
                    throw new InvalidArgumentException('The original moderator cannot review their own decision.');
                }
                $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                $database->transaction(function () use ($database, $disciplineService, $appeal, $appealId, $decision, $note, $actorId, $now): void {
                    if ($decision === 'overturn' && $appeal['revoked_at_utc'] === null
                        && ($appeal['expires_at_utc'] === null || new \DateTimeImmutable((string) $appeal['expires_at_utc'], new \DateTimeZone('UTC')) > $now)
                    ) {
                        $disciplineService->revoke(
                            \Forwext\Core\Domain\Entity\EntityId::fromString((string) $appeal['action_id']),
                            'İtiraz kabul edildi: ' . trim((string) $note),
                            \Forwext\Core\Forum\Moderation\ModerationRequestId::generate(),
                            $now,
                        );
                    }
                    $changed = $database->execute(new \Forwext\Core\Database\CompiledQuery(
                        "UPDATE forwext_discipline_appeals SET status='resolved',reviewer_user_id=:reviewer,decision_key=:decision,decision_note=:note,decided_at_utc=:at "
                        . "WHERE appeal_id=:id AND status='pending'",
                        ['reviewer'=>$actorId->value(),'decision'=>$decision,'note'=>trim((string) $note),'at'=>$now->format('Y-m-d H:i:s.u'),'id'=>$appealId],
                    ));
                    if ($changed !== 1) {
                        throw new InvalidArgumentException('Appeal decision lost concurrent ownership.');
                    }
                    $database->execute(new \Forwext\Core\Database\CompiledQuery(
                        'INSERT INTO forwext_core_audit_events(audit_id,scope,actor_user_id,action,target_type,target_id,forum_node_id,reason_code,request_id,before_json,after_json,occurred_at_utc) '
                        . 'VALUES(:audit,\'moderation\',:actor,:action,\'discipline_appeal\',:target,NULL,\'appeal.decision\',:request,:before,:after,:at)',
                        ['audit'=>bin2hex(random_bytes(16)),'actor'=>$actorId->value(),
                            'action'=>$decision === 'overturn' ? 'moderation.discipline.appeal.overturn' : 'moderation.discipline.appeal.uphold',
                            'target'=>$appealId,'request'=>'appeal-' . $appealId,'before'=>'{"status":"pending"}',
                            'after'=>json_encode(['status'=>'resolved','decision'=>$decision,'note'=>trim((string) $note)], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                            'at'=>$now->format('Y-m-d H:i:s.u')],
                    ));
                });
                return $this->secure(Response::redirect($this->basePath->prepend('/moderation/appeals?decision=saved'), 303));
            }

            if ($routePath === '/moderation/oversight/reports') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                if (!$canViewAudit) {
                    return $this->permissionDenied($gate);
                }
                $reports = $database->fetchAll(new \Forwext\Core\Database\CompiledQuery(
                    'SELECT period_key,period_start_utc,period_end_utc,payload_json,created_at_utc '
                    . 'FROM forwext_staff_audit_reports ORDER BY period_start_utc DESC,period_key ASC LIMIT 100',
                ));
                $items = '';
                foreach ($reports as $report) {
                    $payload = json_decode((string) $report['payload_json'], true);
                    $events = is_array($payload) ? (int) ($payload['event_total'] ?? 0) : 0;
                    $period = (string) $report['period_key'] === 'weekly' ? 'Haftalık' : 'Aylık';
                    $items .= '<article class="surface-panel" style="padding:20px;margin:12px 0"><strong>'
                        . $period . ' moderasyon özeti</strong><p>'
                        . htmlspecialchars((string) $report['period_start_utc'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . ' – ' . htmlspecialchars((string) $report['period_end_utc'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . ' · ' . $events . ' denetim olayı</p><small>Oluşturulma: '
                        . htmlspecialchars((string) $report['created_at_utc'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . ' UTC</small></article>';
                }
                if ($items === '') {
                    $items = '<section class="surface-panel" style="padding:24px">Henüz rapor yok. Raporlar zamanlanmış yaşam döngüsü görevi çalıştıktan sonra burada görünür.</section>';
                }
                return $this->withStaffNavigation(Response::html(
                    '<main class="discovery-page"><header class="surface-head"><span class="forum-eyebrow">DENETİM</span>'
                    . '<h1>Haftalık ve aylık moderasyon raporları</h1><p>Kapalı dönemlerin özetleri.</p></header>'
                    . $items . '</main>',
                ), $actorId);
            }

            if ($routePath === '/moderation/approval') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                if (!$canManage) {
                    return $this->permissionDenied($gate);
                }
                return $this->withStaffNavigation($approvalHandler->view(), $actorId);
            }

            if ($routePath === '/moderation/approval/actions') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                if (!$canManage) {
                    return $this->permissionDenied($gate);
                }
                return $approvalHandler->moderate($request);
            }

            if ($routePath === '/moderation/thread-actions') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                if (!$guard->allows($request)) {
                    return $this->threadActionDeniedResponse($request, $gate);
                }
                $body = $request->parsedBody();
                $threadId = $body['thread_id'] ?? null;
                $action = $body['action'] ?? null;
                if (!is_string($threadId) || !is_string($action)) {
                    throw new InvalidArgumentException('Thread moderation action is invalid.');
                }
                $id = \Forwext\Core\Domain\Entity\EntityId::fromString($threadId);
                $postId = $body['post_id'] ?? null;
                if ($action === 'delete_post' && !is_string($postId)) {
                    throw new InvalidArgumentException('Post moderation target is invalid.');
                }
                $reason = ModerationReasonCode::fromString(
                    match ($action) {
                        'delete_post' => 'forum.post.delete',
                        'delete_thread' => 'forum.thread.delete',
                        default => 'forum.thread.' . $action,
                    },
                );
                $requestId = ModerationRequestId::generate();
                $at = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                switch ($action) {
                    case 'lock':
                        $contentModeration->lockThread($id, true, $reason, $requestId, $at);
                        $notice = 'locked';
                        break;
                    case 'unlock':
                        $contentModeration->lockThread($id, false, $reason, $requestId, $at);
                        $notice = 'unlocked';
                        break;
                    case 'stick':
                        $contentModeration->stickThread($id, true, $reason, $requestId, $at);
                        $notice = 'stuck';
                        break;
                    case 'unstick':
                        $contentModeration->stickThread($id, false, $reason, $requestId, $at);
                        $notice = 'unstuck';
                        break;
                    case 'delete_post':
                        $contentModeration->deletePost(
                            \Forwext\Core\Domain\Entity\EntityId::fromString($postId),
                            $reason,
                            $requestId,
                            $at,
                        );
                        $notice = 'post-deleted';
                        break;
                    case 'delete_thread':
                        $contentModeration->deleteThread($id, $reason, $requestId, $at);
                        $notice = 'thread-deleted';
                        break;
                    default:
                        throw new InvalidArgumentException('Unknown thread moderation action.');
                }

                $returnPath = $notice === 'thread-deleted'
                    ? '/forums?moderation=thread-deleted'
                    : '/threads/' . rawurlencode($threadId) . '?moderation=' . $notice;

                return $this->secure(Response::redirect($this->basePath->prepend($returnPath), 303));
            }

            if ($routePath === '/moderation/discipline') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($disciplineHandler->view($request), $actorId);
            }

            if ($routePath === '/moderation/discipline/warnings/new') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($disciplineHandler->issueWarningForm($request), $actorId);
            }

            if ($routePath === '/moderation/discipline/actions') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $disciplineHandler->issue($request);
            }

            if ($routePath === '/moderation/discipline/warning-definitions') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $disciplineHandler->saveWarningDefinition($request);
            }

            if (preg_match('#^/moderation/discipline/([0-9a-f]{32})/revoke$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $disciplineHandler->revoke($request, $matches[1]);
            }

            if ($routePath === '/moderation/abuse') {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                return $this->withStaffNavigation($abuseHandler->view(), $actorId);
            }

            if ($routePath === '/moderation/abuse/rules') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $abuseHandler->saveRule($request);
            }

            if ($routePath === '/moderation/abuse/events') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $abuseHandler->bulk($request);
            }

            if ($routePath === '/moderation/tasks') {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $handler->createTask($request);
            }

            if (preg_match('#^/moderation/tasks/([0-9a-f]{32})/status$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                return $handler->updateTaskStatus($request, $matches[1]);
            }

            if (preg_match('#^/moderation/reports/([0-9a-f]{32})$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Get) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET'));
                }
                if (!$canManage) {
                    return $this->permissionDenied($gate);
                }
                return $this->withStaffNavigation($reportHandler->view($matches[1]), $actorId);
            }

            if (preg_match('#^/moderation/reports/([0-9a-f]{32})/(assign|status|comments)$#D', $routePath, $matches) === 1) {
                if ($request->method() !== HttpMethod::Post) {
                    return $this->secure(Response::text('Method Not Allowed', 405)->withHeader('Allow', 'POST'));
                }
                if (!$canManage) {
                    return $this->permissionDenied($gate);
                }
                return match ($matches[2]) {
                    'assign' => $reportHandler->assign($request, $matches[1]),
                    'status' => $reportHandler->status($request, $matches[1]),
                    'comments' => $reportHandler->comment($request, $matches[1]),
                };
            }

            return $this->secure(Response::text('Not Found', 404));
        } catch (PermissionDeniedException) {
            return $this->threadActionDeniedResponse($request, $gate);
        } catch (ReportMutationGuardException|DisciplineMutationGuardException|AbuseMutationGuardException|OversightMutationGuardException|OversightSelfReviewDeniedException) {
            return $this->secure(Response::text('Forbidden', 403));
        } catch (ModerationTaskNotFoundException|ReportGroupNotFoundException) {
            return $this->secure(Response::text('Not Found', 404));
        } catch (ModerationOperationException|DisciplineOperationException|AbuseOperationException|OversightOperationException) {
            return $this->secure(Response::text('Conflict', 409));
        } catch (InvalidArgumentException|ValueError) {
            return $this->secure(Response::text('Bad Request', 400));
        }
    }

    private function viewerResolver(): ProfileViewerResolver
    {
        if ($this->viewers === null) {
            $this->viewers = new AuthSessionProfileViewerResolver(
                new AuthSessionManager(
                    $this->sessionStore(),
                    new DatabaseCredentialStore($this->database()),
                    $this->config->requireInt('authentication.session.ttl_seconds'),
                ),
                new DatabaseUserRepository($this->database()),
                $this->config->requireString('authentication.session.cookie_name'),
                new DatabaseDisciplineAuthenticationAvailability($this->database()),
            );
        }
        return $this->viewers;
    }

    private function permissionAuthorizer(): PermissionAuthorizer
    {
        return $this->authorizer ??= new PermissionAuthorizer(
            new PermissionEngine(new DatabasePermissionRuleRepository($this->database())),
            new DatabaseUserAccessAssignmentProvider($this->database()),
        );
    }

    private function sessionStore(): SessionStore
    {
        return match ($this->config->requireString('session.driver')) {
            'file' => new FileSessionStore($this->projectPath($this->config->requireString('session.path'))),
            'database' => new DatabaseSessionStore($this->database()),
            default => throw new RuntimeException(
                'Configured session driver requires an explicit advanced-runtime moderation composition.',
            ),
        };
    }

    private function database(): DatabaseConnection
    {
        if ($this->database !== null) {
            return $this->database;
        }
        $secrets = new EncryptedFileSecretStore(
            $this->projectPath($this->config->requireString('security.secret_store_path')),
            new SecretCipher($this->masterKey()),
        );
        $password = $secrets->get($this->config->requireString('database.password_secret'));
        if ($password === null) {
            throw new RuntimeException('Database password secret is unavailable.');
        }
        $socket = $this->config->get('database.unix_socket');
        if ($socket !== null && !is_string($socket)) {
            throw new RuntimeException('Database unix socket configuration is invalid.');
        }
        $this->database = (new PdoConnectionFactory())->create(new DatabaseConfig(
            $this->config->requireString('database.host'),
            $this->config->requireInt('database.port'),
            $this->config->requireString('database.name'),
            $this->config->requireString('database.username'),
            $password,
            $this->config->requireString('database.charset'),
            $this->config->requireInt('database.connect_timeout_seconds'),
            $socket,
        ));
        return $this->database;
    }

    private function masterKey(): SecretKey
    {
        return (new EnvironmentOrFileSecretKeyProvider(
            $this->projectPath($this->config->requireString('security.master_key_file')),
            $this->config->requireString('security.master_key_environment'),
        ))->load();
    }

    private function projectPath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new RuntimeException('Configured project path is invalid.');
        }
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/D', $path) === 1) {
            return $path;
        }
        return $this->projectRoot . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }

    private function secure(Response $response): Response
    {
        return $response
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function withStaffNavigation(Response $response, EntityId $actor): Response
    {
        if (!str_starts_with(strtolower($response->headers()->first('Content-Type') ?? ''), 'text/html')) {
            return $response;
        }

        $links = StaffNavigation::render(StaffNavigation::links($actor, $this->permissionAuthorizer()), $this->basePath);
        $body = str_replace(
            '<span class="utility-locale">Türkçe⌄</span></nav>',
            '<span class="utility-locale">Türkçe⌄</span>' . $links . '</nav>',
            $response->body(),
            $replacements,
        );
        if ($replacements === 0) {
            return $response;
        }

        return Response::html($body, $response->status())->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function permissionDenied(PermissionGate $gate, ?string $returnPath = null): Response
    {
        $canReturnToModeration = $gate->allows(PermissionKey::fromString('moderation.access'));
        return $this->secure(StaffAccessDeniedResponse::create(
            $this->basePath,
            $gate->allows(PermissionKey::fromString('acp.access')),
            $returnPath ?? ($canReturnToModeration ? '/moderation' : null),
        ));
    }

    private function threadActionReturnPath(Request $request): ?string
    {
        $requestPath = parse_url($request->uri(), PHP_URL_PATH);
        if (!is_string($requestPath) || $this->basePath->strip($requestPath) !== '/moderation/thread-actions') {
            return null;
        }
        $threadId = $request->parsedBody()['thread_id'] ?? null;
        if (!is_string($threadId) || preg_match('/^[a-f0-9]{32}$/D', $threadId) !== 1) {
            return null;
        }

        return '/threads/' . $threadId;
    }

    private function threadActionDeniedResponse(Request $request, PermissionGate $gate): Response
    {
        $returnPath = $this->threadActionReturnPath($request);
        if ($returnPath === null) {
            return $this->permissionDenied($gate);
        }

        return $this->secure(Response::redirect(
            $this->basePath->prepend($returnPath . '?moderation=denied'),
            303,
        ));
    }
}
