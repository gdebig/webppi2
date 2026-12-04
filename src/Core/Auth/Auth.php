<?php

declare(strict_types=1);

namespace Core\Auth;

use Core\Session\SessionManager;

final class Auth
{
    private const KEY_USER_ID = '_auth_user_id';
    private const KEY_ACTIVE_ROLE = '_auth_active_role';
    private const KEY_IMPERSONATOR_ID = '_auth_impersonator_id';
    private const KEY_IMPERSONATED_AT = '_auth_impersonated_at';
    private const KEY_IMPERSONATION_LOG_ID = '_auth_impersonation_log_id';

    /** @var callable(int): ?array<string, mixed> */
    private $userLoader;

    /** @var array<string, mixed>|null */
    private ?array $cachedUser = null;
    private ?int $cachedUserId = null;

    /**
     * @param callable(int): ?array<string, mixed> $userLoader
     */
    public function __construct(
        private readonly SessionManager $session,
        callable $userLoader,
    ) {
        $this->userLoader = $userLoader;
    }

    public function id(): ?int
    {
        $id = $this->session->get(self::KEY_USER_ID);

        return is_int($id) && $id > 0 ? $id : null;
    }

    public function check(): bool
    {
        return $this->id() !== null && $this->user() !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        $id = $this->id();
        if ($id === null) {
            return null;
        }

        if ($this->cachedUserId !== $id) {
            $this->cachedUser = ($this->userLoader)($id);
            $this->cachedUserId = $id;
        }

        return $this->cachedUser;
    }

    public function clearCache(): void
    {
        $this->cachedUser = null;
        $this->cachedUserId = null;
    }

    public function activeRole(): ?string
    {
        $role = $this->session->get(self::KEY_ACTIVE_ROLE);

        return is_string($role) && $role !== '' ? $role : null;
    }

    public function setActiveRole(string $roleSlug): void
    {
        $this->session->set(self::KEY_ACTIVE_ROLE, $roleSlug);
    }

    public function login(int $userId, string $activeRole): void
    {
        $this->session->regenerate();
        $this->session->set(self::KEY_USER_ID, $userId);
        $this->session->set(self::KEY_ACTIVE_ROLE, $activeRole);
        $this->session->remove(self::KEY_IMPERSONATOR_ID);
        $this->session->remove(self::KEY_IMPERSONATED_AT);
        $this->session->remove(self::KEY_IMPERSONATION_LOG_ID);
        $this->clearCache();
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->clearCache();
    }

    public function startImpersonation(int $adminId, int $targetUserId, string $targetRole, int $startedAt, int $logId): void
    {
        $this->session->regenerate();
        $this->session->set(self::KEY_IMPERSONATOR_ID, $adminId);
        $this->session->set(self::KEY_IMPERSONATED_AT, $startedAt);
        $this->session->set(self::KEY_IMPERSONATION_LOG_ID, $logId);
        $this->session->set(self::KEY_USER_ID, $targetUserId);
        $this->session->set(self::KEY_ACTIVE_ROLE, $targetRole);
        $this->clearCache();
    }

    public function stopImpersonation(string $adminRole): ?int
    {
        $adminId = $this->impersonatorId();
        if ($adminId === null) {
            return null;
        }

        $this->session->regenerate();
        $this->session->set(self::KEY_USER_ID, $adminId);
        $this->session->set(self::KEY_ACTIVE_ROLE, $adminRole);
        $this->session->remove(self::KEY_IMPERSONATOR_ID);
        $this->session->remove(self::KEY_IMPERSONATED_AT);
        $this->session->remove(self::KEY_IMPERSONATION_LOG_ID);
        $this->clearCache();

        return $adminId;
    }

    public function isImpersonating(): bool
    {
        return $this->impersonatorId() !== null;
    }

    public function impersonatorId(): ?int
    {
        $id = $this->session->get(self::KEY_IMPERSONATOR_ID);

        return is_int($id) && $id > 0 ? $id : null;
    }

    public function impersonatedAt(): ?int
    {
        $ts = $this->session->get(self::KEY_IMPERSONATED_AT);

        return is_int($ts) && $ts > 0 ? $ts : null;
    }

    public function impersonationLogId(): ?int
    {
        $id = $this->session->get(self::KEY_IMPERSONATION_LOG_ID);

        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * Mengembalikan pelaku sebenarnya: ID Admin saat impersonate, atau ID pengguna biasa.
     */
    public function actorId(): ?int
    {
        return $this->impersonatorId() ?? $this->id();
    }
}
