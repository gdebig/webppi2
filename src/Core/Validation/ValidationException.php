<?php

declare(strict_types=1);

namespace Core\Validation;

use RuntimeException;

final class ValidationException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed> $oldInput
     */
    public function __construct(
        private readonly array $errors,
        private readonly array $oldInput = [],
        string $message = 'Data yang dikirim tidak valid.',
    ) {
        parent::__construct($message, 422);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, mixed>
     */
    public function oldInput(): array
    {
        return $this->oldInput;
    }
}
