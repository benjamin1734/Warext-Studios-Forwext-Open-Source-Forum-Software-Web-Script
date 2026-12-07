<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\OAuth;

final class OAuthProviderRegistryFactory
{
    /** @param array<string, mixed> $oauthConfig */
    public static function fromConfig(array $oauthConfig): OAuthProviderRegistry
    {
        $providerConfig = $oauthConfig['providers'] ?? [];
        if (!is_array($providerConfig)) {
            throw new OAuthException('OAuth provider configuration must be an array.');
        }

        $providers = [new GoogleOAuthProvider(), new DiscordOAuthProvider()];
        $configs = [
            self::provider('google', $providerConfig['google'] ?? []),
            self::provider('discord', $providerConfig['discord'] ?? []),
        ];
        foreach ([
            'github' => ['https://github.com/login/oauth/authorize', 'https://github.com/login/oauth/access_token', 'https://api.github.com/user', 'read:user user:email'],
            'microsoft' => ['https://login.microsoftonline.com/common/oauth2/v2.0/authorize', 'https://login.microsoftonline.com/common/oauth2/v2.0/token', 'https://graph.microsoft.com/v1.0/me', 'openid profile email User.Read'],
            'twitch' => ['https://id.twitch.tv/oauth2/authorize', 'https://id.twitch.tv/oauth2/token', 'https://api.twitch.tv/helix/users', 'user:read:email'],
        ] as $id => [$authorizationEndpoint, $tokenEndpoint, $profileEndpoint, $scope]) {
            $providers[] = new OAuth2ProfileProvider($id, $authorizationEndpoint, $tokenEndpoint, $profileEndpoint, $scope);
            $configs[] = self::provider($id, $providerConfig[$id] ?? []);
        }

        return new OAuthProviderRegistry($providers, $configs);
    }

    /** @param mixed $raw */
    private static function provider(string $id, mixed $raw): OAuthProviderConfig
    {
        if (!is_array($raw)) {
            throw new OAuthException(sprintf('OAuth provider "%s" configuration must be an array.', $id));
        }
        $redirectUris = $raw['redirect_uris'] ?? [];
        if (!is_array($redirectUris) || array_filter($redirectUris, 'is_string') !== $redirectUris) {
            throw new OAuthException(sprintf('OAuth provider "%s" redirect URIs are invalid.', $id));
        }
        return new OAuthProviderConfig(
            $id,
            ($raw['enabled'] ?? false) === true,
            is_string($raw['client_id'] ?? null) ? $raw['client_id'] : '',
            is_string($raw['client_secret_name'] ?? null)
                ? $raw['client_secret_name']
                : 'oauth.' . $id . '.client_secret',
            array_values($redirectUris),
        );
    }
}
