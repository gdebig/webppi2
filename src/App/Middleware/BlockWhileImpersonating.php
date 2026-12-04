<?php

declare(strict_types=1);

namespace App\Middleware;

use Core\Auth\Auth;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class BlockWhileImpersonating implements MiddlewareInterface
{
    public function __construct(
        private readonly Auth $auth,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->auth->isImpersonating()) {
            throw new HttpException(403, 'Aksi ini tidak tersedia saat masuk sebagai pengguna lain.');
        }

        return $next($request);
    }
}
