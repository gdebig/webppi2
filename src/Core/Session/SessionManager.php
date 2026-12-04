<?php

declare(strict_types=1);

namespace Core\Session;

use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Str;

final class SessionManager
{
    private bool $started = false;
    private string $sessionId = '';

    /** @var array<string, mixed> */
    private array $memoryStore = [];

    private int $regenerateCount = 0;
    private bool $expiredDueToIdle = false;

    public function __construct(
        private readonly ?Connection $connection = null,
        private readonly ?Clock $clock = null,
        private readonly string $cookieName = '__Host-webppi',
        private readonly bool $secureCookie = true,
        private readonly int $idleTimeoutSeconds = 1800,
        private readonly bool $arrayDriver = false,
    ) {
    }

    public function start(): void
    {
        if ($this->started) {
            $this->enforceIdleTimeout();

            return;
        }

        if ($this->arrayDriver || PHP_SAPI === 'cli') {
            $this->started = true;
            if ($this->sessionId === '') {
                $this->sessionId = Str::randomHex(16);
            }
            $this->enforceIdleTimeout();

            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            if ($this->connection !== null) {
                $handler = new DatabaseSessionHandler($this->connection);
                session_set_save_handler($handler, true);
            }

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_secure', $this->secureCookie ? '1' : '0');
            ini_set('session.cookie_samesite', 'Lax');
            ini_set('session.gc_maxlifetime', (string) $this->idleTimeoutSeconds);

            $effectiveCookie = $this->secureCookie ? $this->cookieName : str_replace('__Host-', '', $this->cookieName);
            session_name($effectiveCookie);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $this->secureCookie,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }

        $this->started = true;
        $this->sessionId = (string) session_id();
        $this->enforceIdleTimeout();
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function id(): string
    {
        return $this->sessionId;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();

        if ($this->useMemory()) {
            return $this->memoryStore[$key] ?? $default;
        }

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureStarted();

        if ($this->useMemory()) {
            $this->memoryStore[$key] = $value;

            return;
        }

        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();

        if ($this->useMemory()) {
            return array_key_exists($key, $this->memoryStore);
        }

        return array_key_exists($key, $_SESSION);
    }

    public function remove(string $key): void
    {
        $this->ensureStarted();

        if ($this->useMemory()) {
            unset($this->memoryStore[$key]);

            return;
        }

        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        $this->ensureStarted();
        $this->regenerateCount++;

        if ($this->useMemory()) {
            $this->sessionId = Str::randomHex(16);

            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $this->sessionId = (string) session_id();
        }
    }

    public function destroy(): void
    {
        $this->ensureStarted();

        if ($this->useMemory()) {
            $this->memoryStore = [];
            $this->sessionId = Str::randomHex(16);

            return;
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie((string) session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $this->started = false;
        $this->sessionId = '';
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $this->ensureStarted();

        return $this->useMemory() ? $this->memoryStore : $_SESSION;
    }

    public function regenerateCount(): int
    {
        return $this->regenerateCount;
    }

    public function idleTimeoutSeconds(): int
    {
        return $this->idleTimeoutSeconds;
    }

    public function consumeIdleExpiredFlag(): bool
    {
        $expired = $this->expiredDueToIdle;
        $this->expiredDueToIdle = false;

        return $expired;
    }

    private function enforceIdleTimeout(): void
    {
        $now = $this->clock !== null ? $this->clock->timestamp() : time();
        $last = $this->get('_last_activity');
        if (is_int($last) && ($now - $last) >= $this->idleTimeoutSeconds) {
            $hadAuth = $this->get('_auth_user_id') !== null;
            $this->destroy();
            $this->expiredDueToIdle = $hadAuth;

            if ($this->useMemory()) {
                $this->started = true;
                if ($this->sessionId === '') {
                    $this->sessionId = Str::randomHex(16);
                }
            } else {
                if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                    session_start();
                }
                $this->started = true;
                $this->sessionId = (string) session_id();
            }
        }
        $this->set('_last_activity', $now);
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }

    private function useMemory(): bool
    {
        return $this->arrayDriver || PHP_SAPI === 'cli';
    }
}
