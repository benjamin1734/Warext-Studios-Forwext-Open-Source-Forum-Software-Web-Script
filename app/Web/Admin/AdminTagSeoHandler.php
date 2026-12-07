<?php

declare(strict_types=1);

namespace Forwext\App\Web\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Forwext\App\Web\Audit\HttpAuditRequestId;
use Forwext\App\Web\Auth\AuthenticationRequiredHtml;
use Forwext\App\Web\Profile\ProfileHtml;
use Forwext\App\Web\Profile\ProfileViewerResolver;
use Forwext\Core\Audit\AuditAction;
use Forwext\Core\Audit\AuditEvent;
use Forwext\Core\Audit\AuditRecorder;
use Forwext\Core\Audit\AuditScope;
use Forwext\Core\Domain\Access\Permission\PermissionAuthorizer;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Access\Permission\PermissionKey;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Metadata\DatabaseTagSeoContentRepository;
use Forwext\Core\Forum\Metadata\MetadataId;
use Forwext\Core\Forum\Metadata\TagName;
use Forwext\Core\Forum\Metadata\TagSeoIndexabilityPolicy;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Http\Security\Csrf\CsrfMiddleware;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Ui\Breadcrumb\BreadcrumbTrail;
use InvalidArgumentException;

final readonly class AdminTagSeoHandler implements RequestHandlerInterface
{
    public function __construct(
        private DatabaseTagSeoContentRepository $tags,
        private ProfileViewerResolver $viewers,
        private BasePath $basePath,
        private PermissionAuthorizer $authorizer,
        private AuditRecorder $audit,
    ) {
    }

    public function handle(Request $request): Response
    {
        $actor = $this->viewers->resolve($request);
        if ($actor === null) {
            return Response::html(AuthenticationRequiredHtml::page(
                'Etiketler ve SEO', 'Etiket yönetimine erişmek için giriş yapmalısın.', $this->basePath,
            ), 401)->withHeader('Cache-Control', 'no-store');
        }
        if (!$this->authorizer->allows($actor, PermissionKey::fromString('acp.forums.manage'))) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        }

        $csrf = $request->attribute(CsrfMiddleware::ATTRIBUTE_TOKEN);
        if (!is_string($csrf) || $csrf === '') {
            return Response::text('Internal Server Error', 500)->withHeader('Cache-Control', 'no-store');
        }
        try {
            if ($request->method() === HttpMethod::Post) {
                return $this->mutate($request, $actor);
            }
            $query = $request->query();
            $search = self::optionalString($query, 'q', 80) ?? '';
            $selectedId = self::optionalString($query, 'tag_id', 32);
            $selected = $selectedId === null ? null : $this->tags->findById($selectedId);
            if ($selectedId !== null && $selected === null) {
                throw new InvalidArgumentException('Seçilen etiket artık bulunmuyor.');
            }
            $notice = match ($query['state'] ?? null) {
                'created' => 'Etiket oluşturuldu. Şimdi SEO başlığını, açıklamasını ve rehber içeriğini ekleyebilirsin.',
                'saved' => 'Etiket ve arama görünümü kaydedildi.',
                'deleted' => 'Etiket, bağlı olduğu konu eşleştirmeleriyle birlikte kaldırıldı.',
                default => null,
            };
            $error = match ($query['error'] ?? null) {
                'duplicate' => 'Bu etiket adı zaten kullanılıyor.',
                'content' => 'İndeksleme için başlık, açıklama ve en az 1.000 kelimelik rehber eklemelisin.',
                'invalid' => 'Form bilgileri geçersiz veya eksik.',
                default => null,
            };
            $content = $this->render($csrf, $search, $this->tags->all($search), $selected, $notice, $error);

            return Response::html(ProfileHtml::page(
                'Etiketler ve SEO',
                $content,
                $this->basePath,
                breadcrumbs: new BreadcrumbTrail([
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem('Yönetim paneli', '/admin'),
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem('Forumlar ve içerik'),
                    new \Forwext\Core\Ui\Breadcrumb\BreadcrumbItem('Etiketler ve SEO'),
                ]),
                authenticated: true,
                viewerId: $actor->value(),
                staffAuthorizer: $this->authorizer,
                headAssets: AdminAssetsHtml::headAssets($this->basePath),
            ))->withHeader('Cache-Control', 'private, no-store')
                ->withHeader('X-Robots-Tag', 'noindex,nofollow');
        } catch (PermissionDeniedException) {
            return Response::text('Forbidden', 403)->withHeader('Cache-Control', 'no-store');
        } catch (InvalidArgumentException|\ValueError) {
            return Response::text('Bad Request', 400)->withHeader('Cache-Control', 'no-store');
        }
    }

    private function mutate(Request $request, EntityId $actor): Response
    {
        $body = $request->parsedBody();
        $action = self::requiredString($body, 'action', 24);
        $requestId = HttpAuditRequestId::fromRequest($request);
        $at = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($action === 'create') {
            $name = TagName::fromString(self::requiredString($body, 'name', 64));
            if ($this->tags->nameExists($name)) {
                return Response::redirect($this->basePath->prepend('/admin/tags?error=duplicate'), 303)
                    ->withHeader('Cache-Control', 'no-store');
            }
            $tagId = MetadataId::generate();
            $event = new AuditEvent(
                AuditEvent::generateId(), AuditScope::Administration, $actor,
                AuditAction::fromString('tag.seo.create'), 'tag', $tagId->value(), null, null,
                $requestId, [], ['name' => $name->value()], $at,
            );
            $this->audit->mutate($event, fn (): string => $this->tags->create($name, $tagId));
            return $this->redirect($tagId->value(), 'created');
        }

        $tagId = self::requiredString($body, 'tag_id', 32);
        $before = $this->tags->findById($tagId);
        if ($before === null) {
            throw new InvalidArgumentException('Tag no longer exists.');
        }
        if ($action === 'save') {
            $title = self::optionalString($body, 'seo_title', 200) ?? '';
            $description = self::optionalString($body, 'seo_description', 320) ?? '';
            $intro = self::optionalString($body, 'intro_text', 30000) ?? '';
            $indexable = isset($body['indexable']) && $body['indexable'] === '1';
            if ($indexable && !TagSeoIndexabilityPolicy::allowsIndexing(true, $title, $description, $intro)) {
                return Response::redirect(
                    $this->basePath->prepend('/admin/tags?tag_id=' . rawurlencode($tagId) . '&error=content'),
                    303,
                )->withHeader('Cache-Control', 'no-store');
            }
            $event = new AuditEvent(
                AuditEvent::generateId(), AuditScope::Administration, $actor,
                AuditAction::fromString('tag.seo.update'), 'tag', $tagId, null, null,
                $requestId,
                ['seo_title' => $before['seo_title'], 'seo_description' => $before['seo_description'], 'indexable' => $before['indexable']],
                ['seo_title' => $title, 'seo_description' => $description, 'indexable' => $indexable, 'intro_words' => self::wordCount($intro)],
                $at,
            );
            $this->audit->mutate($event, fn () => $this->tags->saveContent($tagId, $title, $description, $intro, $indexable, $actor));
            return $this->redirect($tagId, 'saved');
        }

        if ($action === 'delete') {
            $confirmation = self::requiredString($body, 'confirm_name', 64);
            if (!hash_equals($before['name'], $confirmation)) {
                throw new InvalidArgumentException('Etiket adını onay alanına aynen yaz.');
            }
            $event = new AuditEvent(
                AuditEvent::generateId(), AuditScope::Administration, $actor,
                AuditAction::fromString('tag.seo.delete'), 'tag', $tagId, null, null,
                $requestId,
                ['name' => $before['name'], 'thread_count' => $before['thread_count']], [], $at,
            );
            $this->audit->mutate($event, fn () => $this->tags->delete($tagId));
            return $this->redirect(null, 'deleted');
        }

        throw new InvalidArgumentException('Unknown tag action.');
    }

    /** @param list<array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string}> $rows
     * @param array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string}|null $selected
     */
    private function render(string $csrf, string $search, array $rows, ?array $selected, ?string $notice, ?string $error): string
    {
        $actionPath = $this->basePath->prepend('/admin/tags');
        $action = self::e($actionPath);
        $list = '';
        foreach ($rows as $row) {
            $active = $selected !== null && $selected['tag_id'] === $row['tag_id'] ? ' is-active' : '';
            $state = $row['indexable'] ? '<span class="tag-seo-state is-indexed">Dizinde</span>' : '<span class="tag-seo-state">Taslak</span>';
            $href = self::e($actionPath . '?' . http_build_query(['q' => $search, 'tag_id' => $row['tag_id']], '', '&', PHP_QUERY_RFC3986));
            $list .= '<a class="tag-seo-list-item' . $active . '" href="' . $href . '"><span><strong>'
                . self::e($row['name']) . '</strong><small>' . number_format($row['thread_count'], 0, ',', '.')
                . ' konu' . ($row['seo_title'] !== '' ? ' · SEO düzenlendi' : ' · SEO içeriği yok')
                . '</small></span>' . $state . '</a>';
        }
        if ($list === '') {
            $list = '<p class="tag-seo-empty">Bu aramayla eşleşen etiket bulunamadı.</p>';
        }
        $noticeHtml = $notice === null ? '' : '<p class="tag-seo-notice" role="status">' . self::e($notice) . '</p>';
        $errorHtml = $error === null ? '' : '<p class="tag-seo-error" role="alert">' . self::e($error) . '</p>';

        $create = '<form class="tag-seo-create" method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="hidden" name="action" value="create"><label for="tag-seo-new-name">Yeni etiket</label>'
            . '<div><input id="tag-seo-new-name" name="name" maxlength="64" required placeholder="Örn. Warext Studios">'
            . '<button type="submit" class="tag-seo-button is-primary">Etiket ekle</button></div></form>';

        $editor = $selected === null
            ? '<section class="tag-seo-editor tag-seo-empty-editor"><span class="tag-seo-editor-mark" aria-hidden="true">#</span>'
                . '<h2>Bir etiket seç</h2><p>Etiket sayfasının başlığını, arama açıklamasını ve ziyaretçilerin göreceği kapsamlı rehber metnini buradan düzenle.</p></section>'
            : $this->editor($selected, $action, $csrf);

        return '<section class="tag-seo-workspace"><header class="tag-seo-head"><div><span>FORUM · ARAMA GÖRÜNÜMÜ</span>'
            . '<h1>Etiketler ve SEO</h1><p>Etiketleri tek yerde yönet; rehber metnini yayımla ve arama motorlarına açılacak sayfaları seç.</p></div>'
            . '<div class="tag-seo-head-stat"><strong>' . number_format(count($rows), 0, ',', '.') . '</strong><span>eşleşen etiket</span></div></header>'
            . $noticeHtml . $errorHtml . '<div class="tag-seo-layout"><aside class="tag-seo-library"><div class="tag-seo-library-head">'
            . '<h2>Etiket kütüphanesi</h2><span>' . number_format(count($rows), 0, ',', '.') . '</span></div>'
            . '<form class="tag-seo-search" method="get" action="' . $action . '"><label class="sr-only" for="tag-seo-search">Etiket ara</label>'
            . '<input id="tag-seo-search" name="q" value="' . self::e($search) . '" maxlength="80" placeholder="Etiket ara…">'
            . '<button class="tag-seo-button" type="submit">Ara</button></form><nav class="tag-seo-list" aria-label="Forum etiketleri">'
            . $list . '</nav>' . $create . '</aside><div class="tag-seo-main">' . $editor . '</div></div>'
            . '<p class="tag-seo-footnote">Etiketin arama motorlarında indekslenmesi için başlık, açıklama ve en az 1.000 kelimelik görünür rehber metni gerekir. Bu koşullar indekslemeye uygunluk sağlar; arama sıralaması garanti edilmez.</p></section>';
    }

    /** @param array{tag_id:string,name:string,thread_count:int,seo_title:string,seo_description:string,intro_text:string,indexable:bool,updated_at_utc:?string} $tag */
    private function editor(array $tag, string $action, string $csrf): string
    {
        $words = self::wordCount($tag['intro_text']);
        $id = self::e($tag['tag_id']);
        $canonical = self::e($this->basePath->prepend('/tags/' . rawurlencode($tag['name'])));
        $checked = $tag['indexable'] ? ' checked' : '';
        $save = '<form class="tag-seo-editor" data-tag-seo-editor method="post" action="' . $action . '"><input type="hidden" name="_csrf" value="'
            . self::e($csrf) . '"><input type="hidden" name="action" value="save"><input type="hidden" name="tag_id" value="' . $id . '">'
            . '<div class="tag-seo-editor-heading"><div><span>ETİKET SAYFASI</span><h2>#' . self::e($tag['name']) . '</h2><p>'
            . number_format($tag['thread_count'], 0, ',', '.') . ' bağlı konu · <a href="' . $canonical . '" target="_blank" rel="noopener">Sayfayı görüntüle ↗</a></p></div>'
            . '<button type="submit" class="tag-seo-button is-primary">Değişiklikleri kaydet</button></div>'
            . '<div class="tag-seo-fields"><label>Arama sonucu başlığı <span>En çok 200 karakter</span><input name="seo_title" data-tag-seo-preview-title maxlength="200" value="'
            . self::e($tag['seo_title']) . '" placeholder="Warext Studios rehberi ve topluluk konuları"></label>'
            . '<label>Arama sonucu açıklaması <span>En çok 320 karakter</span><textarea name="seo_description" data-tag-seo-preview-description maxlength="320" rows="3" placeholder="Bu etiketteki içeriklerin kısa ve doğru açıklaması.">'
            . self::e($tag['seo_description']) . '</textarea></label>'
            . '<label class="tag-seo-intro-label">Etiket sayfası rehberi <span>Görünen, düz metin içerik · indeksleme için en az 1.000 kelime</span>'
            . '<textarea name="intro_text" rows="17" maxlength="30000" data-tag-seo-word-count placeholder="Etiketin kapsadığı konuları, Warext / Warext Studios ile ilişkisini, okuyucuya sağlayacağı bilgiyi ve ilgili tartışmaları açıklayan özgün bir rehber yaz.">'
            . self::e($tag['intro_text']) . '</textarea><small><strong data-tag-seo-word-count-output>' . number_format($words, 0, ',', '.')
            . '</strong> kelime · metin HTML olarak çalıştırılmaz</small></label>'
            . '<label class="tag-seo-indexable"><input type="checkbox" name="indexable" value="1"' . $checked . '><span><strong>Arama motorlarında indekslemeye aç</strong>'
            . '<small>Başlık, açıklama ve en az 1.000 kelimelik rehber gerekir. Google sıralaması garanti edilmez.</small></span></label>'
            . '</div><div class="tag-seo-preview"><strong>Arama görünümü ön izlemesi</strong><span>' . self::e($tag['seo_title'] ?: $tag['name'] . ' etiketli konular · Forwext')
            . '</span><small>' . self::e($tag['seo_description'] ?: 'Arama sonucu açıklaması burada görünür.') . '</small></div>'
            . '<div class="tag-seo-save-row"><span>Etiket URL’si: <code>' . $canonical . '</code></span><button type="submit" class="tag-seo-button is-primary">Kaydet</button></div></form>';

        $delete = '<details class="tag-seo-delete"><summary>Etiketi kaldır</summary><div><p>Bu etiket ' . number_format($tag['thread_count'], 0, ',', '.')
            . ' konudan kaldırılacak. Konu ve etiketin eşleşmesi silinir; konuların kendisi korunur.</p><form method="post" action="' . $action . '">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="action" value="delete">'
            . '<input type="hidden" name="tag_id" value="' . $id . '"><label>Onaylamak için etiket adını yaz<input name="confirm_name" required maxlength="64" autocomplete="off"></label>'
            . '<button type="submit" class="tag-seo-button is-danger">Etiketi ve eşleşmelerini kaldır</button></form></div></details>';

        return $save . $delete;
    }

    private function redirect(?string $tagId, string $state): Response
    {
        $query = ['state' => $state];
        if ($tagId !== null) {
            $query['tag_id'] = $tagId;
        }
        return Response::redirect($this->basePath->prepend('/admin/tags') . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986), 303)
            ->withHeader('Cache-Control', 'no-store');
    }

    /** @param array<string,mixed> $data */
    private static function requiredString(array $data, string $key, int $max): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $max) {
            throw new InvalidArgumentException('Invalid field: ' . $key);
        }
        return trim($value);
    }

    /** @param array<string,mixed> $data */
    private static function optionalString(array $data, string $key, int $max): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || strlen($value) > $max) {
            throw new InvalidArgumentException('Invalid field: ' . $key);
        }
        return trim($value);
    }

    private static function wordCount(string $text): int
    {
        return TagSeoIndexabilityPolicy::wordCount($text);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
