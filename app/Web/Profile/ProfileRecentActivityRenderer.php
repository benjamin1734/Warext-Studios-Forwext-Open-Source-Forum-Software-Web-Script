<?php

declare(strict_types=1);

namespace Forwext\App\Web\Profile;

use DateTimeZone;
use Forwext\Core\Domain\Access\Permission\PermissionDeniedException;
use Forwext\Core\Domain\Entity\EntityId;
use Forwext\Core\Profile\Content\UserForumContentItem;
use Forwext\Core\Profile\Content\UserForumContentReader;
use Forwext\Core\Profile\Content\UserForumContentType;
use Forwext\Core\Routing\BasePath;
use InvalidArgumentException;

final readonly class ProfileRecentActivityRenderer
{
    public function __construct(
        private UserForumContentReader $content,
        private BasePath $basePath,
        private DateTimeZone $timezone,
    ) {
    }

    public function render(EntityId $viewerId, EntityId $targetUserId, string $username): string
    {
        try {
            $items = [
                ...$this->content->threads($viewerId, $targetUserId, 5),
                ...$this->content->posts($viewerId, $targetUserId, 5),
            ];
        } catch (PermissionDeniedException|InvalidArgumentException) {
            return '';
        }

        usort(
            $items,
            static fn (UserForumContentItem $left, UserForumContentItem $right): int =>
                $right->updatedAt <=> $left->updatedAt,
        );

        $rows = '';
        foreach (array_slice($items, 0, 6) as $item) {
            $isThread = $item->type === UserForumContentType::Thread;
            $href = $this->basePath->prepend('/threads/' . rawurlencode($item->threadId->value()));
            if (!$isThread) {
                $href .= '#post-' . rawurlencode($item->contentId->value());
            }
            $excerpt = trim($item->excerpt);
            if (mb_strlen($excerpt, 'UTF-8') > 180) {
                $excerpt = mb_substr($excerpt, 0, 180, 'UTF-8') . '…';
            }
            $rows .= '<article class="profile-recent-activity-row"><span class="profile-recent-activity-icon" aria-hidden="true">'
                . ($isThread ? '▤' : '↳') . '</span><div class="profile-recent-activity-copy">'
                . '<span class="profile-recent-activity-kicker">' . ($isThread ? 'Konu açtı' : 'Mesaj yazdı')
                . ' · ' . ProfileHtml::escape($item->forumTitle) . '</span><h3><a href="'
                . ProfileHtml::escape($href) . '">' . ProfileHtml::escape($item->threadTitle) . '</a></h3>'
                . ($excerpt === '' ? '' : '<p>' . ProfileHtml::escape($excerpt) . '</p>')
                . '</div><time datetime="' . ProfileHtml::escape($item->updatedAt->format(DATE_ATOM)) . '">'
                . ProfileHtml::escape($item->updatedAt->setTimezone($this->timezone)->format('d.m.Y H:i'))
                . '</time></article>';
        }

        if ($rows === '') {
            $rows = '<div class="profile-recent-activity-empty"><strong>Henüz görünür forum etkinliği yok.</strong>'
                . '<span>Bu üyenin erişebildiğin forumlardaki son konuları ve mesajları burada görünür.</span></div>';
        }

        $memberPath = ProfileHtml::memberPath($this->basePath, $username);
        return '<section class="profile-section profile-recent-activity" id="recent-activity">'
            . '<header><h2>Son forum etkinliği</h2><nav aria-label="Üyenin forum içerikleri">'
            . '<a href="' . ProfileHtml::escape($memberPath . '/content/threads') . '">Tüm konular</a>'
            . '<a href="' . ProfileHtml::escape($memberPath . '/content/posts') . '">Tüm mesajlar</a></nav></header>'
            . '<div class="profile-recent-activity-list" aria-label="Son forum etkinlikleri">' . $rows . '</div></section>';
    }
}
