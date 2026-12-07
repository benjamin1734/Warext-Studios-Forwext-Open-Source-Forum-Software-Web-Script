<?php

declare(strict_types=1);

namespace Forwext\App\Web\Auth;

use Forwext\Core\Http\Middleware\RequestHandlerInterface;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;

final readonly class DuoMfaCallbackHandler implements RequestHandlerInterface
{
    public function __construct(private LoginHandler $login)
    {
    }

    public function handle(Request $request): Response
    {
        return $this->login->completeDuoCallback($request);
    }
}
