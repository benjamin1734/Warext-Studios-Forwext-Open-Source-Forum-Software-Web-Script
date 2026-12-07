<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\Mfa\Duo;

use Forwext\Core\Auth\Mfa\MfaException;
use Forwext\Core\Auth\OAuth\NativeOAuthHttpClient;
use Forwext\Core\Infrastructure\Clock;
use Forwext\Core\Infrastructure\SystemClock;
use SensitiveParameter;

/** OIDC-based Duo Universal Prompt client for the site's second-factor flow. */
final readonly class DuoUniversalPromptClient
{
    public function __construct(
        private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        private string $apiHost,
        private string $redirectUri,
        private NativeOAuthHttpClient $http = new NativeOAuthHttpClient(),
        private Clock $clock = new SystemClock(),
    ) {
        if ($clientId === '' || $clientSecret === ''
            || preg_match('/^(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/D', $apiHost) !== 1
            || strlen($apiHost) > 253
            || !str_starts_with($redirectUri, 'https://')
            || strlen($redirectUri) > 1024
        ) {
            throw new MfaException('Duo MFA configuration is invalid.');
        }
    }

    public function authorizationUrl(string $username, string $state): string
    {
        if ($username === '' || strlen($username) > 255 || strlen($state) < 32 || strlen($state) > 1024) {
            throw new MfaException('Duo MFA request is invalid.');
        }
        $now = $this->clock->now()->getTimestamp();
        $health = $this->http->postForm($this->endpoint('/oauth/v1/health_check'), [
            'client_id' => $this->clientId,
            'client_assertion' => $this->assertion($this->endpoint('/oauth/v1/health_check'), $now),
        ]);
        if (($health['stat'] ?? null) !== 'OK') {
            throw new MfaException('Duo MFA service is unavailable or its credentials are invalid.');
        }

        $request = $this->jwt([
            'client_id' => $this->clientId,
            'iss' => $this->clientId,
            'aud' => 'https://' . $this->apiHost,
            'response_type' => 'code',
            'scope' => 'openid',
            'redirect_uri' => $this->redirectUri,
            'state' => $state,
            'nonce' => $state,
            'duo_uname' => $username,
            'prompt' => 'login',
            'exp' => $now + 300,
        ]);

        return $this->endpoint('/oauth/v1/authorize') . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'request' => $request,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'openid',
            'state' => $state,
            'nonce' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function verifyCallback(string $code, string $state, string $expectedUsername): bool
    {
        if ($code === '' || strlen($code) > 4096 || strlen($state) < 32 || strlen($state) > 1024
            || $expectedUsername === '' || strlen($expectedUsername) > 255
        ) {
            return false;
        }
        $tokenEndpoint = $this->endpoint('/oauth/v1/token');
        $response = $this->http->postForm($tokenEndpoint, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $this->assertion($tokenEndpoint, $this->clock->now()->getTimestamp()),
            'client_id' => $this->clientId,
        ]);
        $token = $response['id_token'] ?? null;
        if (!is_string($token)) {
            return false;
        }
        $claims = $this->verifiedClaims($token);
        $auth = $claims['auth_result'] ?? null;

        return ($claims['iss'] ?? null) === $tokenEndpoint
            && ($claims['aud'] ?? null) === $this->clientId
            && is_int($claims['exp'] ?? null) && $claims['exp'] > $this->clock->now()->getTimestamp()
            && is_int($claims['iat'] ?? null) && $claims['iat'] <= $this->clock->now()->getTimestamp() + 30
            && ($claims['nonce'] ?? null) === $state
            && ($claims['preferred_username'] ?? null) === $expectedUsername
            && ($claims['sub'] ?? null) === $expectedUsername
            && is_array($auth) && ($auth['result'] ?? null) === 'allow' && ($auth['status'] ?? null) === 'allow';
    }

    private function assertion(string $audience, int $now): string
    {
        return $this->jwt([
            'iss' => $this->clientId,
            'sub' => $this->clientId,
            'aud' => $audience,
            'exp' => $now + 300,
            'iat' => $now,
            'jti' => self::base64Url(random_bytes(24)),
        ]);
    }

    /** @param array<string, mixed> $claims */
    private function jwt(array $claims): string
    {
        $header = self::base64Url(json_encode(['typ' => 'JWT', 'alg' => 'HS512'], JSON_THROW_ON_ERROR));
        $payload = self::base64Url(json_encode($claims, JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $payload;
        return $unsigned . '.' . self::base64Url(hash_hmac('sha512', $unsigned, $this->clientSecret, true));
    }

    /** @return array<string, mixed> */
    private function verifiedClaims(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return [];
        }
        [$headerPart, $payloadPart, $signaturePart] = $parts;
        $headerJson = self::base64UrlDecode($headerPart);
        $payloadJson = self::base64UrlDecode($payloadPart);
        $signature = self::base64UrlDecode($signaturePart);
        if ($headerJson === null || $payloadJson === null || $signature === null) {
            return [];
        }
        try {
            $header = json_decode($headerJson, true, 16, JSON_THROW_ON_ERROR);
            $claims = json_decode($payloadJson, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($header) || ($header['typ'] ?? null) !== 'JWT' || ($header['alg'] ?? null) !== 'HS512'
            || !is_array($claims)
        ) {
            return [];
        }
        $expected = hash_hmac('sha512', $headerPart . '.' . $payloadPart, $this->clientSecret, true);
        return hash_equals($expected, $signature) ? $claims : [];
    }

    private function endpoint(string $path): string
    {
        return 'https://' . $this->apiHost . $path;
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        return is_string($decoded) ? $decoded : null;
    }
}
