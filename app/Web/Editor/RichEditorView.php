<?php

declare(strict_types=1);

namespace Forwext\App\Web\Editor;

use Forwext\App\Web\AssetUrl;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Forum\Editor\EditorLimits;
use Forwext\Core\Forum\Editor\EditorSurface;
use Forwext\Core\Forum\Editor\EditorTextMetrics;
use Forwext\Core\Forum\Editor\Extension\EditorExtensionRegistry;
use Forwext\Core\Forum\Editor\EmojiCatalog;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final class RichEditorView
{
    public static function assets(BasePath $basePath): string
    {
        $css = self::escape(AssetUrl::versioned($basePath, 'assets/rich-editor.css'));
        $js = self::escape(AssetUrl::versioned($basePath, 'assets/rich-editor.js'));
        return '<link rel="stylesheet" href="' . $css . '">'
            . '<script src="' . $js . '" defer></script>';
    }

    public static function render(
        string $fieldName,
        string $initialSource,
        EditorSurface $surface,
        EditorLimits $limits,
        BasePath $basePath,
        string $elementId = 'forwext-editor',
        ?EditorExtensionRegistry $extensions = null,
        ?EntityId $attachmentForumId = null,
        array $stagedAttachmentIds = [],
    ): string {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $fieldName) !== 1) {
            throw new InvalidArgumentException('Editor field name is invalid.');
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $elementId) !== 1) {
            throw new InvalidArgumentException('Editor element id is invalid.');
        }

        $metrics = EditorTextMetrics::measure($initialSource);
        $maxWords = $limits->maxWords === null ? '' : (string) $limits->maxWords;
        $previewUrl = self::escape($basePath->prepend('/editor/preview'));
        $mentionUrl = self::escape($basePath->prepend('/editor/mention'));
        $quoteUrl = self::escape($basePath->prepend('/editor/quote'));
        $linkPreviewUrl = self::escape($basePath->prepend('/editor/link-preview'));
        $spellcheckUrl = self::escape($basePath->prepend('/editor/spellcheck'));
        $dictionaryUrl = self::escape($basePath->prepend('/account/spellcheck-dictionary'));
        $textareaId = self::escape($elementId . '-source');
        $rootId = self::escape($elementId);
        $attachmentAttributes = '';
        if ($attachmentForumId !== null) {
            $attachmentAttributes = ' data-attachment-stage-url="'
                . self::escape($basePath->prepend('/forums/' . rawurlencode($attachmentForumId->value()) . '/attachments'))
                . '" data-attachment-csrf-url="' . self::escape($basePath->prepend('/attachments/csrf')) . '"';
        }

        return '<section id="' . $rootId . '" class="fx-editor fx-editor--icon-toolbar" data-fx-editor '
            . 'data-preview-url="' . $previewUrl . '" data-mention-url="' . $mentionUrl . '" '
            . 'data-quote-url="' . $quoteUrl . '" data-link-preview-url="' . $linkPreviewUrl . '" '
            . 'data-spellcheck-url="' . $spellcheckUrl . '" data-spellcheck-language="tr-tr" '
            . 'data-min-characters="' . $limits->minCharacters . '" '
            . 'data-max-characters="' . $limits->maxCharacters . '" '
            . 'data-max-bytes="' . $limits->maxBytes . '" '
            . 'data-min-words="' . $limits->minWords . '" '
            . 'data-max-words="' . self::escape($maxWords) . '" '
            . 'data-surface="' . self::escape($surface->value) . '"' . $attachmentAttributes . '>'
            . '<label class="fx-editor__label" for="' . $textareaId . '">' . self::escape($surface->label()) . '</label>'
            . '<div class="fx-editor__toolbar" role="toolbar" aria-label="BBCode biçimlendirme araçları">'
            . '<div class="fx-editor__tool-group" role="group" aria-label="Yazı biçimi">'
            . self::button('Kalın', 'wrap', '[b]', '[/b]')
            . self::button('İtalik', 'wrap', '[i]', '[/i]')
            . self::commandButton('Yazı tipi', 'font', 'text-size')
            . self::commandButton('Renk', 'color', 'palette')
            . self::moreTools('Diğer yazı biçimleri',
                self::button('Altı çizili', 'wrap', '[u]', '[/u]')
                . self::button('Üstü çizili', 'wrap', '[s]', '[/s]')
                . self::button('İç kod', 'wrap', '[icode]', '[/icode]')
                . self::button('Kod', 'wrap', '[code]', '[/code]')
                . self::commandButton('Boyut', 'size', 'text-size'))
            . '</div><div class="fx-editor__tool-group" role="group" aria-label="Metin düzeni">'
            . self::commandButton('Hizalama', 'align', 'align')
            . self::commandButton('Başlık', 'heading', 'paragraph')
            . self::button('Girinti', 'wrap', '[indent]', '[/indent]')
            . self::moreTools('Diğer metin araçları',
                self::button('Madde listesi', 'list', '[list]', '[/list]')
                . self::button('Numaralı liste', 'list-numbered', '[list=1]', '[/list]')
                . self::commandButton('Spoiler', 'spoiler', 'spoiler')
                . self::commandButton('Satır içi spoiler', 'ispoiler', 'spoiler-inline')
                . self::button('Ortala', 'wrap', '[CENTER]', '[/CENTER]')
                . self::button('Sola hizala', 'wrap', '[LEFT]', '[/LEFT]')
                . self::button('Sağa hizala', 'wrap', '[RIGHT]', '[/RIGHT]')
                . self::commandButton('Ayırıcı çizgi', 'hr', 'horizontal-rule')
                . self::commandButton('Tablo ekle', 'table', 'table'))
            . '</div><div class="fx-editor__tool-group" role="group" aria-label="İçerik ekle">'
            . self::commandButton('Görsel', 'image', 'image')
            . self::commandButton('Bağlantı', 'url', 'link')
            . self::commandButton('Emoji', 'emoji', 'smile', ' aria-expanded="false"')
            . self::button('Alıntı', 'wrap', '[quote]', '[/quote]')
            . self::moreTools('Diğer bağlantı ve medya araçları',
                self::commandButton('E-posta bağlantısı', 'email', 'email')
                . self::commandButton('Video veya medya ekle', 'media', 'media')
                . self::commandButton('Bağlantı önizlemesi', 'link-preview', 'link-preview')
                . self::commandButton('Embed ekle', 'embed', 'embed')
                . self::commandButton('Mesaj alıntıla', 'quote-post', 'quote')
                . self::commandButton('@ Kullanıcı', 'mention', 'mention'))
            . self::extensionButtons($extensions, $surface)
            . '</div><div class="fx-editor__tool-group fx-editor__toolbar-actions" role="group" aria-label="Düzenleme ve önizleme">'
            . self::commandButton('Geri al', 'undo', 'undo')
            . self::commandButton('Yinele', 'redo', 'redo')
            . self::commandButton('Temizle', 'clear-formatting', 'eraser')
            . self::moreTools('Yazımı denetle', self::spellcheckButton())
            . self::previewButton()
            . '</div>'
            . '</div>'
            . '<div class="fx-editor__emoji" data-fx-editor-emoji-palette hidden>' . self::emojiButtons() . '</div>'
            . '<textarea id="' . $textareaId . '" name="' . self::escape($fieldName) . '" rows="12" '
            . 'data-fx-editor-source spellcheck="true" autocomplete="off" placeholder="Mesajınızı buraya yazın...">'
            . self::escape($initialSource) . '</textarea>'
            . self::attachmentControls($attachmentForumId, $stagedAttachmentIds)
            . '<div class="fx-editor__mention-menu" data-fx-editor-mention-menu hidden role="listbox" aria-label="Kullanıcı önerileri"></div>'
            . '<div class="fx-editor__link-preview" data-fx-editor-link-preview hidden></div>'
            . '<div class="fx-editor__spellcheck" data-fx-editor-spellcheck hidden aria-live="polite"></div>'
            . '<div class="fx-editor__meta" aria-live="polite">'
            . '<span class="fx-editor__metric"><span>Karakter</span><strong data-fx-editor-characters>' . $metrics->characters . '</strong></span>'
            . '<span class="fx-editor__metric"><span>Kelime</span><strong data-fx-editor-words>' . $metrics->words . '</strong></span>'
            . '<span class="fx-editor__metric fx-editor__metric--bytes"><span>Byte</span><strong data-fx-editor-bytes>' . $metrics->bytes . '</strong></span>'
            . '<span data-fx-editor-limits>Karakter ' . $limits->minCharacters . '–' . $limits->maxCharacters
            . '; byte ≤ ' . $limits->maxBytes
            . ($limits->maxWords === null
                ? '; kelime ≥ ' . $limits->minWords
                : '; kelime ' . $limits->minWords . '–' . $limits->maxWords)
            . '</span></div>'
            . '<div class="fx-editor__actions"><a class="fx-editor__dictionary-link" href="' . $dictionaryUrl . '">Sözlük</a>'
            . '<span class="fx-editor__status" data-fx-editor-status aria-live="polite"></span></div>'
            . '<div class="fx-editor__preview" data-fx-editor-preview hidden></div>'
            . '</section>';
    }

    /** @param list<EntityId> $stagedAttachmentIds */
    private static function attachmentControls(?EntityId $forumId, array $stagedAttachmentIds): string
    {
        if ($forumId === null) {
            return '';
        }

        $items = '';
        foreach ($stagedAttachmentIds as $attachmentId) {
            if (!$attachmentId instanceof EntityId) {
                throw new InvalidArgumentException('Staged attachment ids must be entity ids.');
            }
            $value = self::escape($attachmentId->value());
            $items .= '<div class="fx-editor__attachment-item" data-fx-editor-attachment-item data-attachment-id="' . $value . '">'
                . '<div><strong>Hazırlanmış dosya</strong><small>' . $value . '</small></div>'
                . '<input type="hidden" name="attachment_ids[]" value="' . $value . '">'
                . '<button type="button" data-fx-editor-attachment-remove>Çıkar</button></div>';
        }

        return '<div class="fx-editor__attachments" data-fx-editor-attachments>'
            . '<div class="fx-editor__attachment-head"><div><strong>Dosyalar</strong>'
            . '<span>Dosyalar güvenli geçici alana yüklenir ve mesaj gönderilince bağlanır.</span></div>'
            . '<label class="fx-editor__attachment-picker">Dosya ekle'
            . '<input type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,application/zip" data-fx-editor-attachment-input></label></div>'
            . '<div class="fx-editor__attachment-list" data-fx-editor-attachment-list>' . $items . '</div>'
            . '<span class="fx-editor__attachment-status" data-fx-editor-attachment-status aria-live="polite"></span>'
            . '</div>';
    }

    private static function extensionButtons(?EditorExtensionRegistry $extensions, EditorSurface $surface): string
    {
        if ($extensions === null) {
            return '';
        }

        $html = '';
        foreach ($extensions->forSurface($surface) as $registered) {
            $extension = $registered->extension;
            $html .= '<button type="button" data-fx-editor-command="wrap" data-fx-editor-extension-key="'
                . self::escape($extension->key) . '" data-open="' . self::escape($extension->open)
                . '" data-close="' . self::escape($extension->close) . '">'
                . self::escape($extension->label) . '</button>';
        }

        return $html;
    }

    private static function emojiButtons(): string
    {
        $html = '';
        foreach (EmojiCatalog::all() as $key => $entry) {
            $html .= '<button type="button" data-fx-editor-emoji="' . self::escape($key) . '" '
                . 'title="' . self::escape($entry['label']) . '" aria-label="' . self::escape($entry['label']) . '">'
                . $entry['emoji'] . '</button>';
        }
        return $html;
    }

    private static function button(string $label, string $command, string $open, string $close): string
    {
        $icon = self::iconName($command, $open);
        return '<button type="button"' . ($icon === null ? '' : ' class="fx-editor__icon-button"')
            . ' data-fx-editor-command="' . self::escape($command) . '" '
            . 'data-open="' . self::escape($open) . '" data-close="' . self::escape($close) . '" '
            . 'title="' . self::escape($label) . '" aria-label="' . self::escape($label) . '">'
            . ($icon === null ? '' : self::icon($icon))
            . '<span class="fx-editor__button-label">' . self::escape($label) . '</span></button>';
    }

    private static function commandButton(
        string $label,
        string $command,
        string $icon,
        string $extraAttributes = '',
    ): string {
        return '<button type="button" class="fx-editor__icon-button" data-fx-editor-command="'
            . self::escape($command) . '" title="' . self::escape($label) . '" aria-label="'
            . self::escape($label) . '"' . $extraAttributes . '>' . self::icon($icon)
            . '<span class="fx-editor__button-label">' . self::escape($label) . '</span></button>';
    }

    private static function spellcheckButton(): string
    {
        $label = 'Yazımı denetle';
        return '<button type="button" class="fx-editor__icon-button" data-fx-editor-spellcheck-button '
            . 'title="' . self::escape($label) . '" aria-label="' . self::escape($label) . '">'
            . self::icon('spellcheck') . '<span class="fx-editor__button-label">'
            . self::escape($label) . '</span></button>';
    }

    private static function moreTools(string $label, string $buttons): string
    {
        $safeLabel = self::escape($label);
        return '<details class="fx-editor__more-tools" data-fx-editor-more-tools>'
            . '<summary aria-label="' . $safeLabel . '" title="' . $safeLabel . '">'
            . self::icon('more') . '</summary>'
            . '<div class="fx-editor__more-menu" role="group" aria-label="' . $safeLabel . '">'
            . $buttons . '</div></details>';
    }

    private static function previewButton(): string
    {
        $label = 'Önizleme';
        return '<button type="button" class="fx-editor__icon-button" data-fx-editor-preview-button '
            . 'title="' . self::escape($label) . '" aria-label="' . self::escape($label) . '">'
            . self::icon('preview') . '<span class="fx-editor__button-label">'
            . self::escape($label) . '</span></button>';
    }

    private static function iconName(string $command, string $open): ?string
    {
        return match (true) {
            $open === '[b]' => 'bold',
            $open === '[i]' => 'italic',
            $open === '[icode]' => 'inline-code',
            $open === '[u]' => 'underline',
            $open === '[s]' => 'strikethrough',
            $open === '[quote]' => 'quote',
            $open === '[code]' => 'code',
            $open === '[list]' => 'list',
            $open === '[list=1]' => 'list-numbered',
            $open === '[indent]' => 'indent',
            $open === '[CENTER]' => 'align-center',
            $open === '[LEFT]' => 'align-left',
            $open === '[RIGHT]' => 'align-right',
            $command === 'undo' => 'undo',
            $command === 'redo' => 'redo',
            $command === 'clear-formatting' => 'eraser',
            default => null,
        };
    }

    private static function icon(string $name): string
    {
        $paths = [
            'bold' => '<path d="M7 4h6a4 4 0 0 1 0 8H7zM7 12h7a4 4 0 0 1 0 8H7z"/>',
            'italic' => '<path d="M14 4h6M4 20h6M14 4 10 20"/>',
            'palette' => '<path d="M12 3a9 9 0 1 0 0 18h1.2a2 2 0 0 0 1.4-3.4 1.5 1.5 0 0 1 1.1-2.6H18a3 3 0 0 0 3-3c0-5-4-9-9-9Z"/><circle cx="7.5" cy="10" r="1"/><circle cx="11" cy="6.8" r="1"/><circle cx="15.5" cy="8" r="1"/>',
            'text-size' => '<path d="M4 7V5h12v2M10 5v14M17 11h5M19.5 11v8"/>',
            'inline-code' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4"/>',
            'underline' => '<path d="M6 4v6a6 6 0 0 0 12 0V4M4 20h16"/>',
            'strikethrough' => '<path d="M5 7a4 4 0 0 1 4-3h6a4 4 0 0 1 3.5 2M4 12h16M18 17a4 4 0 0 1-4 3H9a4 4 0 0 1-3.5-2"/>',
            'code' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
            'indent' => '<path d="M11 5h10M11 9h10M11 15h10M11 19h10M3 8l4 4-4 4"/>',
            'align-center' => '<path d="M4 5h16M7 9h10M4 13h16M7 17h10"/>',
            'align-left' => '<path d="M4 5h16M4 9h10M4 13h16M4 17h10"/>',
            'align-right' => '<path d="M4 5h16M10 9h10M4 13h16M10 17h10"/>',
            'align' => '<path d="M4 5h16M4 9h10M4 13h16M4 17h10"/>',
            'paragraph' => '<path d="M13 19V5h-3a4 4 0 0 0 0 8h3M17 5v14"/>',
            'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/>',
            'link' => '<path d="M10 13a5 5 0 0 0 7.1 0l2-2a5 5 0 0 0-7.1-7.1l-1.2 1.2M14 11a5 5 0 0 0-7.1 0l-2 2A5 5 0 0 0 12 20.1l1.2-1.2"/>',
            'smile' => '<circle cx="12" cy="12" r="9"/><path d="M8 14s1.4 2 4 2 4-2 4-2M9 9h.01M15 9h.01"/>',
            'quote' => '<path d="M10 11H5a2 2 0 0 0-2 2v5h7v-5H6c0-3 1-5 4-7M21 11h-5a2 2 0 0 0-2 2v5h7v-5h-4c0-3 1-5 4-7"/>',
            'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
            'list-numbered' => '<path d="M10 6h10M10 12h10M10 18h10M4 5h1v4M4 9h2M4 13h2l-2 2h2M4 18h2"/>',
            'mention' => '<circle cx="12" cy="12" r="9"/><path d="M16 12v1a2 2 0 0 0 4 0v-1a8 8 0 1 0-3 6M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/>',
            'spoiler' => '<path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/><path d="m4 4 16 16"/>',
            'spoiler-inline' => '<path d="M3 12s3.2-5.5 9-5.5 9 5.5 9 5.5-3.2 5.5-9 5.5S3 12 3 12Z"/><circle cx="12" cy="12" r="2"/>',
            'horizontal-rule' => '<path d="M4 12h16M7 7h10M7 17h10"/>',
            'table' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16M15 4v16"/>',
            'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
            'media' => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/>',
            'link-preview' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h7"/><path d="M14 3v5h5M14 3l5 5M8 12h5M8 16h3"/><circle cx="17" cy="17" r="3"/><path d="m19.2 19.2 2 2"/>',
            'embed' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
            'more' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
            'spellcheck' => '<path d="m4 12 4 4L20 4M4 20h16M7 20l5-11 5 11M9 16h6"/>',
            'undo' => '<path d="M9 14 4 9l5-5M4 9h9a7 7 0 0 1 0 14h-2"/>',
            'redo' => '<path d="m15 14 5-5-5-5M20 9h-9a7 7 0 0 0 0 14h2"/>',
            'eraser' => '<path d="m7 21 10-10M5 14l8-9a2 2 0 0 1 3 0l4 4a2 2 0 0 1 0 3l-8 9H8l-4-4a2 2 0 0 1 0-3Z"/>',
            'preview' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h8M14 2v6h6M14 2l6 6M8 13h6M8 17h4"/><circle cx="18" cy="17" r="3"/><path d="m20.2 19.2 1.8 1.8"/>',
        ];
        $path = $paths[$name] ?? '';
        if ($path === '') {
            throw new InvalidArgumentException('Editor icon is not registered.');
        }
        return '<svg class="fx-editor__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"'
            . ' xmlns="http://www.w3.org/2000/svg">' . $path . '</svg>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
