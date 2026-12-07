<?php

declare(strict_types=1);

namespace Forwext\Core\Admin\Navigation;

enum AdminNavigationSection: string
{
    case UsersAccess = 'users-access';
    case ForumContent = 'forum-content';
    case Moderation = 'moderation';
    case Support = 'support';
    case Commerce = 'commerce';
    case Analytics = 'analytics';
    case Appearance = 'appearance';
    case Community = 'community';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::UsersAccess => 'Kullanıcılar ve Erişim',
            self::ForumContent => 'Forumlar ve İçerik',
            self::Moderation => 'Moderasyon',
            self::Support => 'Destek ve Hata Bildirimleri',
            self::Commerce => 'Ticaret ve Gelir',
            self::Analytics => 'Analiz ve Raporlama',
            self::Appearance => 'Görünüm',
            self::Community => 'Topluluk Araçları',
            self::System => 'Sistem ve Entegrasyonlar',
        };
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::UsersAccess => 5,
            self::ForumContent => 10,
            self::Moderation => 20,
            self::Support => 25,
            self::Commerce => 30,
            self::Analytics => 40,
            self::Appearance => 50,
            self::Community => 60,
            self::System => 70,
        };
    }
}
