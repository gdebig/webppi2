<?php

declare(strict_types=1);

namespace Core;

use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Http\JsonResponse;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

abstract class Controller
{
    public function __construct(
        protected readonly View $view,
        protected readonly Auth $auth,
        protected readonly Gate $gate,
        protected readonly Validator $validator,
        protected readonly Flash $flash,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return new Response($this->view->render($template, $data), $status);
    }

    protected function redirect(string $path, int $status = 302): RedirectResponse
    {
        return new RedirectResponse($path, $status);
    }

    /**
     * @param array<string, mixed>|list<mixed> $data
     */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    protected function authorize(string $resource, string $ability, mixed ...$args): void
    {
        $this->gate->authorize($resource, $ability, ...$args);
    }

    /**
     * @param array<string, string|list<string>> $rules
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules): array
    {
        return $this->validator->validate($request->all(), $rules, $request->files());
    }
}
