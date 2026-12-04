<?php

declare(strict_types=1);

namespace Core\Http;

final class Request
{
    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, UploadedFile> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $headers = [],
        private readonly array $cookies = [],
        private readonly array $files = [],
        private readonly array $server = [],
        private readonly string $rawBody = '',
    ) {
    }

    public static function capture(): self
    {
        $server = $_SERVER;
        $rawMethod = strtoupper(is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET');
        $uri = is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '/';
        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/';

        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = $value;
            }
        }

        $rawBody = file_get_contents('php://input');
        $rawBody = is_string($rawBody) ? $rawBody : '';

        $post = $_POST;
        $contentType = $headers['content-type'] ?? '';
        if ($rawBody !== '' && str_contains(strtolower($contentType), 'application/json')) {
            try {
                $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $post = $decoded;
                }
            } catch (\JsonException) {
                $post = [];
            }
        }

        $method = self::resolveMethod($rawMethod, $post);

        $files = [];
        foreach ($_FILES as $field => $info) {
            if (!is_array($info) || !isset($info['tmp_name'])) {
                continue;
            }
            if (is_string($info['tmp_name'])) {
                $files[(string) $field] = new UploadedFile(
                    $info['tmp_name'],
                    is_string($info['name'] ?? null) ? $info['name'] : '',
                    is_int($info['size'] ?? null) ? $info['size'] : 0,
                    is_int($info['error'] ?? null) ? $info['error'] : UPLOAD_ERR_NO_FILE,
                    false
                );
            }
        }

        $cookies = [];
        foreach ($_COOKIE as $k => $v) {
            if (is_string($v)) {
                $cookies[(string) $k] = $v;
            }
        }

        return new self(
            $method,
            self::normalizePath($path),
            $_GET,
            $post,
            $headers,
            $cookies,
            $files,
            $server,
            $rawBody
        );
    }

    /**
     * Membuat Request untuk pengujian tanpa menyentuh superglobal.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, UploadedFile> $files
     * @param array<string, mixed> $server
     */
    public static function create(
        string $method,
        string $uri,
        array $query = [],
        array $post = [],
        array $headers = [],
        array $cookies = [],
        array $files = [],
        array $server = [],
        string $rawBody = '',
    ): self {
        $parsedPath = parse_url($uri, PHP_URL_PATH);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : '/';

        $parsedQuery = parse_url($uri, PHP_URL_QUERY);
        if (is_string($parsedQuery) && $parsedQuery !== '') {
            $fromUri = [];
            parse_str($parsedQuery, $fromUri);
            $stringKeyed = [];
            foreach ($fromUri as $k => $v) {
                $stringKeyed[(string) $k] = $v;
            }
            $query = array_merge($stringKeyed, $query);
        }

        $normalizedHeaders = [];
        foreach ($headers as $k => $v) {
            $normalizedHeaders[strtolower($k)] = $v;
        }

        $resolvedMethod = self::resolveMethod(strtoupper($method), $post);

        return new self(
            $resolvedMethod,
            self::normalizePath($path),
            $query,
            $post,
            $normalizedHeaders,
            $cookies,
            $files,
            array_merge(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit'], $server),
            $rawBody
        );
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function resolveMethod(string $rawMethod, array $post): string
    {
        if ($rawMethod === 'POST' && isset($post['_method']) && is_string($post['_method'])) {
            $override = strtoupper(trim($post['_method']));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }

        return $rawMethod;
    }

    private static function normalizePath(string $path): string
    {
        $trimmed = '/' . ltrim($path, '/');
        if ($trimmed !== '/' && str_ends_with($trimmed, '/')) {
            $trimmed = rtrim($trimmed, '/');
        }

        return $trimmed;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }

        return $this->query[$key] ?? $default;
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $all = array_merge($this->query, $this->post);
        if ($key === null) {
            return $all;
        }

        return $all[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function post(): array
    {
        return $this->post;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->post);
    }

    public function file(string $key): ?UploadedFile
    {
        return $this->files[$key] ?? null;
    }

    /**
     * @return array<string, UploadedFile>
     */
    public function files(): array
    {
        return $this->files;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function cookie(string $name, ?string $default = null): ?string
    {
        return $this->cookies[$name] ?? $default;
    }

    public function ip(): string
    {
        $remote = $this->server['REMOTE_ADDR'] ?? '127.0.0.1';

        return is_string($remote) && $remote !== '' ? $remote : '127.0.0.1';
    }

    public function userAgent(): string
    {
        $ua = $this->header('user-agent') ?? (is_string($this->server['HTTP_USER_AGENT'] ?? null) ? $this->server['HTTP_USER_AGENT'] : '');

        return mb_substr($ua, 0, 255);
    }

    public function expectsJson(): bool
    {
        $accept = strtolower($this->header('accept') ?? '');
        $xrw = strtolower($this->header('x-requested-with') ?? '');

        return str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest';
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';
        if (is_string($https) && strtolower($https) !== 'off' && $https !== '') {
            return true;
        }

        return strtolower($this->header('x-forwarded-proto') ?? '') === 'https';
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function fullUrlPath(): string
    {
        if ($this->query === []) {
            return $this->path;
        }

        return $this->path . '?' . http_build_query($this->query);
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
