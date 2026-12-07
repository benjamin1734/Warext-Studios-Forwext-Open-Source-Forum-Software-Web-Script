<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\Mfa\Login;

use Forwext\Core\Auth\Credential\CredentialStore;
use Forwext\Core\Auth\Login\LoginHistoryRecorder;
use Forwext\Core\Auth\Login\LoginOutcome;
use Forwext\Core\Auth\Login\LoginResult;
use Forwext\Core\Auth\Mfa\Challenge\MfaChallengeGrant;
use Forwext\Core\Auth\Mfa\Challenge\MfaChallengePurpose;
use Forwext\Core\Auth\Mfa\Challenge\MfaChallengeStore;
use Forwext\Core\Auth\Mfa\MfaException;
use Forwext\Core\Auth\Mfa\MfaFactorAvailability;
use Forwext\Core\Auth\Mfa\MfaMethod;
use Forwext\Core\Auth\Mfa\Passkey\DatabasePasskeyService;
use Forwext\Core\Auth\Mfa\Passkey\PasskeyCeremony;
use Forwext\Core\Auth\Mfa\Recovery\RecoveryCodeService;
use Forwext\Core\Auth\Mfa\Totp\DatabaseTotpService;
use Forwext\Core\Auth\Mfa\Email\DatabaseMfaEmailCodeService;
use Forwext\Core\Auth\Mfa\Duo\DuoUniversalPromptClient;
use Forwext\Core\Domain\User\UserRepository;
use Forwext\Core\Auth\Mfa\TrustedDevice\TrustedDeviceService;
use Forwext\Core\Auth\Remember\RememberTokenService;
use Forwext\Core\Auth\Session\AuthSessionManager;
use Forwext\Core\Infrastructure\Clock;
use Forwext\Core\Infrastructure\SystemClock;

final readonly class MfaLoginCompletionService
{
    public function __construct(
        private MfaChallengeStore $challenges,
        private CredentialStore $credentials,
        private DatabaseTotpService $totp,
        private RecoveryCodeService $recovery,
        private DatabasePasskeyService $passkeys,
        private AuthSessionManager $sessions,
        private RememberTokenService $rememberTokens,
        private TrustedDeviceService $trustedDevices,
        private LoginHistoryRecorder $history,
        private Clock $clock = new SystemClock(),
        private ?MfaFactorAvailability $availability = null,
        private ?DatabaseMfaEmailCodeService $emailCodes = null,
        private ?DuoUniversalPromptClient $duo = null,
        private ?UserRepository $users = null,
    ) {
    }

    public function completeCode(string $challengeToken, MfaMethod $method, string $code, bool $trustDevice = false): MfaLoginCompletionResult
    {
        $grant = $this->requireLoginGrant($challengeToken);
        $verified = match ($method) {
            MfaMethod::Totp => $this->totp->verify($grant->userId, $code),
            MfaMethod::RecoveryCode => $this->recovery->consume($grant->userId, $code),
            MfaMethod::EmailCode => $this->emailCodes?->verify($grant->userId,$challengeToken,$code) ?? false,
            MfaMethod::Passkey => false,
            MfaMethod::Duo => false,
        };
        if (!$verified) {
            if ($method === MfaMethod::EmailCode) {
                throw new MfaException('Email MFA code is invalid or expired.');
            }
            $this->rejectChallenge($challengeToken, 'Multi-factor verification failed.');
        }
        return $this->finalize($challengeToken, $grant, $trustDevice);
    }

    public function beginPasskey(string $challengeToken): PasskeyCeremony
    {
        return $this->passkeys->beginAuthentication($this->requireLoginGrant($challengeToken)->userId);
    }

    public function completeEnrollment(string $challengeToken): MfaLoginCompletionResult
    {
        $grant = $this->requireLoginGrant($challengeToken);
        if ($this->availability === null || $this->availability->methods($grant->userId) === []) {
            throw new MfaException('MFA enrollment must be verified before login can be completed.');
        }
        return $this->finalize($challengeToken, $grant, false);
    }

    public function completePasskey(string $challengeToken, string $ceremonyToken, string $responseJson, bool $trustDevice = false): MfaLoginCompletionResult
    {
        $grant = $this->requireLoginGrant($challengeToken);
        try {
            $verified = $this->passkeys->completeAuthentication($grant->userId, $ceremonyToken, $responseJson);
        } catch (MfaException $exception) {
            $this->challenges->consume($challengeToken);
            throw $exception;
        }
        if (!$verified) {
            $this->rejectChallenge($challengeToken, 'Passkey verification failed.');
        }
        return $this->finalize($challengeToken, $grant, $trustDevice);
    }

    public function beginDuo(string $challengeToken, string $state): string
    {
        $grant = $this->requireLoginGrant($challengeToken);
        if ($this->duo === null || $this->users === null || $this->availability === null
            || !in_array(MfaMethod::Duo, $this->availability->loginMethods($grant->userId), true)
        ) {
            throw new MfaException('Duo MFA is not configured for this account.');
        }
        $user = $this->users->find($grant->userId);
        if ($user === null) {
            $this->rejectChallenge($challengeToken, 'Duo MFA account could not be resolved.');
        }
        try {
            return $this->duo->authorizationUrl($user->username()->display(), $state);
        } catch (\Throwable $exception) {
            throw new MfaException('Duo MFA could not be started.', 0, $exception);
        }
    }

    public function completeDuo(string $challengeToken, string $state, string $code): MfaLoginCompletionResult
    {
        $grant = $this->requireLoginGrant($challengeToken);
        if ($this->duo === null || $this->users === null || $this->availability === null
            || !in_array(MfaMethod::Duo, $this->availability->loginMethods($grant->userId), true)
            || $state === ''
        ) {
            $this->rejectChallenge($challengeToken, 'Duo MFA state validation failed.');
        }
        $user = $this->users->find($grant->userId);
        if ($user === null) {
            $this->rejectChallenge($challengeToken, 'Duo MFA account could not be resolved.');
        }
        try {
            $verified = $this->duo->verifyCallback($code, $state, $user->username()->display());
        } catch (\Throwable $exception) {
            $this->challenges->consume($challengeToken);
            throw new MfaException('Duo MFA response could not be verified.', 0, $exception);
        }
        if (!$verified) {
            $this->rejectChallenge($challengeToken, 'Duo MFA verification failed.');
        }
        return $this->finalize($challengeToken, $grant, false);
    }

    private function finalize(string $challengeToken, MfaChallengeGrant $grant, bool $trustDevice): MfaLoginCompletionResult
    {
        $credential = $this->credentials->find($grant->userId);
        if ($credential === null || $credential->version !== $grant->credentialVersion) {
            throw new MfaException('MFA challenge credential version is stale.');
        }
        $consumed = $this->challenges->consume($challengeToken);
        if ($consumed === null || $consumed->userId->value() !== $grant->userId->value()) {
            throw new MfaException('MFA challenge was already consumed.');
        }
        $sessionId = $this->sessions->create($grant->userId, $grant->deviceId, $grant->credentialVersion);
        try {
            $remember = $grant->rememberRequested
                ? $this->rememberTokens->issue($grant->userId, $grant->deviceId, $grant->credentialVersion, $this->clock->now())
                : null;
            $trusted = $trustDevice
                ? $this->trustedDevices->issue($grant->userId, $grant->deviceId, $grant->credentialVersion)->token
                : null;
            $this->history->record(
                $grant->userId, $grant->identityFingerprint, $grant->ipFingerprint, $grant->deviceFingerprint,
                LoginOutcome::Success, $this->clock->now(),
            );
        } catch (\Throwable $exception) {
            $this->sessions->revoke($sessionId);
            throw $exception;
        }
        return new MfaLoginCompletionResult(
            new LoginResult($grant->userId, $sessionId, $grant->deviceId, $remember),
            $trusted,
        );
    }

    private function rejectChallenge(string $challengeToken, string $message): never
    {
        $this->challenges->consume($challengeToken);
        throw new MfaException($message);
    }

    private function requireLoginGrant(string $token): MfaChallengeGrant
    {
        $grant = $this->challenges->inspect($token);
        if ($grant === null || $grant->purpose !== MfaChallengePurpose::Login) {
            throw new MfaException('MFA login challenge is invalid or expired.');
        }
        return $grant;
    }
}
