<?php

declare(strict_types=1);

namespace Forwext\Core\Discord;

use SensitiveParameter;

final readonly class DiscordBotApiClient
{
    private const API = 'https://discord.com/api/v10';

    public function testGuild(string $guildId, #[SensitiveParameter] string $botToken): string
    {
        $this->snowflake($guildId);
        $guild = $this->request('GET', '/guilds/' . $guildId, $botToken);
        $roles = $this->request('GET', '/guilds/' . $guildId . '/roles', $botToken);
        if (!is_array($roles)) {
            throw new DiscordApiException(502, 'Discord returned an invalid role list.');
        }
        return is_string($guild['name'] ?? null) ? $guild['name'] : 'Discord sunucusu';
    }

    /** @return list<string> */
    public function memberRoleIds(string $guildId, string $userId, #[SensitiveParameter] string $botToken): array
    {
        $this->snowflake($guildId);
        $this->snowflake($userId);
        $member = $this->request('GET', '/guilds/' . $guildId . '/members/' . $userId, $botToken);
        $roles = $member['roles'] ?? null;
        if (!is_array($roles)) {
            throw new DiscordApiException(502, 'Discord returned an invalid member role list.');
        }
        return array_values(array_filter($roles, 'is_string'));
    }

    public function setMemberRole(string $guildId, string $userId, string $roleId, #[SensitiveParameter] string $botToken, bool $enabled): void
    {
        $this->snowflake($guildId);
        $this->snowflake($userId);
        $this->snowflake($roleId);
        $this->request($enabled ? 'PUT' : 'DELETE', '/guilds/' . $guildId . '/members/' . $userId . '/roles/' . $roleId, $botToken, null, true);
    }

    public function sendWebhookTest(#[SensitiveParameter] string $url): void
    {
        $this->sendWebhookMessage($url, 'Forwext Discord bağlantı testi başarılı.');
    }

    public function sendWebhookMessage(#[SensitiveParameter] string $url, string $content): void
    {
        $this->assertWebhookUrl($url);
        $this->requestToUrl('POST', $url . (str_contains($url, '?') ? '&' : '?') . 'wait=true', null, [
            'content' => $content,
            'allowed_mentions' => ['parse' => []],
        ]);
    }

    private function assertWebhookUrl(#[SensitiveParameter] string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !in_array(strtolower((string) ($parts['host'] ?? '')), ['discord.com', 'discordapp.com'], true)
            || !preg_match('#^/api/webhooks/[0-9]{17,20}/[A-Za-z0-9._-]{20,}$#D', (string) ($parts['path'] ?? ''))
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || strlen($url) > 2048
        ) {
            throw new DiscordApiException(400, 'Discord webhook URL biçimi geçersiz.');
        }
    }

    /** @param array<string,mixed>|null $json @return array<string,mixed> */
    private function request(string $method, string $path, #[SensitiveParameter] string $botToken, ?array $json = null, bool $allowNoContent = false): array
    {
        if (strlen($botToken) < 20 || strlen($botToken) > 512 || preg_match('/[\r\n]/', $botToken) === 1) {
            throw new DiscordApiException(503, 'Discord bot token yapılandırılmamış veya geçersiz.');
        }
        return $this->requestToUrl($method, self::API . $path, $botToken, $json, $allowNoContent);
    }

    /** @param array<string,mixed>|null $json @return array<string,mixed> */
    private function requestToUrl(string $method, string $url, ?string $botToken, ?array $json = null, bool $allowNoContent = false): array
    {
        $headers = ['Accept: application/json', 'User-Agent: Forwext-Forum/1.0'];
        if ($botToken !== null) {
            $headers[] = 'Authorization: Bot ' . $botToken;
        }
        $body = $json === null ? null : json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        $payload = '';
        $status = 0;
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            if ($curl === false) {
                throw new DiscordApiException(503, 'Discord bağlantısı başlatılamadı.');
            }
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
            ]);
            $response = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);
            if (!is_string($response)) {
                throw new DiscordApiException(503, 'Discord servisine ulaşılamadı.');
            }
            $payload = $response;
        } else {
            if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
                throw new DiscordApiException(503, 'Discord bağlantısı için cURL veya allow_url_fopen gerekli.');
            }
            $context = stream_context_create(['http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body ?? '',
                'timeout' => 12,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ]]);
            $response = @file_get_contents($url, false, $context, 0, 65537);
            $responseHeaders = $http_response_header ?? [];
            if (isset($responseHeaders[0]) && preg_match('/\s([0-9]{3})\s/', $responseHeaders[0], $match) === 1) {
                $status = (int) $match[1];
            }
            $payload = is_string($response) ? $response : '';
        }
        if (strlen($payload) > 65536) {
            throw new DiscordApiException(502, 'Discord yanıtı boyut sınırını aştı.');
        }
        if ($allowNoContent && $status === 204) {
            return [];
        }
        if ($status < 200 || $status >= 300) {
            $message = match ($status) {
                401 => 'Discord bot token reddedildi.',
                403 => 'Botun sunucuya veya rol yönetimine erişim izni yok.',
                404 => 'Discord sunucusu, üyesi veya rolü bulunamadı.',
                429 => 'Discord API hız sınırı uyguladı; biraz sonra tekrar dene.',
                default => 'Discord isteği başarısız oldu (HTTP ' . $status . ').',
            };
            throw new DiscordApiException($status, $message);
        }
        if ($payload === '') {
            return [];
        }
        try {
            $decoded = json_decode($payload, true, 24, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new DiscordApiException(502, 'Discord geçersiz JSON yanıtı verdi.');
        }
        if (!is_array($decoded)) {
            throw new DiscordApiException(502, 'Discord yanıt biçimi geçersiz.');
        }
        return $decoded;
    }

    private function snowflake(string $value): void
    {
        if (preg_match('/^[0-9]{17,20}$/D', $value) !== 1) {
            throw new DiscordApiException(400, 'Discord sunucu/kullanıcı/rol kimliği geçersiz.');
        }
    }
}
