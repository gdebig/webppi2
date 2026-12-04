<?php

declare(strict_types=1);

namespace Core\Routing;

final class Route
{
    private ?string $name = null;

    /** @var list<string> */
    private array $middlewares;

    private string $regex;

    /** @var list<string> */
    private array $paramNames = [];

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     * @param list<string> $middlewares
     */
    public function __construct(
        private readonly string $method,
        private readonly string $pattern,
        private readonly mixed $handler,
        array $middlewares = [],
        private readonly bool $isPublic = false,
    ) {
        $this->middlewares = $middlewares;
        $this->regex = $this->compilePattern($pattern);
    }

    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @param string|list<string> $middleware
     */
    public function middleware(string|array $middleware): self
    {
        $items = is_array($middleware) ? $middleware : [$middleware];
        foreach ($items as $item) {
            $this->middlewares[] = $item;
        }

        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPattern(): string
    {
        return $this->pattern;
    }

    /**
     * @return array{0: class-string, 1: string}|callable
     */
    public function getHandler(): mixed
    {
        return $this->handler;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<string>
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    public function isPublic(): bool
    {
        return $this->isPublic;
    }

    /**
     * @return array<string, string>|null
     */
    public function matchPath(string $path): ?array
    {
        if (preg_match($this->regex, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($this->paramNames as $name) {
            $params[$name] = $matches[$name] ?? '';
        }

        return $params;
    }

    private function compilePattern(string $pattern): string
    {
        $normalized = '/' . ltrim($pattern, '/');
        if ($normalized !== '/' && str_ends_with($normalized, '/')) {
            $normalized = rtrim($normalized, '/');
        }

        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([a-z]+))?\}/',
            function (array $m): string {
                $name = $m[1];
                $type = $m[2] ?? 'segment';
                $this->paramNames[] = $name;

                $sub = match ($type) {
                    'int' => '[0-9]+',
                    'uuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
                    'slug' => '[a-zA-Z0-9_-]+',
                    'alpha' => '[a-zA-Z]+',
                    default => '[^/]+',
                };

                return '(?P<' . $name . '>' . $sub . ')';
            },
            $normalized
        );

        return '#^' . $regex . '$#';
    }
}
