<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Database\Connection;
use Core\Support\Clock;

final class RateLimiter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Clock $clock,
    ) {
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        $now = $this->clock->timestamp();
        $row = $this->connection->fetchOne(
            'SELECT attempts, reset_at, locked_until FROM rate_limits WHERE rate_key = ?',
            [$this->hashKey($key)]
        );

        if ($row === null) {
            return false;
        }

        $lockedUntil = is_int($row['locked_until'] ?? null) ? $row['locked_until'] : null;
        if ($lockedUntil !== null && $lockedUntil > $now) {
            return true;
        }

        $resetAt = (int) ($row['reset_at'] ?? 0);
        if ($resetAt <= $now) {
            return false;
        }

        return (int) ($row['attempts'] ?? 0) >= $maxAttempts;
    }

    /**
     * Pembaruan atomik lewat INSERT ... ON DUPLICATE KEY UPDATE (SECURITY.md 9a).
     */
    public function hit(string $key, int $decaySeconds, int $maxAttempts = 5, int $lockoutSeconds = 0): int
    {
        $hashed = $this->hashKey($key);
        $now = $this->clock->timestamp();
        $newReset = $now + $decaySeconds;

        $this->connection->execute(
            'INSERT INTO rate_limits (rate_key, attempts, reset_at, locked_until)
             VALUES (?, 1, ?, NULL)
             ON DUPLICATE KEY UPDATE
               attempts = IF(reset_at <= ?, 1, attempts + 1),
               reset_at = IF(reset_at <= ?, ?, reset_at),
               locked_until = IF(reset_at <= ?, NULL, locked_until)',
            [$hashed, $newReset, $now, $now, $newReset, $now]
        );

        $row = $this->connection->fetchOne(
            'SELECT attempts FROM rate_limits WHERE rate_key = ?',
            [$hashed]
        );
        $attempts = (int) ($row['attempts'] ?? 1);

        if ($lockoutSeconds > 0 && $attempts >= $maxAttempts) {
            $this->connection->execute(
                'UPDATE rate_limits SET locked_until = ? WHERE rate_key = ?',
                [$now + $lockoutSeconds, $hashed]
            );
        }

        return $attempts;
    }

    public function attempts(string $key): int
    {
        $now = $this->clock->timestamp();
        $row = $this->connection->fetchOne(
            'SELECT attempts, reset_at FROM rate_limits WHERE rate_key = ?',
            [$this->hashKey($key)]
        );
        if ($row === null || (int) ($row['reset_at'] ?? 0) <= $now) {
            return 0;
        }

        return (int) ($row['attempts'] ?? 0);
    }

    public function availableIn(string $key): int
    {
        $now = $this->clock->timestamp();
        $row = $this->connection->fetchOne(
            'SELECT reset_at, locked_until FROM rate_limits WHERE rate_key = ?',
            [$this->hashKey($key)]
        );
        if ($row === null) {
            return 0;
        }

        $lockedUntil = is_int($row['locked_until'] ?? null) ? $row['locked_until'] : 0;
        $resetAt = (int) ($row['reset_at'] ?? 0);

        return max(0, max($lockedUntil, $resetAt) - $now);
    }

    public function clear(string $key): void
    {
        $this->connection->execute(
            'DELETE FROM rate_limits WHERE rate_key = ?',
            [$this->hashKey($key)]
        );
    }

    private function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }
}
