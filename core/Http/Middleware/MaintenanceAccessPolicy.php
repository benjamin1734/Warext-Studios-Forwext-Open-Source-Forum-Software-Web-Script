<?php

declare(strict_types=1);

namespace Forwext\Core\Http\Middleware;

/** Keeps sign-in and mandatory MFA enrollment available while public traffic is paused. */
final class MaintenanceAccessPolicy
{
    public static function allows(string $routePath): bool
    {
        return $routePath === '/admin'
            || str_starts_with($routePath, '/admin/')
            || in_array($routePath, ['/login', '/logout', '/mfa/enroll', '/sw.js'], true)
            || str_starts_with($routePath, '/auth/');
    }
}
