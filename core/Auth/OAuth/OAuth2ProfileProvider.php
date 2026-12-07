<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\OAuth;

use SensitiveParameter;

/** OAuth 2 authorization-code providers whose account profile is returned as JSON. */
final readonly class OAuth2ProfileProvider implements OAuthProvider
{
    public function __construct(
        private string $providerId,
        private string $authorizationEndpoint,
        private string $tokenEndpoint,
        private string $profileEndpoint,
        private string $scope,
    ) {
        if (!in_array($providerId, ['github', 'microsoft', 'twitch'], true)) {
            throw new OAuthException('OAuth profile provider is unsupported.');
        }
    }

    public function id(): string { return $this->providerId; }

    public function authorizationUrl(OAuthProviderConfig $config, string $redirectUri, string $state, string $codeChallenge): string
    {
        $config->assertUsable($redirectUri);
        return $this->authorizationEndpoint . '?' . http_build_query([
            'client_id' => $config->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $this->scope,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function resolveIdentity(OAuthProviderConfig $config, #[SensitiveParameter] string $clientSecret, string $redirectUri, string $code, #[SensitiveParameter] string $codeVerifier, OAuthHttpClient $http): OAuthIdentity
    {
        $config->assertUsable($redirectUri);
        $token = $http->postForm($this->tokenEndpoint, [
            'client_id' => $config->clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new OAuthException(ucfirst($this->providerId) . ' token response did not contain an access token.');
        }

        $profile = $http->getBearerJson($this->profileEndpoint, $accessToken);
        if ($this->providerId === 'twitch') {
            $profile = is_array($profile['data'] ?? null) ? ($profile['data'][0] ?? []) : [];
        }
        $subject = match ($this->providerId) {
            'github' => isset($profile['id']) ? (string) $profile['id'] : null,
            'microsoft' => $profile['id'] ?? null,
            'twitch' => $profile['id'] ?? null,
        };
        if (!is_string($subject) || $subject === '') {
            throw new OAuthException(ucfirst($this->providerId) . ' profile did not contain a stable subject identifier.');
        }

        $email = match ($this->providerId) {
            'github' => is_string($profile['email'] ?? null) ? $profile['email'] : null,
            'microsoft' => is_string($profile['mail'] ?? null) ? $profile['mail'] : (is_string($profile['userPrincipalName'] ?? null) ? $profile['userPrincipalName'] : null),
            'twitch' => is_string($profile['email'] ?? null) ? $profile['email'] : null,
        };
        $verified = false;
        if ($this->providerId === 'github' && $email === null) {
            $emails = $http->getBearerJson('https://api.github.com/user/emails', $accessToken);
            foreach ($emails as $candidate) {
                if (is_array($candidate) && ($candidate['primary'] ?? false) === true && ($candidate['verified'] ?? false) === true && is_string($candidate['email'] ?? null)) {
                    $email = $candidate['email'];
                    $verified = true;
                    break;
                }
            }
        } elseif ($this->providerId === 'github') {
            $verified = ($profile['email_verified'] ?? false) === true;
        } elseif ($this->providerId === 'twitch') {
            $verified = ($profile['email_verified'] ?? false) === true;
        }

        $name = match ($this->providerId) {
            'github' => is_string($profile['name'] ?? null) ? $profile['name'] : (is_string($profile['login'] ?? null) ? $profile['login'] : null),
            'microsoft' => is_string($profile['displayName'] ?? null) ? $profile['displayName'] : null,
            'twitch' => is_string($profile['display_name'] ?? null) ? $profile['display_name'] : (is_string($profile['login'] ?? null) ? $profile['login'] : null),
        };

        return new OAuthIdentity($this->providerId, $subject, $email, $verified, $name);
    }
}
