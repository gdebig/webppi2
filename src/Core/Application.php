<?php

declare(strict_types=1);

namespace Core;

use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Log\Logger;
use Core\Middleware\MiddlewareInterface;
use Core\Middleware\Pipeline;
use Core\Routing\Router;
use Core\Session\Flash;
use Core\Validation\ValidationException;
use Core\View\View;
use RuntimeException;

final class Application
{
    /** @var array<string, callable(Application): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var list<string> */
    private array $globalMiddlewares = [];

    /** @var array<string, callable(Application, string): MiddlewareInterface> */
    private array $middlewareAliases = [];

    public function __construct(
        private readonly string $basePath,
        private readonly bool $debug = false,
    ) {
    }

    public function basePath(string $sub = ''): string
    {
        if ($sub === '') {
            return $this->basePath;
        }

        return $this->basePath . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $sub), DIRECTORY_SEPARATOR);
    }

    public function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * @param callable(Application): mixed $factory
     */
    public function singleton(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function setInstance(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function make(string $id): object
    {
        $resolved = $this->get($id);
        if (!is_object($resolved)) {
            throw new RuntimeException('Layanan ' . $id . ' bukan objek.');
        }

        /** @var T $resolved */
        return $resolved;
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (!isset($this->factories[$id])) {
            throw new RuntimeException('Layanan tidak terdaftar di container: ' . $id);
        }

        $this->instances[$id] = ($this->factories[$id])($this);

        return $this->instances[$id];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances) || isset($this->factories[$id]);
    }

    /**
     * @param list<string> $middlewares
     */
    public function setGlobalMiddlewares(array $middlewares): void
    {
        $this->globalMiddlewares = $middlewares;
    }

    /**
     * @param callable(Application, string): MiddlewareInterface $resolver
     */
    public function registerMiddlewareAlias(string $alias, callable $resolver): void
    {
        $this->middlewareAliases[$alias] = $resolver;
    }

    public function handle(Request $request): Response
    {
        try {
            $router = $this->make(Router::class);
            $router->assertProtectedRoutes();

            $globalStack = [];
            foreach ($this->globalMiddlewares as $spec) {
                $globalStack[] = $this->resolveMiddleware($spec);
            }

            return (new Pipeline())
                ->through($globalStack)
                ->process($request, function (Request $req) use ($router): Response {
                    $matched = $router->match($req->method(), $req->path());
                    $route = $matched['route'];
                    $params = $matched['params'];
                    $req->setAttribute('route_params', $params);
                    $req->setAttribute('route_name', $route->getName());

                    $routeStack = [];
                    foreach ($route->getMiddlewares() as $spec) {
                        $routeStack[] = $this->resolveMiddleware($spec);
                    }

                    return (new Pipeline())
                        ->through($routeStack)
                        ->process($req, function (Request $innerReq) use ($route, $params): Response {
                            $handler = $route->getHandler();
                            if (is_array($handler)) {
                                [$controllerClass, $method] = $handler;
                                $controller = is_string($controllerClass) ? $this->make($controllerClass) : $controllerClass;

                                /** @var Response $response */
                                $response = $controller->{$method}($innerReq, ...array_values($params));

                                return $response;
                            }

                            /** @var Response $response */
                            $response = $handler($innerReq, ...array_values($params));

                            return $response;
                        });
                });
        } catch (ValidationException $e) {
            return $this->handleValidationException($request, $e);
        } catch (HttpException $e) {
            return $this->handleHttpException($request, $e);
        } catch (\Throwable $e) {
            return $this->handleUnexpectedException($request, $e);
        }
    }

    public function run(): void
    {
        $request = Request::capture();
        $response = $this->handle($request);
        $response->send();
    }

    private function resolveMiddleware(string $spec): MiddlewareInterface
    {
        $parts = explode(':', $spec, 2);
        $alias = $parts[0];
        $param = $parts[1] ?? '';

        if (isset($this->middlewareAliases[$alias])) {
            return ($this->middlewareAliases[$alias])($this, $param);
        }

        if (class_exists($spec)) {
            $instance = $this->make($spec);
            if ($instance instanceof MiddlewareInterface) {
                return $instance;
            }
        }

        throw new RuntimeException('Middleware tidak dikenal: ' . $spec);
    }

    private function handleValidationException(Request $request, ValidationException $e): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }

        if ($this->has(Flash::class)) {
            $flash = $this->make(Flash::class);
            $flash->setErrors($e->errors());
            $flash->setOldInput($e->oldInput());
        }

        $referer = $request->header('referer') ?? '/';
        $refererPath = parse_url($referer, PHP_URL_PATH);
        $target = is_string($refererPath) && $refererPath !== '' ? $refererPath : '/';

        return new RedirectResponse($target);
    }

    private function handleHttpException(Request $request, HttpException $e): Response
    {
        $status = $e->statusCode();
        $defaultMessages = [
            403 => 'Anda tidak memiliki akses ke halaman ini.',
            404 => 'Halaman yang Anda cari tidak ditemukan.',
            405 => 'Metode permintaan tidak diizinkan.',
            419 => 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.',
            429 => 'Terlalu banyak permintaan. Silakan coba lagi beberapa saat.',
            503 => 'Layanan sedang dalam pemeliharaan.',
        ];
        $message = $e->getMessage() !== '' ? $e->getMessage() : ($defaultMessages[$status] ?? 'Terjadi kesalahan.');

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message], $status, $e->headers());
        }

        if ($this->has(View::class)) {
            $view = $this->make(View::class);
            $template = 'errors/' . $status;
            $templatePath = $this->basePath('views/errors/' . $status . '.php');
            if (is_file($templatePath)) {
                return new Response($view->render($template, ['message' => $message, 'status' => $status]), $status, $e->headers());
            }
        }

        return new Response('<h1>' . $status . '</h1><p>' . e($message) . '</p>', $status, $e->headers());
    }

    private function handleUnexpectedException(Request $request, \Throwable $e): Response
    {
        if ($this->has(Logger::class)) {
            $this->make(Logger::class)->error('Galat tidak tertangani', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'path' => $request->path(),
            ]);
        }

        $publicMessage = $this->debug
            ? $e::class . ': ' . $e->getMessage()
            : 'Terjadi kesalahan. Silakan coba lagi atau hubungi Admin.';

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $publicMessage], 500);
        }

        if ($this->has(View::class) && is_file($this->basePath('views/errors/500.php'))) {
            return new Response(
                $this->make(View::class)->render('errors/500', ['message' => $publicMessage, 'status' => 500]),
                500
            );
        }

        return new Response('<h1>500</h1><p>' . e($publicMessage) . '</p>', 500);
    }
}
