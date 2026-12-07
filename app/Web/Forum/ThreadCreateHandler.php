<?php

declare(strict_types=1);

namespace Forwext\App\Web\Forum;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\App\Web\Editor\RichEditorView;
use Forwext\Core\Content\Pipeline\ContentPipeline;
use Forwext\Core\Database\TransactionalQueryExecutor;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionGate;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Discord\DiscordForumNotifier;
use Forwext\Core\Forum\Attachment\AttachmentOperationException;
use Forwext\Core\Forum\Attachment\AttachmentService;
use Forwext\Core\Forum\Node\ForumNode;
use Forwext\Core\Forum\Node\ForumNodeAuthorization;
use Forwext\Core\Forum\Node\ForumNodeHierarchy;
use Forwext\Core\Forum\Node\ForumNodeRepository;
use Forwext\Core\Forum\Node\ForumNodeSlug;
use Forwext\Core\Forum\Node\ForumNodeType;
use Forwext\Core\Forum\Editor\EditorLimits;
use Forwext\Core\Forum\Editor\EditorSurface;
use Forwext\Core\Forum\Metadata\CustomFieldDefinition;
use Forwext\Core\Forum\Metadata\CustomFieldTarget;
use Forwext\Core\Forum\Metadata\CustomFieldType;
use Forwext\Core\Forum\Metadata\ForumContentConfiguration;
use Forwext\Core\Forum\Metadata\ForumMetadataRepository;
use Forwext\Core\Forum\Metadata\MetadataId;
use Forwext\Core\Forum\Metadata\TagName;
use Forwext\Core\Forum\Metadata\ThreadMetadata;
use Forwext\Core\Forum\Post\PostBody;
use Forwext\Core\Forum\Post\PostOperationException;
use Forwext\Core\Forum\Post\PostRepository;
use Forwext\Core\Forum\Post\PostService;
use Forwext\Core\Forum\Post\ThreadPublishingService;
use Forwext\Core\Forum\State\DiscussionStateRepository;
use Forwext\Core\Forum\State\DiscussionStateService;
use Forwext\Core\Forum\State\DiscussionStateException;
use Forwext\Core\Forum\State\DraftConflictException;
use Forwext\Core\Forum\State\DraftTargetType;
use Forwext\Core\Forum\Thread\ThreadCreationService;
use Forwext\Core\Forum\Thread\ThreadModerationState;
use Forwext\Core\Forum\Thread\ThreadOperationException;
use Forwext\Core\Forum\Thread\ThreadPermission;
use Forwext\Core\Forum\Thread\ThreadRepository;
use Forwext\Core\Forum\Thread\ThreadTitle;
use Forwext\Core\Forum\Thread\ThreadTypeKey;
use Forwext\Core\Forum\Thread\ThreadTypeRegistry;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Routing\Router;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;
use Throwable;

final readonly class ThreadCreateHandler implements RequestHandlerInterface
{
    public function __construct(
        private TransactionalQueryExecutor $database,
        private ForumNodeRepository $nodes,
        private ThreadRepository $threads,
        private PostRepository $posts,
        private ThreadTypeRegistry $types,
        private ProfileViewerResolver $viewers,
        private PermissionAuthorizer $authorizer,
        private ContentPipeline $pipeline,
        private AttachmentServiceResolver $attachmentServices,
        private DiscussionStateRepository $discussionState,
        private ForumMetadataRepository $forumMetadata,
        private BasePath $basePath,
        private ?DiscordForumNotifier $discordNotifier = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::text('Authentication required.', 401)->withHeader('Cache-Control', 'no-store');
        }

        $forum = $this->forum($request);
        if ($forum === null) {
            return Response::text('Not Found', 404);
        }

        $gate = new PermissionGate($this->authorizer, $actor);
        try {
            $hierarchy = new ForumNodeHierarchy($this->nodes->all());
            (new ForumNodeAuthorization($gate))->requireView($hierarchy, $forum->id());
            $gate->require(ThreadPermission::Create->key(), $forum->id());
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }

        $settings = $forum->forumSettings();
        if ($settings === null || !$settings->allowNewThreads()) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }

        $query = $request->query();
        if ($request->method() === HttpMethod::Get && ($query['tag_suggestions'] ?? null) === '1') {
            return $this->tagSuggestions($forum, $query['q'] ?? null);
        }

        if ($request->method() === HttpMethod::Post) {
            return $this->submit($request, $forum, $actor, $gate);
        }

        try {
            $draft = $this->stateService($gate)->threadDraft($forum->id());
            $query = $request->query();
            $draftNotice = ($query['from_forum_switch'] ?? null) === '1'
                ? 'Önceki forumdaki taslağın kaydedildi. Seçtiğin forumda yeni bir konu oluşturabilirsin.'
                : (($query['draft'] ?? null) === 'saved'
                ? 'Taslağın kaydedildi. Başlık, içerik ve konu ayrıntıları bu taslakta korunuyor.'
                : null);
            if ($draftNotice !== null && ($query['attachment_warning'] ?? null) === '1') {
                $draftNotice .= ' Ek dosyalar taslak metnine dahil değil; bu sayfadan ayrılıp daha sonra döneceksen dosyaları yeniden eklemen gerekir.';
            }
            return $this->view(
                $request,
                $forum,
                $actor,
                false,
                $draft?->titleSource() ?? '',
                $draft?->bodySource() ?? '',
                [],
                $draft?->revision() ?? 0,
                $draftNotice,
                $draft?->metadata() ?? [],
            );
        } catch (DiscussionStateException|PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }
    }

    private function tagSuggestions(ForumNode $forum, mixed $rawQuery): Response
    {
        if (!is_string($rawQuery) || strlen($rawQuery) > 64) {
            return Response::json(['tags'=>[]], 400)
                ->withHeader('Cache-Control', 'private, no-store');
        }
        $query = trim($rawQuery);
        if ($query === '' || !$this->forumMetadata->configuration($forum->id())->tagsEnabled()) {
            return Response::json(['tags'=>[]])
                ->withHeader('Cache-Control', 'private, no-store');
        }

        $tags = $this->forumMetadata->autocompleteTags($query, 8);
        return Response::json([
            'tags'=>array_map(static fn ($tag): string => $tag->name()->value(), $tags),
        ])->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function submit(Request $request, ForumNode $forum, EntityId $actor, PermissionGate $gate): Response
    {
        $body = $request->parsedBody();
        $title = $body['title'] ?? null;
        $message = $body['body'] ?? null;
        $intent = $body['intent'] ?? 'publish';
        $draftRevision = 0;
        $attachmentIds = [];
        $metadataInput = [];

        try {
            $metadataInput = self::metadataInput($body);
            $draftRevision = self::draftRevision($body['draft_revision'] ?? '0');
            if ($intent === 'save_draft') {
                if (!is_string($title) || !is_string($message)) {
                    throw new InvalidArgumentException('Draft form is incomplete.');
                }
                $nextForumSlug = $body['next_forum_slug'] ?? '';
                if (!is_string($nextForumSlug)) {
                    throw new InvalidArgumentException('Selected forum is invalid.');
                }
                $nextForumSlug = trim($nextForumSlug);
                $nextForum = $nextForumSlug === '' ? null : $this->selectableForumBySlug($actor, $nextForumSlug);
                if ($nextForumSlug !== '' && $nextForum === null) {
                    return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
                }
                if ($nextForum !== null && $nextForum->id()->equals($forum->id())) {
                    $nextForum = null;
                }
                $attachmentIds = StagedAttachmentInput::fromRequest($request);
                $this->stateService($gate)->saveThreadDraft(
                    $forum->id(),
                    trim($title) === '' ? null : $title,
                    $message,
                    $draftRevision,
                    $this->now(),
                    $metadataInput,
                );
                $targetForum = $nextForum ?? $forum;
                $location = $this->basePath->prepend('/forums/' . rawurlencode($targetForum->slug()->value()) . '/new-thread')
                    . ($nextForum !== null
                        ? '?from_forum_switch=1' . ($attachmentIds === [] ? '' : '&attachment_warning=1')
                        : '?draft=saved' . ($attachmentIds === [] ? '' : '&attachment_warning=1'));
                return Response::text('', 303)
                    ->withHeader('Location', $location)
                    ->withHeader('Cache-Control', 'no-store');
            }
            if ($intent !== 'publish') {
                throw new InvalidArgumentException('Unknown thread form action.');
            }
            if (!is_string($title) || !is_string($message)) {
                throw new InvalidArgumentException('Thread form is incomplete.');
            }

            $attachmentIds = StagedAttachmentInput::fromRequest($request);
            $now = $this->now();
            $attachmentService = $this->attachmentServices->forActor($actor);
            foreach ($attachmentIds as $attachmentId) {
                $attachmentService->validateTemporaryForForum($attachmentId, $forum->id(), $now);
            }
            $threadMetadata = $this->threadMetadataForSubmission($forum, $metadataInput);
            $contentConfiguration = $this->forumMetadata->configuration($forum->id());

            $postService = new PostService(
                $this->nodes,
                $this->threads,
                $this->types,
                $this->posts,
                $gate,
                pipeline: $this->pipeline,
            );
            $creator = new ThreadCreationService(
                $this->nodes,
                $this->threads,
                $this->types,
                $gate,
                pipeline: $this->pipeline,
            );
            $published = (new ThreadPublishingService(
                $this->database,
                $creator,
                $postService,
            ))->publish(
                $forum->id(),
                ThreadTypeKey::fromString('discussion'),
                ThreadTitle::fromString($title),
                PostBody::fromString($message),
                $now,
                function ($thread) use ($threadMetadata, $contentConfiguration): void {
                    $this->forumMetadata->replaceThreadMetadata(
                        $thread->id(),
                        $threadMetadata,
                        $contentConfiguration->allowNewTags(),
                    );
                },
            );

            $attachmentWarning = !$this->finalizeAttachments(
                $attachmentService,
                $attachmentIds,
                $published->firstPost->id(),
                $now,
            );

            try {
                $this->stateService($gate)->deleteDraft(DraftTargetType::NewThread, $forum->id());
            } catch (Throwable) {
                error_log('Forwext published thread draft cleanup failed.');
            }

            if ($published->thread->moderationState() !== ThreadModerationState::Visible) {
                return Response::text('', 303)
                    ->withHeader(
                        'Location',
                        $this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()) . '?submitted=1')
                            . ($attachmentWarning ? '&attachment_warning=1' : ''),
                    )
                    ->withHeader('Cache-Control', 'no-store');
            }

            try {
                $this->discordNotifier?->newThread(
                    $forum->title(),
                    $published->thread->title()->value(),
                    $published->thread->id()->value(),
                );
            } catch (Throwable $failure) {
                error_log('Forwext Discord forum notification failed (' . $failure::class . ').');
            }

            $location = $this->basePath->prepend('/threads/' . rawurlencode($published->thread->id()->value()))
                . ($attachmentWarning ? '?attachment_warning=1' : '');

            return Response::text('', 303)
                ->withHeader('Location', $location)
                ->withHeader('Cache-Control', 'no-store');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (DraftConflictException) {
            try {
                $latest = $this->stateService($gate)->threadDraft($forum->id());
            } catch (DiscussionStateException|PermissionDeniedException) {
                $latest = null;
            }
            return $this->view(
                $request,
                $forum,
                $actor,
                true,
                is_string($title) ? $title : '',
                is_string($message) ? $message : '',
                $attachmentIds,
                $latest?->revision() ?? 0,
                'Taslak başka bir sekmede güncellendi. Buradaki metni korudum; kaydet düğmesine yeniden basarsan bu metin en son sürüm olarak kaydedilir.',
                $metadataInput,
            );
        } catch (DiscussionStateException) {
            return $this->view(
                $request,
                $forum,
                $actor,
                true,
                is_string($title) ? $title : '',
                is_string($message) ? $message : '',
                $attachmentIds,
                $draftRevision,
                'Taslak şu anda kaydedilemedi. Metnin bu formda korunuyor; yeniden deneyebilirsin.',
                $metadataInput,
            );
        } catch (InvalidArgumentException|ThreadOperationException|PostOperationException|AttachmentOperationException) {
            return $this->view(
                $request,
                $forum,
                $actor,
                true,
                is_string($title) ? $title : '',
                is_string($message) ? $message : '',
                $attachmentIds,
                $draftRevision,
                $intent === 'save_draft'
                    ? 'Taslak kaydedilemedi. Başlık ve mesaj sınırlarını kontrol edip yeniden deneyin.'
                    : 'Konu oluşturulamadı. Başlık, etiket, önek ve gerekli konu alanlarını kontrol edip tekrar deneyin.',
                $metadataInput,
            );
        }
    }

    private function view(
        Request $request,
        ForumNode $forum,
        EntityId $actor,
        bool $error,
        string $title = '',
        string $message = '',
        array $attachmentIds = [],
        int $draftRevision = 0,
        ?string $notice = null,
        array $metadata = [],
    ): Response {
        $token = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        if (!is_string($token) || $token === '') {
            return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
        }

        $forumUrl = $this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()));
        $action = $this->basePath->prepend('/forums/' . rawurlencode($forum->slug()->value()) . '/new-thread');

        $quota = $this->attachmentServices->quota();
        $maxFileSize = self::formatBytes($quota->maxFileBytes);
        $maxTotalSize = self::formatBytes($quota->maxTemporaryBytes);
        $maxAttachments = StagedAttachmentInput::MAX_ATTACHMENTS_PER_SUBMISSION;
        $metadata = self::metadataInput($metadata);
        $configuration = $this->forumMetadata->configuration($forum->id());
        $prefixes = $this->forumMetadata->prefixesForForum($forum->id());
        $prefixHtml = '';
        if ($prefixes !== []) {
            $options = '<option value="">Önek seçmeden devam et</option>';
            foreach ($prefixes as $prefix) {
                $selected = $metadata['prefix_id'] === $prefix->id()->value() ? ' selected' : '';
                $options .= '<option value="' . self::e($prefix->id()->value()) . '"' . $selected . '>'
                    . self::e($prefix->name()) . '</option>';
            }
            $prefixHtml = '<label class="thread-create-prefix"><span>Konu öneki</span><select name="prefix_id">'
                . $options . '</select></label>';
        }
        $tagsHtml = '';
        if ($configuration->tagsEnabled() && $configuration->maxTags() > 0) {
            $tagsHtml = '<div class="thread-create-tags"><span class="thread-create-tags-label">Etiketler</span>'
                . '<span class="thread-tag-editor" data-thread-tag-editor data-max-tags="' . $configuration->maxTags()
                . '" data-suggest-endpoint="' . self::e($action . '?tag_suggestions=1') . '">'
                . '<span class="thread-tag-list" data-thread-tag-list aria-label="Eklenen etiketler"></span>'
                . '<input type="text" name="tags" data-thread-tag-entry maxlength="320" value="'
                . self::e($metadata['tags']) . '" placeholder="Etiket yazıp Enter’a bas" aria-label="Etiket ara veya ekle"'
                . ' aria-autocomplete="list" aria-controls="thread-create-tag-suggestions" aria-expanded="false"'
                . ' aria-describedby="thread-create-tags-help">'
                . '<input type="hidden" data-thread-tag-value value=""></span>'
                . '<div class="thread-tag-suggestions" id="thread-create-tag-suggestions" data-thread-tag-suggestions'
                . ' role="listbox" aria-label="Mevcut etiket önerileri" hidden></div>'
                . '<small id="thread-create-tags-help">Bir etiketi Enter veya virgülle ekle; çipteki × ile kaldır.'
                . ' En fazla ' . $configuration->maxTags() . ' etiket seçebilirsin.'
                . (!$configuration->allowNewTags() ? ' Yeni etiket kapalı; yalnızca mevcut etiketleri seç.' : '')
                . ' Uygun etiketler konunun bulunmasını kolaylaştırır; arama sıralamasını garanti etmez.'
                . '<span class="thread-tag-status" data-thread-tag-status aria-live="polite"></span>'
                . '<output class="thread-tag-count" data-thread-tag-count aria-live="polite">0 / '
                . $configuration->maxTags() . '</output></div>';
        }
        $customFieldsHtml = $this->renderThreadFields($configuration, $metadata['field_values']);
        $selectableForums = $this->selectableForums($actor);
        $categoryOptions = '';
        foreach ($selectableForums as $selectableForum) {
            $target = $this->basePath->prepend('/forums/' . rawurlencode($selectableForum->slug()->value()) . '/new-thread');
            $selected = $selectableForum->id()->equals($forum->id()) ? ' selected' : '';
            $categoryOptions .= '<option value="' . self::e($target) . '" data-forum-slug="'
                . self::e($selectableForum->slug()->value()) . '"' . $selected . '>'
                . self::e($selectableForum->title()) . '</option>';
        }
        $categoryHtml = '<label class="thread-create-category"><span>Kategori <b aria-hidden="true">*</b></span>'
            . '<select id="thread-create-forum" data-thread-create-forum aria-describedby="thread-create-forum-help"'
            . (count($selectableForums) < 2 ? ' disabled' : '') . '>' . $categoryOptions . '</select>'
            . '<small id="thread-create-forum-help">Yalnızca konu açma iznin bulunan forumlar listelenir.</small></label>';
        $metadataFieldCount = 1 + ($prefixHtml === '' ? 0 : 1) + ($tagsHtml === '' ? 0 : 1);

        $html = '<section class="forum-compose">'
            . '<header class="forum-compose-head"><div><span class="forum-eyebrow">KONU OLUŞTUR</span>'
            . '<h1>Yeni bir konu <em>oluştur.</em></h1>'
            . '<p>Fikirlerini paylaş, sorularını sor veya topluluğa katkıda bulun.</p></div></header>'
            . '<nav class="breadcrumbs forum-compose-breadcrumbs" aria-label="Sayfa yolu">'
            . '<a href="' . self::e($this->basePath->prepend('/')) . '">Ana Sayfa</a>'
            . '<span aria-hidden="true">›</span><a href="' . self::e($this->basePath->prepend('/forums')) . '">Forumlar</a>'
            . '<span aria-hidden="true">›</span><a href="' . self::e($forumUrl) . '">' . self::e($forum->title()) . '</a>'
            . '<span aria-hidden="true">›</span><span aria-current="page">Yeni konu</span></nav>'
            . ($notice !== null
                ? '<div class="forum-compose-' . ($error ? 'error' : 'notice') . '" role="' . ($error ? 'alert' : 'status') . '" aria-live="polite">' . self::e($notice) . '</div>'
                : '')
            . '<div class="forum-compose-layout">'
            . '<form class="forum-compose-form card" method="post" action="' . self::e($action) . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($token) . '">'
            . '<input type="hidden" name="draft_revision" value="' . max(0, $draftRevision) . '">'
            . '<input type="hidden" name="next_forum_slug" value="">'
            . '<div class="forum-compose-section-head"><div><h2>Konu bilgileri</h2>'
            . '<p>Başlık ve mesajını ekleyerek topluluğa katkıda bulun.</p></div></div>'
            . '<label><span>Konu başlığı <b aria-hidden="true">*</b></span><input id="thread-create-title" type="text" name="title" maxlength="200" required autocomplete="off" placeholder="Konunun başlığını yaz…" value="'
            . self::e($title) . '"><span class="forum-compose-title-meta"><span>Açık ve anlaşılır bir başlık kullan.</span>'
            . '<output data-thread-title-count aria-live="polite">' . mb_strlen($title, 'UTF-8') . ' / 200</output></span></label>'
            . '<div class="thread-create-metadata' . ($metadataFieldCount === 1 ? ' thread-create-metadata--single' : '')
            . '">' . $categoryHtml . $prefixHtml . $tagsHtml . '</div>'
            . $customFieldsHtml
            . RichEditorView::render(
                'body',
                $message,
                EditorSurface::Thread,
                new EditorLimits(),
                $this->basePath,
                'thread-create-editor',
                null,
                $forum->id(),
                $attachmentIds,
            )
            . '<div class="forum-compose-actions"><a class="fx-btn" href="' . self::e($forumUrl) . '">İptal</a>'
            . '<button class="fx-btn" type="submit" name="intent" value="save_draft" formnovalidate>Taslağı kaydet</button>'
            . '<button class="fx-btn fx-btn--primary" type="submit" name="intent" value="publish">Konuyu oluştur</button></div></form>'
            . '<aside class="forum-compose-sidebar" aria-label="Konu oluşturma yardımı">'
            . '<section class="forum-compose-side-card"><h2><span aria-hidden="true">✧</span> Yazım ipuçları</h2>'
            . '<ul><li>Açık ve anlaşılır bir başlık yaz.</li><li>Konunu doğru forumda paylaş.</li>'
            . '<li>Gerekli ayrıntıları ve örnekleri ekle.</li><li>Saygılı ve anlaşılır bir dil kullan.</li></ul></section>'
            . '<section class="forum-compose-side-card"><h2><span aria-hidden="true">✓</span> Topluluk kuralları</h2>'
            . '<ul><li>Önce benzer konuları aramayı dene.</li><li>Kişisel bilgileri ve yanıltıcı bağlantıları paylaşma.</li>'
            . '<li>Yasalara ve topluluk kurallarına uygun içerik paylaş.</li></ul>'
            . '<a class="forum-compose-side-link" href="' . self::e($this->basePath->prepend('/help/terms')) . '">Kullanım koşullarını oku <span aria-hidden="true">→</span></a></section>'
            . '<section class="forum-compose-side-card forum-compose-attachment-card"><h2><span aria-hidden="true">⌁</span> Ek dosyalar</h2>'
            . '<dl><div><dt>Dosya başına</dt><dd>' . self::e($maxFileSize) . '</dd></div>'
            . '<div><dt>Toplam geçici alan</dt><dd>' . self::e($maxTotalSize) . '</dd></div>'
            . '<div><dt>En fazla dosya</dt><dd>' . $maxAttachments . '</dd></div></dl>'
            . '<p>JPG, PNG, GIF, WebP, PDF ve ZIP. Dosyalar yükleme sırasında güvenlik denetiminden geçer.</p></section>'
            . '</aside></div></section>';

        return Response::html(ProfileHtml::page(
            'Yeni konu',
            $html,
            $this->basePath,
            breadcrumbs: new BreadcrumbTrail([]),
            authenticated: true,
            viewerId: $actor->value(),
            staffAuthorizer: $this->authorizer,
            headAssets: RichEditorView::assets($this->basePath)
                . '<script src="' . self::e($this->basePath->prepend('/assets/thread-create.js')) . '" defer></script>',
        ), $error ? 422 : 200)->withHeader('Cache-Control', 'private, no-store');
    }

    /** @return list<ForumNode> Forums the current member can view and create threads in. */
    private function selectableForums(EntityId $actor): array
    {
        $nodes = $this->nodes->all();
        $hierarchy = new ForumNodeHierarchy($nodes);
        $authorization = new ForumNodeAuthorization(new PermissionGate($this->authorizer, $actor));
        $forums = [];

        foreach ($nodes as $node) {
            if ($node->type() !== ForumNodeType::Forum
                || $node->forumSettings()?->allowNewThreads() !== true
                || !$authorization->canView($hierarchy, $node->id())
                || !$this->authorizer->allows($actor, ThreadPermission::Create->key(), $node->id())
            ) {
                continue;
            }
            $forums[] = $node;
        }

        usort($forums, static fn (ForumNode $left, ForumNode $right): int =>
            [$left->title(), $left->slug()->value()] <=> [$right->title(), $right->slug()->value()]
        );

        return $forums;
    }

    private function selectableForumBySlug(EntityId $actor, string $slug): ?ForumNode
    {
        foreach ($this->selectableForums($actor) as $forum) {
            if ($forum->slug()->value() === $slug) {
                return $forum;
            }
        }

        return null;
    }

    /** @return array{prefix_id:string,tags:string,field_values:array<string,string>} */
    private static function metadataInput(array $source): array
    {
        $prefixId = $source['prefix_id'] ?? '';
        $tags = $source['tags'] ?? '';
        $fieldValues = $source['field_values'] ?? [];
        if (!is_string($prefixId) || !is_string($tags) || !is_array($fieldValues)) {
            throw new InvalidArgumentException('Thread metadata input is malformed.');
        }
        $normalizedFields = [];
        foreach ($fieldValues as $key => $value) {
            if (!is_string($key) || (!is_string($value) && !is_int($value) && !is_bool($value))) {
                throw new InvalidArgumentException('Thread custom field input is malformed.');
            }
            $normalizedFields[$key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }
        return ['prefix_id'=>$prefixId, 'tags'=>$tags, 'field_values'=>$normalizedFields];
    }

    /** @param array{prefix_id:string,tags:string,field_values:array<string,string>} $input */
    private function threadMetadataForSubmission(ForumNode $forum, array $input): ThreadMetadata
    {
        $configuration = $this->forumMetadata->configuration($forum->id());
        $prefixId = null;
        if ($input['prefix_id'] !== '') {
            $prefixId = MetadataId::fromStored($input['prefix_id']);
            $allowed = false;
            foreach ($this->forumMetadata->prefixesForForum($forum->id()) as $prefix) {
                if ($prefix->id()->equals($prefixId)) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                throw new InvalidArgumentException('Seçilen konu öneki bu forumda kullanılamıyor.');
            }
        }

        $tagNames = [];
        if (trim($input['tags']) !== '') {
            if (!$configuration->tagsEnabled()) {
                throw new InvalidArgumentException('Bu forumda konu etiketleri kapalı.');
            }
            foreach (preg_split('/[,\n]+/u', $input['tags']) ?: [] as $value) {
                if (trim($value) !== '') {
                    $tagName = TagName::fromString($value);
                    if (!$configuration->allowNewTags()) {
                        $existing = $this->forumMetadata->autocompleteTags($tagName->value(), 20);
                        $isExisting = false;
                        foreach ($existing as $candidate) {
                            if ($candidate->name()->value() === $tagName->value()) {
                                $isExisting = true;
                                break;
                            }
                        }
                        if (!$isExisting) {
                            throw new InvalidArgumentException('Bu forumda yalnızca mevcut etiketler kullanılabilir.');
                        }
                    }
                    $tagNames[] = $tagName;
                }
            }
            if (count($tagNames) > $configuration->maxTags()) {
                throw new InvalidArgumentException('Bu forum için izin verilen etiket sayısı aşıldı.');
            }
        }

        $definitions = [];
        foreach ($configuration->threadFieldKeys() as $key) {
            $definition = $this->forumMetadata->fieldDefinition($key);
            if ($definition === null || !$definition->isEnabled() || $definition->target() !== CustomFieldTarget::Thread) {
                throw new InvalidArgumentException('Forum özel alan ayarları geçersiz.');
            }
            $definitions[$key->value()] = $definition;
        }
        foreach ($input['field_values'] as $key => $_value) {
            if (!isset($definitions[$key])) {
                throw new InvalidArgumentException('Gönderilen özel alan bu forumda etkin değil.');
            }
        }

        $values = [];
        foreach ($definitions as $key => $definition) {
            $raw = $input['field_values'][$key] ?? null;
            if ($definition->type() === CustomFieldType::Boolean) {
                if ($raw !== null && !in_array($raw, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Evet/hayır alanı geçersiz.');
                }
                $values[$key] = $definition->validate($raw === '1');
                continue;
            }
            if ($raw === null || $raw === '') {
                if ($definition->isRequired()) {
                    throw new InvalidArgumentException('Zorunlu bir konu alanı eksik.');
                }
                continue;
            }
            if ($definition->type() === CustomFieldType::Integer) {
                if (preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $raw) !== 1) {
                    throw new InvalidArgumentException('Sayısal konu alanı geçersiz.');
                }
                $integer = filter_var($raw, FILTER_VALIDATE_INT);
                if (!is_int($integer)) {
                    throw new InvalidArgumentException('Sayısal konu alanı geçersiz.');
                }
                $raw = $integer;
            }
            $values[$key] = $definition->validate($raw);
        }

        return new ThreadMetadata($prefixId, $tagNames, $values);
    }

    /** @param array<string,string> $rawValues */
    private function renderThreadFields(ForumContentConfiguration $configuration, array $rawValues): string
    {
        $html = '';
        foreach ($configuration->threadFieldKeys() as $key) {
            $definition = $this->forumMetadata->fieldDefinition($key);
            if ($definition === null || !$definition->isEnabled() || $definition->target() !== CustomFieldTarget::Thread) {
                continue;
            }
            $html .= self::renderThreadField($definition, $rawValues[$key->value()] ?? '');
        }
        return $html === '' ? '' : '<div class="thread-create-custom-fields" aria-label="Konu ayrıntıları">' . $html . '</div>';
    }

    private static function renderThreadField(CustomFieldDefinition $field, string $value): string
    {
        $key = $field->key()->value();
        $id = 'thread-field-' . $key;
        $required = $field->isRequired() ? ' required' : '';
        $label = self::e($field->label()) . ($field->isRequired() ? ' <b aria-hidden="true">*</b>' : '');
        $name = 'field_values[' . self::e($key) . ']';
        if ($field->type() === CustomFieldType::Boolean) {
            return '<label class="thread-create-boolean" for="' . $id . '"><input id="' . $id . '" type="checkbox" name="'
                . $name . '" value="1"' . ($value === '1' ? ' checked' : '') . '><span>' . $label . '</span></label>';
        }
        if ($field->type() === CustomFieldType::Choice) {
            $options = '<option value="">Seçiniz</option>';
            foreach ($field->choices() as $choice => $choiceLabel) {
                $options .= '<option value="' . self::e($choice) . '"' . ($value === $choice ? ' selected' : '') . '>'
                    . self::e($choiceLabel) . '</option>';
            }
            return '<label class="thread-create-field" for="' . $id . '"><span>' . $label . '</span><select id="' . $id . '" name="'
                . $name . '"' . $required . '>' . $options . '</select></label>';
        }
        $type = $field->type() === CustomFieldType::Integer ? 'number' : 'text';
        $bounds = '';
        if ($field->type() === CustomFieldType::Integer) {
            $bounds = ($field->minimum() !== null ? ' min="' . $field->minimum() . '"' : '')
                . ($field->maximum() !== null ? ' max="' . $field->maximum() . '"' : '') . ' step="1"';
        } elseif ($field->maximum() !== null) {
            $bounds = ' maxlength="' . $field->maximum() . '"';
        }
        return '<label class="thread-create-field" for="' . $id . '"><span>' . $label . '</span><input id="' . $id . '" type="'
            . $type . '" name="' . $name . '" value="' . self::e($value) . '"' . $bounds . $required . '></label>';
    }

    /** @param list<EntityId> $attachmentIds */
    private function finalizeAttachments(
        AttachmentService $service,
        array $attachmentIds,
        EntityId $postId,
        DateTimeImmutable $now,
    ): bool {
        foreach ($attachmentIds as $attachmentId) {
            try {
                $service->finalize($attachmentId, $postId, $now);
            } catch (Throwable) {
                error_log('Forwext attachment finalize failed after thread publish.');
                return false;
            }
        }

        return true;
    }

    private function forum(Request $request): ?ForumNode
    {
        $params = $request->attribute(Router::ATTRIBUTE_ROUTE_PARAMETERS, []);
        $value = is_array($params) ? ($params['slug'] ?? null) : null;
        if (!is_string($value)) {
            return null;
        }

        try {
            $node = $this->nodes->findBySlug(ForumNodeSlug::fromString($value));
        } catch (InvalidArgumentException) {
            return null;
        }

        return $node !== null && $node->type() === ForumNodeType::Forum ? $node : null;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function stateService(PermissionGate $gate): DiscussionStateService
    {
        return new DiscussionStateService($this->nodes, $this->threads, $this->discussionState, $gate);
    }

    /** @param array<string,mixed> $body */
    private static function draftRevision(mixed $raw): int
    {
        if (is_int($raw) && $raw >= 0) {
            return $raw;
        }
        if (!is_string($raw) || preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $raw) !== 1) {
            throw new InvalidArgumentException('Draft revision is invalid.');
        }
        return (int) $raw;
    }

    private static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1_048_576) {
            $value = $bytes / 1_048_576;
            return rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',') . ' MiB';
        }

        return rtrim(rtrim(number_format($bytes / 1024, 1, ',', '.'), '0'), ',') . ' KiB';
    }

    private static function e(string $value): string
    {
        return ProfileHtml::escape($value);
    }
}
