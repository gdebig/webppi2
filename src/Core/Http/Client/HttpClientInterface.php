<?php

declare(strict_types=1);

namespace Core\Http\Client;

interface HttpClientInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function get(string $url, array $headers = [], int $timeoutSeconds = 5): HttpResponse;

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function postForm(string $url, array $data, array $headers = [], int $timeoutSeconds = 5): HttpResponse;

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public function postJson(string $url, array $payload, array $headers = [], int $timeoutSeconds = 10): HttpResponse;
}
