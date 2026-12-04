<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\Request;
use Core\Http\Response;

final class Pipeline
{
    /** @var list<MiddlewareInterface> */
    private array $middlewares = [];

    /**
     * @param list<MiddlewareInterface> $middlewares
     */
    public function through(array $middlewares): self
    {
        $this->middlewares = $middlewares;

        return $this;
    }

    /**
     * @param callable(Request): Response $destination
     */
    public function process(Request $request, callable $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            static function (callable $next, MiddlewareInterface $middleware): callable {
                return static fn (Request $req): Response => $middleware->handle($req, $next);
            },
            $destination
        );

        return $pipeline($request);
    }
}
