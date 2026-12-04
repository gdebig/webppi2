<?php

declare(strict_types=1);

namespace App\Middleware;

use Core\Auth\Auth;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class SecurityHeaders implements MiddlewareInterface
{
    public function __construct(
        private readonly ?Auth $auth = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);

        $csp = "default-src 'self'; script-src 'self'; frame-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

        if ($response->header('Content-Security-Policy') === null) {
            $response = $response->withHeader('Content-Security-Policy', $csp);
        }

        $response = $response
            ->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($this->auth !== null && $this->auth->check() && $response->header('X-Robots-Tag') === null) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
