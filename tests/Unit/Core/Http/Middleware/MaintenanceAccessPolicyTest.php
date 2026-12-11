<?php

declare(strict_types=1);

namespace Forwext\Tests\Unit\Core\Http\Middleware;

use Forwext\Core\Http\Middleware\MaintenanceAccessPolicy;
use PHPUnit\Framework\TestCase;

final class MaintenanceAccessPolicyTest extends TestCase
{
    public function testSignInAndMandatoryMfaEnrollmentRemainAvailable(): void
    {
        foreach (['/admin', '/admin/health', '/login', '/logout', '/auth/google/callback', '/mfa/enroll'] as $path) {
            self::assertTrue(MaintenanceAccessPolicy::allows($path), $path);
        }
    }

    public function testPublicAndUnrelatedMfaRoutesRemainUnavailable(): void
    {
        foreach (['/', '/forums', '/mfa/challenge', '/mfa/enroll/extra'] as $path) {
            self::assertFalse(MaintenanceAccessPolicy::allows($path), $path);
        }
    }
}
