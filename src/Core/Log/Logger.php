<?php

declare(strict_types=1);

namespace Core\Log;

use Core\Support\Clock;

final class Logger
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        '_token',
        'secret',
        'api_key',
        'api_secret',
        'authorization',
        'cookie',
        'file_content',
    ];

    public function __construct(
        private readonly string $logDir,
        private readonly Clock $clock,
    ) {
        if (!is_dir($this->logDir)) {
            mkdir($this->logDir, 0750, true);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function write(string $level, string $message, array $context): void
    {
        $now = $this->clock->now();
        $file = $this->logDir . DIRECTORY_SEPARATOR . 'app-' . $now->format('Y-m-d') . '.log';
        $safeContext = $this->redact($context);

        $line = sprintf(
            "[%s] %s: %s %s\n",
            $now->format('Y-m-d H:i:s'),
            $level,
            $message,
            $safeContext !== [] ? json_encode($safeContext, JSON_UNESCAPED_UNICODE) : ''
        );

        file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Meredaksi kunci sensitif (SECURITY.md 9a).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function redact(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::REDACTED_KEYS as $needle) {
                if ($lower === $needle || str_contains($lower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $result[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                /** @var array<string, mixed> $value */
                $result[$key] = $this->redact($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
