<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Repositories\AuditLogRepository;
use Core\Auth\Auth;

final class AuditLogger
{
    public function __construct(
        private readonly AuditLogRepository $repository,
        private readonly Auth $auth,
    ) {
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function log(
        string $action,
        string $subjectType,
        ?int $subjectId = null,
        ?array $before = null,
        ?array $after = null,
        string $ip = '127.0.0.1',
        string $userAgent = '',
        ?int $explicitUserId = null,
        ?int $explicitActorId = null,
    ): int {
        $userId = $explicitUserId ?? $this->auth->id();
        $actorId = $explicitActorId ?? $this->auth->actorId();

        return $this->repository->append(
            $userId,
            $actorId,
            $action,
            $subjectType,
            $subjectId,
            $before,
            $after,
            $ip,
            $userAgent
        );
    }
}
