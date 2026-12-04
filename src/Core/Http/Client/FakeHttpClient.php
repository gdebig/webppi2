<?php

declare(strict_types=1);

namespace Core\Http\Client;

final class FakeHttpClient implements HttpClientInterface
{
    /** @var array<string, HttpResponse> */
    private array $responses = [];

    /** @var list<array{method: string, url: string, payload: mixed, headers: array<string, string>}> */
    private array $recorded = [];

    private ?HttpResponse $defaultResponse = null;

    public function fake(string $urlPattern, HttpResponse $response): void
    {
        $this->responses[$urlPattern] = $response;
    }

    public function setDefaultResponse(HttpResponse $response): void
    {
        $this->defaultResponse = $response;
    }

    public function get(string $url, array $headers = [], int $timeoutSeconds = 5): HttpResponse
    {
        $this->recorded[] = ['method' => 'GET', 'url' => $url, 'payload' => null, 'headers' => $headers];

        return $this->match($url);
    }

    public function postForm(string $url, array $data, array $headers = [], int $timeoutSeconds = 5): HttpResponse
    {
        $this->recorded[] = ['method' => 'POST', 'url' => $url, 'payload' => $data, 'headers' => $headers];

        return $this->match($url);
    }

    public function postJson(string $url, array $payload, array $headers = [], int $timeoutSeconds = 10): HttpResponse
    {
        $this->recorded[] = ['method' => 'POST', 'url' => $url, 'payload' => $payload, 'headers' => $headers];

        return $this->match($url);
    }

    /**
     * @return list<array{method: string, url: string, payload: mixed, headers: array<string, string>}>
     */
    public function recorded(): array
    {
        return $this->recorded;
    }

    public function reset(): void
    {
        $this->responses = [];
        $this->recorded = [];
    }

    private function match(string $url): HttpResponse
    {
        foreach ($this->responses as $pattern => $response) {
            if ($pattern === $url || str_contains($url, $pattern)) {
                return $response;
            }
        }

        if ($this->defaultResponse !== null) {
            return $this->defaultResponse;
        }

        if (str_contains($url, 'challenges.cloudflare.com/turnstile')) {
            return new HttpResponse(200, '{"success":true}');
        }

        if (str_contains($url, 'api.pwnedpasswords.com/range/')) {
            return new HttpResponse(200, '');
        }

        return new HttpResponse(200, '{"ok":true}');
    }
}
