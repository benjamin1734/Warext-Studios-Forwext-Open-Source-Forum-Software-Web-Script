<?php

declare(strict_types=1);

namespace Forwext\Core\Discord;

use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Routing\BasePath;
use Forwext\Core\Security\Secret\SecretStore;

final readonly class DiscordForumNotifier
{
    public function __construct(
        private ConfigRepository $config,
        private SecretStore $secrets,
        private DiscordBotApiClient $discord,
        private string $canonicalUrl,
        private BasePath $basePath,
    ) {}

    public function newThread(string $forumTitle, string $threadTitle, string $threadId): void
    {
        if ($this->config->get('discord.notifications_enabled') !== true) {
            return;
        }
        $secretName = $this->config->get('discord.webhook_secret_name', 'discord.webhook_url');
        $url = is_string($secretName) ? $this->secrets->get($secretName) : null;
        if (!is_string($url) || $url === '') {
            return;
        }
        $path = $this->basePath->prepend('/threads/' . rawurlencode($threadId));
        $link = rtrim($this->canonicalUrl, '/') . $path;
        $content = "**Yeni forum konusu**\n" . self::safe($forumTitle) . ' · '
            . self::safe($threadTitle) . "\n<" . $link . ">";
        $this->discord->sendWebhookMessage($url, $content);
    }

    private static function safe(string $value): string
    {
        return preg_replace('/[\r\n<>`]/u', ' ', trim($value)) ?? '';
    }
}
