<?php

declare(strict_types=1);

namespace Core\Http;

final class RedirectResponse extends Response
{
    public function __construct(string $location, int $status = 302)
    {
        $safe = self::sanitizeInternalPath($location);
        parent::__construct('', $status, ['Location' => $safe]);
    }

    /**
     * Mencegah open redirect: hanya mengizinkan path internal yang diawali satu '/'.
     */
    public static function sanitizeInternalPath(string $location): string
    {
        $trimmed = trim($location);
        if (
            $trimmed === ''
            || !str_starts_with($trimmed, '/')
            || str_starts_with($trimmed, '//')
            || str_contains($trimmed, "\r")
            || str_contains($trimmed, "\n")
            || preg_match('#^/[a-z][a-z0-9+.-]*:#i', $trimmed) === 1
        ) {
            return '/';
        }

        return $trimmed;
    }

    public function targetUrl(): string
    {
        return $this->header('Location') ?? '/';
    }
}
