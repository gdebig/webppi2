<?php

declare(strict_types=1);

namespace Core\Queue;

interface JobInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function handle(array $payload): void;
}
