<?php

declare(strict_types=1);

namespace Core\Auth;

use Core\Http\HttpException;

final class Gate
{
    /** @var array<string, object> */
    private array $policies = [];

    public function __construct(
        private readonly Auth $auth,
    ) {
    }

    public function registerPolicy(string $resourceName, object $policy): void
    {
        $this->policies[$resourceName] = $policy;
    }

    public function allows(string $resource, string $ability, mixed ...$args): bool
    {
        $user = $this->auth->user();
        if ($user === null) {
            return false;
        }

        $policy = $this->policies[$resource] ?? null;
        if ($policy === null || !method_exists($policy, $ability)) {
            return false;
        }

        $activeRole = $this->auth->activeRole() ?? '';

        return (bool) $policy->{$ability}($user, $activeRole, ...$args);
    }

    public function authorize(string $resource, string $ability, mixed ...$args): void
    {
        if (!$this->allows($resource, $ability, ...$args)) {
            throw new HttpException(403, 'Anda tidak memiliki akses ke halaman ini.');
        }
    }
}
