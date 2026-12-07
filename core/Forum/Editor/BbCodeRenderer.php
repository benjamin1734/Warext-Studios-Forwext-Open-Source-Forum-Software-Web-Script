<?php

declare(strict_types=1);

namespace Forwext\Core\Forum\Editor;

use Forwext\Core\Domain\User\UserId;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final readonly class BbCodeRenderer
{
    private const MAX_SOURCE_BYTES = 100000;
    private const MAX_NESTING_DEPTH = 32;
    private const MAX_PLAIN64_BYTES = 65536;
    private const MAX_PLAIN64_ATTRIBUTE_BYTES = 87382;

    public function __construct(
        private SafeEditorLinkPolicy $links,
        private MentionResolver $mentions,
        private EmbedResolver $embeds,
        private ?BasePath $basePath = null,
        private string $locale = 'tr',
    ) {
    }

    public function render(string $source): string
    {
        if (strlen($source) > self::MAX_SOURCE_BYTES) {
            throw new InvalidArgumentException('BBCode source exceeds the supported render limit.');
        }
        if (preg_match('//u', $source) !== 1) {
            throw new InvalidArgumentException('BBCode source must be valid UTF-8.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $source) === 1) {
            throw new InvalidArgumentException('BBCode source contains unsupported control characters.');
        }

        $offset = 0;
        [$html] = $this->renderSequence($source, $offset, null, 0);
        return '<div class="fx-rich-text">' . $html . '</div>';
    }

    /** @return array{0:string,1:bool} */
    private function renderSequence(string $source, int &$offset, ?string $untilTag, int $depth): array
    {
        $html = '';
        $length = strlen($source);
        while ($offset < $length) {
            $next = strpos($source, '[', $offset);
            if ($next === false) {
                $html .= $this->escapeText(substr($source, $offset));
                $offset = $length;
                return [$html, false];
            }
            if ($next > $offset) {
                $html .= $this->escapeText(substr($source, $offset, $next - $offset));
                $offset = $next;
            }

            if (preg_match('/\G\[(\/?)\s*([a-z0-9]+)(?:=([^\]\r\n]+))?\]/i', $source, $match, 0, $offset) !== 1) {
                $html .= '&#91;';
                ++$offset;
                continue;
            }

            $token = $match[0];
            $closing = $match[1] === '/';
            $tag = strtolower($match[2]);
            $attribute = array_key_exists(3, $match) ? trim($match[3]) : null;
            $offset += strlen($token);

            if ($closing) {
                if ($untilTag !== null && $tag === $untilTag) {
                    return [$html, true];
                }
                $html .= $this->escapeText($token);
                continue;
            }

            if ($tag === 'plain64') {
                $html .= $this->renderPlain64($attribute);
                continue;
            }

            if ($tag === 'plain') {
                $html .= $this->renderPlain($source, $offset, $token);
                continue;
            }

            if ($tag === 'code') {
                $closing = $this->findClosingTag($source, $offset, 'code');
                if ($closing === null) {
                    $html .= $this->escapeText($token);
                    continue;
                }
                [$closeStart, $closeEnd] = $closing;
                $raw = substr($source, $offset, $closeStart - $offset);
                $language = strtolower(trim($attribute ?? ''));
                $languageClass = preg_match('/\A[a-z0-9_+-]{1,32}\z/D', $language) === 1
                    ? ' class="language-' . $language . '"'
                    : '';
                $html .= '<pre class="fx-bbcode-code"><code' . $languageClass . '>' . $this->escape($raw) . '</code></pre>';
                $offset = $closeEnd;
                continue;
            }

            if ($tag === 'icode') {
                $html .= $this->renderInlineCode($source, $offset, $token, $attribute, $depth);
                continue;
            }

            if ($tag === 'user') {
                $html .= $this->renderUser($source, $offset, $token, $attribute, $depth);
                continue;
            }

            if ($tag === 'attach') {
                $html .= $this->renderAttachment($source, $offset, $token, $attribute);
                continue;
            }

            if ($tag === 'media') {
                $html .= $this->renderMedia($source, $offset, $token, $attribute);
                continue;
            }

            if ($tag === 'hr') {
                $html .= '<hr class="fx-bbcode-rule">';
                continue;
            }

            if ($tag === 'list') {
                $html .= $this->renderList($source, $offset, $attribute, $depth);
                continue;
            }

            if ($tag === 'img') {
                $html .= $this->renderImage($source, $offset, $token);
                continue;
            }

            if ($tag === 'mention') {
                $html .= $this->renderMention($attribute);
                continue;
            }

            if ($tag === 'emoji') {
                $key = $attribute === null ? '' : strtolower(trim($attribute, " \t\n\r\0\x0B\"'"));
                $html .= EmojiCatalog::tag($key) ?? '<span class="fx-emoji fx-emoji--missing">�</span>';
                continue;
            }

            if ($tag === 'embed') {
                $html .= $this->renderEmbed($source, $offset, $attribute, $token);
                continue;
            }

            if ($tag === 'email' && $attribute === null) {
                $html .= $this->renderSimpleEmail($source, $offset, $token);
                continue;
            }

            if ($tag === 'url' && $attribute === null) {
                $html .= $this->renderSimpleUrl($source, $offset, $token);
                continue;
            }

            if (!in_array($tag, ['b', 'i', 'u', 's', 'quote', 'url', 'email', 'color', 'size', 'align', 'font', 'spoiler', 'ispoiler', 'indent', 'heading', 'left', 'center', 'right', 'table', 'tr', 'th', 'td'], true)) {
                $html .= $this->escapeText($token);
                continue;
            }

            if (
                ($tag === 'tr' && $untilTag !== 'table')
                || (($tag === 'th' || $tag === 'td') && $untilTag !== 'tr')
            ) {
                $html .= $this->escapeText($token);
                continue;
            }

            if ($depth >= self::MAX_NESTING_DEPTH) {
                $html .= $this->escapeText($token);
                continue;
            }

            [$inner, $closed] = $this->renderSequence($source, $offset, $tag, $depth + 1);
            if (!$closed) {
                $html .= $this->escapeText($token) . $inner;
                return [$html, false];
            }

            $html .= $this->wrapContainer($tag, $attribute, $inner);
        }

        return [$html, false];
    }

    private function renderPlain64(?string $attribute): string
    {
        if ($attribute === null
            || strlen($attribute) > self::MAX_PLAIN64_ATTRIBUTE_BYTES
            || preg_match('/\A[A-Za-z0-9_-]+\z/D', $attribute) !== 1
        ) {
            return '<span class="fx-bbcode-plain fx-bbcode-plain--invalid"></span>';
        }
        $padded = strtr($attribute, '-_', '+/');
        $padding = strlen($padded) % 4;
        if ($padding !== 0) {
            $padded .= str_repeat('=', 4 - $padding);
        }
        $decoded = base64_decode($padded, true);
        if (!is_string($decoded)
            || strlen($decoded) > self::MAX_PLAIN64_BYTES
            || preg_match('//u', $decoded) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $decoded) === 1
        ) {
            return '<span class="fx-bbcode-plain fx-bbcode-plain--invalid"></span>';
        }
        return '<span class="fx-bbcode-plain">' . $this->escapeText($decoded) . '</span>';
    }

    private function wrapContainer(string $tag, ?string $attribute, string $inner): string
    {
        return match ($tag) {
            'b' => '<strong>' . $inner . '</strong>',
            'i' => '<em>' . $inner . '</em>',
            'u' => '<u>' . $inner . '</u>',
            's' => '<s>' . $inner . '</s>',
            'quote' => $this->renderQuote($attribute, $inner),
            'url' => $this->renderAttributedUrl($attribute, $inner),
            'email' => $this->renderAttributedEmail($attribute, $inner),
            'color' => $this->renderColor($attribute, $inner),
            'size' => $this->renderSize($attribute, $inner),
            'align' => $this->renderAlignment($attribute, $inner),
            'font' => $this->renderFont($attribute, $inner),
            'spoiler' => '<details class="fx-bbcode-spoiler"><summary>' . ($this->locale === 'en' ? 'Show spoiler content' : 'Spoiler içeriğini göster') . '</summary><div>' . $inner . '</div></details>',
            'ispoiler' => '<details class="fx-bbcode-ispoiler"><summary><span class="fx-bbcode-ispoiler__hint">' . ($this->locale === 'en' ? 'Show hidden text' : 'Gizli metni göster') . '</span><span class="fx-bbcode-ispoiler__hide">' . ($this->locale === 'en' ? 'Hide hidden text' : 'Gizli metni gizle') . '</span></summary><span class="fx-bbcode-ispoiler__content">' . $inner . '</span></details>',
            'indent' => $this->renderIndent($attribute, $inner),
            'heading' => $this->renderHeading($attribute, $inner),
            'left', 'center', 'right' => '<div class="fx-bbcode-align fx-bbcode-align--' . $tag . '">' . $inner . '</div>',
            'table' => '<div class="fx-bbcode-table-wrap"><table class="fx-bbcode-table"><tbody>' . $inner . '</tbody></table></div>',
            'tr' => '<tr>' . $inner . '</tr>',
            'th' => '<th>' . $inner . '</th>',
            'td' => '<td>' . $inner . '</td>',
            default => $inner,
        };
    }

    private function renderColor(?string $attribute, string $inner): string
    {
        $color = strtolower(trim($attribute ?? '', " \t\n\r\0\x0B\"'"));
        $namedColors = ['black','white','red','green','blue','yellow','orange','purple','pink','gray','grey','teal','navy','maroon','lime','aqua','olive','silver'];
        if (preg_match('/\A#[0-9a-f]{3}(?:[0-9a-f]{3})?\z/D', $color) !== 1 && !in_array($color, $namedColors, true)) {
            return $inner;
        }
        return '<span class="fx-bbcode-color" style="color:' . $color . '">' . $inner . '</span>';
    }

    private function renderSize(?string $attribute, string $inner): string
    {
        $sizes = ['1'=>'0.75em','2'=>'0.875em','3'=>'1em','4'=>'1.125em','5'=>'1.25em','6'=>'1.5em','7'=>'2em'];
        $size = trim($attribute ?? '');
        return isset($sizes[$size])
            ? '<span class="fx-bbcode-size" style="font-size:' . $sizes[$size] . '">' . $inner . '</span>'
            : $inner;
    }

    private function renderAlignment(?string $attribute, string $inner): string
    {
        $alignment = strtolower(trim($attribute ?? ''));
        return in_array($alignment, ['left','center','right','justify'], true)
            ? '<div class="fx-bbcode-align fx-bbcode-align--' . $alignment . '">' . $inner . '</div>'
            : $inner;
    }

    private function renderFont(?string $attribute, string $inner): string
    {
        $fonts = [
            'arial'=>'Arial, sans-serif', 'georgia'=>'Georgia, serif', 'tahoma'=>'Tahoma, sans-serif',
            'verdana'=>'Verdana, sans-serif', 'courier new'=>'"Courier New", monospace',
            'trebuchet ms'=>'"Trebuchet MS", sans-serif',
        ];
        $font = strtolower(trim($attribute ?? '', " \t\n\r\0\x0B\"'"));
        return isset($fonts[$font])
            ? '<span class="fx-bbcode-font" style="font-family:' . $fonts[$font] . '">' . $inner . '</span>'
            : $inner;
    }

    private function renderIndent(?string $attribute, string $inner): string
    {
        $level = trim($attribute ?? '1');
        if (preg_match('/\A[1-5]\z/D', $level) !== 1) $level = '1';
        return '<div class="fx-bbcode-indent fx-bbcode-indent--' . $level . '">' . $inner . '</div>';
    }

    private function renderHeading(?string $attribute, string $inner): string
    {
        $level = trim($attribute ?? '2');
        if (!in_array($level, ['1','2','3'], true)) return $inner;
        $tag = match ($level) { '1'=>'h2', '2'=>'h3', default=>'h4' };
        return '<' . $tag . ' class="fx-bbcode-heading">' . $inner . '</' . $tag . '>';
    }

    private function renderPlain(string $source, int &$offset, string $token): string
    {
        $closing = $this->findClosingTag($source, $offset, 'plain');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $raw = substr($source, $offset, $closeStart - $offset);
        $offset = $closeEnd;
        return '<span class="fx-bbcode-plain">' . $this->escapeText($raw) . '</span>';
    }

    private function renderInlineCode(string $source, int &$offset, string $token, ?string $attribute, int $depth): string
    {
        $closing = $this->findClosingTag($source, $offset, 'icode');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $raw = substr($source, $offset, $closeStart - $offset);
        $offset = $closeEnd;
        $content = strtolower(trim($attribute ?? '')) === 'rich'
            ? $this->renderFragment($raw, $depth + 1)
            : $this->escapeText($raw);
        return '<code class="fx-bbcode-inline-code">' . $content . '</code>';
    }

    private function renderUser(string $source, int &$offset, string $token, ?string $attribute, int $depth): string
    {
        $closing = $this->findClosingTag($source, $offset, 'user');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $raw = substr($source, $offset, $closeStart - $offset);
        $offset = $closeEnd;
        $inner = $this->renderFragment($raw, $depth + 1);
        try {
            $target = $attribute === null ? null : $this->mentions->resolve(UserId::fromStored(trim($attribute)));
        } catch (InvalidArgumentException) {
            $target = null;
        }
        if ($target === null) return $inner;
        $url = $this->links->normalize($target->url);
        return $url === null ? $inner : '<a class="fx-mention" href="' . $this->escape($url) . '">' . $inner . '</a>';
    }

    private function renderAttachment(string $source, int &$offset, string $token, ?string $attribute): string
    {
        $closing = $this->findClosingTag($source, $offset, 'attach');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $id = trim(substr($source, $offset, $closeStart - $offset));
        $offset = $closeEnd;
        if (preg_match('/\A[a-f0-9]{32}\z/iD', $id) !== 1) return '<span class="fx-bbcode-attachment--missing">Ek dosya kullanılamıyor.</span>';
        $url = $this->basePath?->prepend('/attachments/' . rawurlencode($id)) ?? '/attachments/' . rawurlencode($id);
        $label = strtolower(trim($attribute ?? '')) === 'full' ? 'Tam boy ek dosya' : 'Ek dosyayı görüntüle';
        return '<a class="fx-bbcode-attachment" href="' . $this->escape($url) . '"><span aria-hidden="true">↗</span> ' . $label . '</a>';
    }

    private function renderMedia(string $source, int &$offset, string $token, ?string $provider): string
    {
        $closing = $this->findClosingTag($source, $offset, 'media');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $value = trim(substr($source, $offset, $closeStart - $offset));
        $offset = $closeEnd;
        $site = strtolower(trim($provider ?? ''));
        $mediaId = null;
        if ($site === 'youtube') {
            if (preg_match('/\A[a-z0-9_-]{6,20}\z/iD', $value) === 1) $mediaId = $value;
            else {
                $parts = parse_url($value);
                $host = strtolower((string) ($parts['host'] ?? ''));
                if (in_array($host, ['youtu.be','www.youtu.be'], true)) $mediaId = trim((string) ($parts['path'] ?? ''), '/');
                elseif (in_array($host, ['youtube.com','www.youtube.com','m.youtube.com','youtube-nocookie.com','www.youtube-nocookie.com'], true)) {
                    parse_str((string) ($parts['query'] ?? ''), $query);
                    $mediaId = is_string($query['v'] ?? null) ? $query['v'] : null;
                    if ($mediaId === null && preg_match('~\A/(?:embed|shorts)/([a-z0-9_-]{6,20})~i', (string) ($parts['path'] ?? ''), $match) === 1) $mediaId = $match[1];
                }
            }
            if (is_string($mediaId) && preg_match('/\A[a-z0-9_-]{6,20}\z/iD', $mediaId) === 1) {
                return '<div class="fx-bbcode-media"><iframe loading="lazy" title="YouTube video" src="https://www.youtube-nocookie.com/embed/' . $this->escape($mediaId) . '" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div>';
            }
        }
        if ($site === 'vimeo') {
            if (preg_match('/\A[0-9]{6,12}\z/D', $value) === 1) $mediaId = $value;
            else {
                $parts = parse_url($value);
                $host = strtolower((string) ($parts['host'] ?? ''));
                if (in_array($host, ['vimeo.com','www.vimeo.com','player.vimeo.com'], true)
                    && preg_match('~([0-9]{6,12})(?:/)?\z~', (string) ($parts['path'] ?? ''), $match) === 1) $mediaId = $match[1];
            }
            if (is_string($mediaId) && preg_match('/\A[0-9]{6,12}\z/D', $mediaId) === 1) {
                return '<div class="fx-bbcode-media"><iframe loading="lazy" title="Vimeo video" src="https://player.vimeo.com/video/' . $this->escape($mediaId) . '" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe></div>';
            }
        }
        $url = $this->links->normalize($value);
        return $url === null
            ? '<span class="fx-bbcode-media--unsupported">Bu medya kaynağı desteklenmiyor.</span>'
            : '<a class="fx-bbcode-media-link" href="' . $this->escape($url) . '" rel="nofollow ugc noopener" target="_blank">Medya bağlantısını aç</a>';
    }

    private function renderList(string $source, int &$offset, ?string $attribute, int $depth): string
    {
        $closing = $this->findClosingTag($source, $offset, 'list');
        if ($closing === null) {
            return '&#91;list&#93;';
        }
        [$closeStart, $closeEnd] = $closing;
        $raw = substr($source, $offset, $closeStart - $offset);
        $offset = $closeEnd;
        if ($depth >= self::MAX_NESTING_DEPTH) {
            return $this->escapeText('[list' . ($attribute === null ? '' : '=' . $attribute) . ']' . $raw . '[/list]');
        }
        $listKind = trim($attribute ?? '');
        $ordered = in_array($listKind, ['1','a','A','i','I'], true);
        $tag = $ordered ? 'ol' : 'ul';
        $type = $ordered ? ' type="' . $listKind . '"' : '';
        $items = $this->splitListItems($raw);
        $html = '';
        foreach ($items as $index => $item) {
            $item = trim($item);
            if ($item === '') continue;
            $html .= '<li>' . $this->renderFragment($item, $depth + 1) . '</li>';
        }
        if ($html === '') {
            $html = '<li>' . $this->renderFragment($raw, $depth + 1) . '</li>';
        }
        return '<' . $tag . ' class="fx-bbcode-list"' . $type . '>' . $html . '</' . $tag . '>';
    }

    /** @return list<string> */
    private function splitListItems(string $raw): array
    {
        $pattern = '/\[\*\]|\[\s*\/?\s*list(?:=[^\]\r\n]+)?\]/i';
        $count = preg_match_all($pattern, $raw, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        if ($count === false || $count === 0) return [$raw];
        $items = [];
        $cursor = 0;
        $nestedDepth = 0;
        $started = false;
        foreach ($matches as $match) {
            $marker = $match[0][0];
            if (preg_match('/\A\[\s*list/i', $marker) === 1) {
                ++$nestedDepth;
                continue;
            }
            if (preg_match('/\A\[\s*\/\s*list/i', $marker) === 1) {
                $nestedDepth = max(0, $nestedDepth - 1);
                continue;
            }
            if ($nestedDepth !== 0) continue;
            $start = $match[0][1];
            if ($started) {
                $items[] = substr($raw, $cursor, $start - $cursor);
            } elseif (trim(substr($raw, 0, $start)) !== '') {
                $items[] = substr($raw, 0, $start);
            }
            $cursor = $start + strlen($marker);
            $started = true;
        }
        if (!$started) return [$raw];
        $items[] = substr($raw, $cursor);
        return $items;
    }

    private function renderImage(string $source, int &$offset, string $token): string
    {
        $closing = $this->findClosingTag($source, $offset, 'img');
        if ($closing === null) {
            return $this->escapeText($token);
        }
        [$closeStart, $closeEnd] = $closing;
        $rawUrl = trim(substr($source, $offset, $closeStart - $offset), " \t\n\r\0\x0B\"'");
        $offset = $closeEnd;
        $url = $this->links->normalize($rawUrl);
        if ($url === null) {
            return '<span class="fx-bbcode-image--invalid">' . $this->escapeText($rawUrl) . '</span>';
        }
        return '<img class="fx-bbcode-image" src="' . $this->escape($url)
            . '" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
    }

    private function findClosingTag(string $source, int $offset, string $tag): ?array
    {
        $pattern = '/\[\s*(\/?)\s*' . preg_quote($tag, '/') . '(?:=[^\]\r\n]+)?\]/i';
        $count = preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $offset);
        if ($count === false || $count === 0) {
            return null;
        }
        $depth = 1;
        foreach ($matches as $match) {
            if ($match[1][0] === '/') {
                --$depth;
                if ($depth === 0) {
                    return [$match[0][1], $match[0][1] + strlen($match[0][0])];
                }
            } else {
                ++$depth;
            }
        }
        return null;
    }

    private function renderFragment(string $source, int $depth): string
    {
        $offset = 0;
        [$html] = $this->renderSequence($source, $offset, null, $depth);
        return $html;
    }

    private function renderQuote(?string $attribute, string $inner): string
    {
        $label = $attribute === null ? '' : trim($attribute, " \t\n\r\0\x0B\"'");
        $footer = $label === '' ? '' : '<footer class="fx-bbcode-quote__author">' . $this->escape($label) . '</footer>';
        return '<blockquote class="fx-bbcode-quote">' . $footer . '<div>' . $inner . '</div></blockquote>';
    }

    private function renderAttributedUrl(?string $attribute, string $inner): string
    {
        $raw = $attribute === null ? '' : trim($attribute, " \t\n\r\0\x0B\"'");
        $url = $this->links->normalize($raw);
        if ($url === null) {
            return '<span class="fx-bbcode-link--invalid">' . $inner . '</span>';
        }
        return '<a class="fx-bbcode-link" href="' . $this->escape($url)
            . '" rel="nofollow ugc noopener">' . $inner . '</a>';
    }

    private function renderAttributedEmail(?string $attribute, string $inner): string
    {
        $email = trim($attribute ?? '', " \t\n\r\0\x0B\"'");
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return $inner;
        return '<a class="fx-bbcode-email" href="mailto:' . $this->escape($email) . '">' . $inner . '</a>';
    }

    private function renderSimpleEmail(string $source, int &$offset, string $token): string
    {
        $closing = $this->findClosingTag($source, $offset, 'email');
        if ($closing === null) return $this->escapeText($token);
        [$closeStart, $closeEnd] = $closing;
        $email = trim(substr($source, $offset, $closeStart - $offset));
        $offset = $closeEnd;
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return $this->escapeText($email);
        return '<a class="fx-bbcode-email" href="mailto:' . $this->escape($email) . '">' . $this->escapeText($email) . '</a>';
    }

    private function renderSimpleUrl(string $source, int &$offset, string $token): string
    {
        $close = stripos($source, '[/url]', $offset);
        if ($close === false) {
            return $this->escapeText($token);
        }
        $raw = trim(substr($source, $offset, $close - $offset));
        $offset = $close + 6;
        $url = $this->links->normalize($raw);
        if ($url === null) {
            return '<span class="fx-bbcode-link--invalid">' . $this->escapeText($raw) . '</span>';
        }
        return '<a class="fx-bbcode-link" href="' . $this->escape($url)
            . '" rel="nofollow ugc noopener">' . $this->escape($raw) . '</a>';
    }

    private function renderMention(?string $attribute): string
    {
        if ($attribute === null) {
            return '<span class="fx-mention fx-mention--missing">@mention</span>';
        }
        $id = trim($attribute, " \t\n\r\0\x0B\"'");
        try {
            $target = $this->mentions->resolve(UserId::fromStored($id));
        } catch (InvalidArgumentException) {
            $target = null;
        }
        if ($target === null) {
            return '<span class="fx-mention fx-mention--missing">@mention</span>';
        }
        $url = $this->links->normalize($target->url);
        if ($url === null) {
            return '<span class="fx-mention">' . $this->escape($target->label) . '</span>';
        }
        return '<a class="fx-mention" href="' . $this->escape($url) . '">' . $this->escape($target->label) . '</a>';
    }

    private function renderEmbed(string $source, int &$offset, ?string $attribute, string $token): string
    {
        if ($attribute !== null) {
            $raw = trim($attribute, " \t\n\r\0\x0B\"'");
        } else {
            $close = stripos($source, '[/embed]', $offset);
            if ($close === false) {
                return $this->escapeText($token);
            }
            $raw = trim(substr($source, $offset, $close - $offset));
            $offset = $close + 8;
        }

        $target = $this->embeds->resolve($raw);
        if ($target === null) {
            return '<span class="fx-embed fx-embed--invalid">' . $this->escape($raw) . '</span>';
        }
        return '<figure class="fx-embed"><a href="' . $this->escape($target->url)
            . '" rel="nofollow ugc noopener" target="_blank"><span class="fx-embed__label">'
            . $this->escape($target->label) . '</span><span class="fx-embed__url">'
            . $this->escape($target->url) . '</span></a></figure>';
    }

    private function escapeText(string $value): string
    {
        $normalized = str_replace("\r\n", "\n", str_replace("\r", "\n", $value));
        $escaped = EmojiCatalog::renderAliases($this->escape($normalized));
        return str_replace("\n", "<br>\n", $escaped);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
