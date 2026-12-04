<?php

declare(strict_types=1);

namespace App\Middleware;

use Core\Auth\Auth;
use Core\Http\HttpException;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class Authenticate implements MiddlewareInterface
{
    public function __construct(
        private readonly Auth $auth,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$this->auth->check()) {
            if ($request->expectsJson()) {
                throw new HttpException(401, 'Silakan masuk terlebih dahulu.');
            }

            return new RedirectResponse('/login');
        }

        $user = $this->auth->user();
        if (
            $user !== null
            && (int) ($user['must_change_password'] ?? 0) === 1
            && !$this->auth->isImpersonating()
            && !in_array($request->path(), ['/account/password', '/logout'], true)
        ) {
            return new RedirectResponse('/account/password');
        }

        return $next($request);
    }
}
