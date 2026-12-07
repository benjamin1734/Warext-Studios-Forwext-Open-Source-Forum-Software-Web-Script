<?php

declare(strict_types=1);

namespace Forwext\Core\Discord;

use Forwext\Core\Config\ConfigRepository;
use Forwext\Core\Security\Secret\SecretStore;

final readonly class DiscordIntegrationAdminService
{
    public function __construct(
        private ConfigRepository $config,
        private SecretStore $secrets,
        private DiscordBotApiClient $discord,
    ) {}

    public function testConnection(): string
    {
        $guildId = $this->config->get('discord.guild_id');
        $secretName = $this->config->get('discord.bot_token_secret_name', 'discord.bot_token');
        $token = is_string($secretName) ? $this->secrets->get($secretName) : null;
        if (!is_string($guildId) || !is_string($token) || $token === '') {
            throw new DiscordApiException(400, 'Önce Discord sunucu kimliğini ve bot tokenını kaydet.');
        }
        return $this->discord->testGuild($guildId, $token);
    }

    public function testWebhook(): void
    {
        $secretName = $this->config->get('discord.webhook_secret_name', 'discord.webhook_url');
        $url = is_string($secretName) ? $this->secrets->get($secretName) : null;
        if (!is_string($url) || $url === '') {
            throw new DiscordApiException(400, 'Önce Discord kanal webhook URL’sini güvenli entegrasyon alanına kaydet.');
        }
        $this->discord->sendWebhookTest($url);
    }
}
