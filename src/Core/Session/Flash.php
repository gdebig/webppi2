<?php

declare(strict_types=1);

namespace Core\Session;

final class Flash
{
    private const KEY_MESSAGES = '_flash_messages';
    private const KEY_ERRORS = '_flash_errors';
    private const KEY_OLD = '_flash_old';

    public function __construct(
        private readonly SessionManager $session,
    ) {
    }

    public function set(string $type, string $message): void
    {
        $messages = $this->session->get(self::KEY_MESSAGES, []);
        if (!is_array($messages)) {
            $messages = [];
        }
        $messages[$type] = $message;
        $this->session->set(self::KEY_MESSAGES, $messages);
    }

    public function success(string $message): void
    {
        $this->set('success', $message);
    }

    public function error(string $message): void
    {
        $this->set('danger', $message);
    }

    public function warning(string $message): void
    {
        $this->set('warning', $message);
    }

    public function info(string $message): void
    {
        $this->set('info', $message);
    }

    /**
     * @return array<string, string>
     */
    public function pullMessages(): array
    {
        $messages = $this->session->get(self::KEY_MESSAGES, []);
        $this->session->remove(self::KEY_MESSAGES);

        if (!is_array($messages)) {
            return [];
        }

        $result = [];
        foreach ($messages as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $result[$k] = $v;
            }
        }

        return $result;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    public function setErrors(array $errors): void
    {
        $this->session->set(self::KEY_ERRORS, $errors);
    }

    /**
     * @return array<string, list<string>>
     */
    public function pullErrors(): array
    {
        $errors = $this->session->get(self::KEY_ERRORS, []);
        $this->session->remove(self::KEY_ERRORS);

        /** @var array<string, list<string>> $errors */
        return is_array($errors) ? $errors : [];
    }

    /**
     * Menyimpan input lama (kecuali password dan token).
     *
     * @param array<string, mixed> $input
     */
    public function setOldInput(array $input): void
    {
        $filtered = [];
        foreach ($input as $key => $value) {
            $lower = strtolower($key);
            if (
                str_contains($lower, 'password')
                || str_contains($lower, 'token')
                || str_contains($lower, 'secret')
                || $lower === '_method'
            ) {
                continue;
            }
            $filtered[$key] = $value;
        }
        $this->session->set(self::KEY_OLD, $filtered);
    }

    /**
     * @return array<string, mixed>
     */
    public function pullOldInput(): array
    {
        $old = $this->session->get(self::KEY_OLD, []);
        $this->session->remove(self::KEY_OLD);

        /** @var array<string, mixed> $old */
        return is_array($old) ? $old : [];
    }
}
