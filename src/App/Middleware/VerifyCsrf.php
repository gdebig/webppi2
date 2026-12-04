<?php

declare(strict_types=1);

namespace App\Middleware;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;
use Core\Security\Csrf;

final class VerifyCsrf implements MiddlewareInterface
{
    public function __construct(
        private readonly Csrf $csrf,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $token = $request->header('x-csrf-token');
        if ($token === null || $token === '') {
            $postToken = $request->input('_token');
            $token = is_string($postToken) ? $postToken : null;
        }

        if (!$this->csrf->verify($token)) {
            throw new HttpException(419, 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.');
        }

        return $next($request);
    }
}
