<?php

declare(strict_types=1);

namespace App\Middleware;

use Core\Auth\Auth;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class RequireRole implements MiddlewareInterface
{
    /** @var list<string> */
    private array $allowedRoles;

    /**
     * @param list<string> $allowedRoles
     */
    public function __construct(
        private readonly Auth $auth,
        array $allowedRoles,
    ) {
        $this->allowedRoles = $allowedRoles;
    }

    public function handle(Request $request, callable $next): Response
    {
        $activeRole = $this->auth->activeRole();
        if ($activeRole === null || !in_array($activeRole, $this->allowedRoles, true)) {
            throw new HttpException(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
