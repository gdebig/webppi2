<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Session\SessionManager;
use Core\Support\Str;

final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(
        private readonly SessionManager $session,
    ) {
    }

    public function token(): string
    {
        $existing = $this->session->get(self::SESSION_KEY);
        if (is_string($existing) && strlen($existing) >= 64) {
            return $existing;
        }

        return $this->rotate();
    }

    public function rotate(): string
    {
        $token = Str::randomHex(32);
        $this->session->set(self::SESSION_KEY, $token);

        return $token;
    }

    public function verify(?string $submittedToken): bool
    {
        if ($submittedToken === null || $submittedToken === '') {
            return false;
        }

        $expected = $this->session->get(self::SESSION_KEY);
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submittedToken);
    }
}
