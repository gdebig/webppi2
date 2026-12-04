<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Http\HttpException;
use RuntimeException;

final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var list<array{prefix: string, middleware: list<string>, public: bool}> */
    private array $groupStack = [];

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function get(string $pattern, array|callable $handler): Route
    {
        return $this->addRoute('GET', $pattern, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function post(string $pattern, array|callable $handler): Route
    {
        return $this->addRoute('POST', $pattern, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function put(string $pattern, array|callable $handler): Route
    {
        return $this->addRoute('PUT', $pattern, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function patch(string $pattern, array|callable $handler): Route
    {
        return $this->addRoute('PATCH', $pattern, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function delete(string $pattern, array|callable $handler): Route
    {
        return $this->addRoute('DELETE', $pattern, $handler);
    }

    /**
     * @param array{prefix?: string, middleware?: list<string>, public?: bool} $attributes
     * @param callable(Router): void $callback
     */
    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix' => $attributes['prefix'] ?? '',
            'middleware' => $attributes['middleware'] ?? [],
            'public' => $attributes['public'] ?? false,
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    private function addRoute(string $method, string $pattern, array|callable $handler): Route
    {
        $prefix = '';
        $middlewares = [];
        $isPublic = false;

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $prefix .= '/' . trim($group['prefix'], '/');
            }
            foreach ($group['middleware'] as $m) {
                $middlewares[] = $m;
            }
            if ($group['public']) {
                $isPublic = true;
            }
        }

        $fullPattern = $prefix . '/' . ltrim($pattern, '/');
        $fullPattern = '/' . trim($fullPattern, '/');

        $route = new Route($method, $fullPattern, $handler, $middlewares, $isPublic);
        $this->routes[] = $route;

        return $route;
    }

    /**
     * @return array{route: Route, params: array<string, string>}
     */
    public function match(string $method, string $path): array
    {
        $upperMethod = strtoupper($method);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            $params = $route->matchPath($path);
            if ($params === null) {
                continue;
            }

            if ($route->getMethod() === $upperMethod || ($upperMethod === 'HEAD' && $route->getMethod() === 'GET')) {
                return ['route' => $route, 'params' => $params];
            }

            $allowedMethods[] = $route->getMethod();
        }

        if ($allowedMethods !== []) {
            $allowed = implode(', ', array_unique($allowedMethods));
            throw new HttpException(405, 'Metode tidak diizinkan.', ['Allow' => $allowed]);
        }

        throw new HttpException(404, 'Halaman tidak ditemukan.');
    }

    /**
     * Memastikan semua route di luar grup publik memiliki middleware Authenticate (ARCHITECTURE.md 7).
     */
    public function assertProtectedRoutes(): void
    {
        foreach ($this->routes as $route) {
            if ($route->isPublic()) {
                continue;
            }

            $hasAuth = false;
            foreach ($route->getMiddlewares() as $mw) {
                if ($mw === 'auth' || str_ends_with($mw, 'Authenticate')) {
                    $hasAuth = true;
                    break;
                }
            }

            if (!$hasAuth) {
                throw new RuntimeException(
                    sprintf('Route non-publik %s %s wajib memiliki middleware Authenticate.', $route->getMethod(), $route->getPattern())
                );
            }
        }
    }

    /**
     * @return list<Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * @param array<string, scalar> $params
     */
    public function url(string $name, array $params = []): string
    {
        foreach ($this->routes as $route) {
            if ($route->getName() !== $name) {
                continue;
            }

            $url = $route->getPattern();
            foreach ($params as $key => $value) {
                $url = (string) preg_replace('/\{' . preg_quote($key, '/') . '(?::[a-z]+)?\}/', urlencode((string) $value), $url);
            }

            return $url;
        }

        throw new RuntimeException('Nama route tidak ditemukan: ' . $name);
    }
}
