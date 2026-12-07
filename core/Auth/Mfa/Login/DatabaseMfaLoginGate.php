<?php

declare(strict_types=1);

namespace Forwext\Core\Auth\Mfa\Login;

use Forwext\Core\Auth\Mfa\Challenge\MfaChallengePurpose;
use Forwext\Core\Auth\Mfa\Challenge\MfaChallengeStore;
use Forwext\Core\Auth\Mfa\MfaFactorAvailability;
use Forwext\Core\Auth\Mfa\Policy\DatabaseMfaPolicyResolver;
use Forwext\Core\Auth\Mfa\TrustedDevice\TrustedDeviceService;
use Forwext\Core\Auth\Mfa\Email\DatabaseMfaEmailCodeService;
use Forwext\Core\Auth\AuthenticationRejectedException;
use Forwext\Core\Domain\Entity\EntityId;

final readonly class DatabaseMfaLoginGate implements MfaLoginGate
{
    public function __construct(
        private DatabaseMfaPolicyResolver $policies,
        private MfaFactorAvailability $availability,
        private TrustedDeviceService $trustedDevices,
        private MfaChallengeStore $challenges,
        private ?DatabaseMfaEmailCodeService $emailCodes = null,
    ) {
    }

    public function enforce(
        EntityId $userId,
        string $deviceId,
        int $credentialVersion,
        bool $rememberRequested,
        ?string $trustedDeviceToken,
        string $identityFingerprint,
        string $ipFingerprint,
        string $deviceFingerprint,
    ): void {
        $policy = $this->policies->resolve($userId);
        if (!$policy->loginRequired) {
            return;
        }
        if (
            $policy->trustedDeviceMayBypassLogin
            && $trustedDeviceToken !== null
            && $this->trustedDevices->validate($userId, $deviceId, $credentialVersion, $trustedDeviceToken)
        ) {
            return;
        }

        $methods = $this->availability->loginMethods($userId);
        $challenge = $this->challenges->issue(
            $userId,
            $deviceId,
            $credentialVersion,
            MfaChallengePurpose::Login,
            rememberRequested: $rememberRequested,
            identityFingerprint: $identityFingerprint,
            ipFingerprint: $ipFingerprint,
            deviceFingerprint: $deviceFingerprint,
        );
        if (in_array(\Forwext\Core\Auth\Mfa\MfaMethod::EmailCode,$methods,true)
            && ($this->emailCodes === null || !$this->emailCodes->issue($userId,$challenge))
        ) {
            $methods = array_values(array_filter(
                $methods,
                static fn (\Forwext\Core\Auth\Mfa\MfaMethod $method): bool => $method !== \Forwext\Core\Auth\Mfa\MfaMethod::EmailCode,
            ));
            if ($methods === []) {
                $this->challenges->consume($challenge);
                throw new AuthenticationRejectedException();
            }
        }
        throw new SecondFactorRequiredException($challenge, $methods, $methods === []);
    }
}
