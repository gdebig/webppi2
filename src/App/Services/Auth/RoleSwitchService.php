<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Role;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Auth\Auth;
use Core\Http\HttpException;
use Core\Security\Csrf;
use Core\Session\SessionManager;

final class RoleSwitchService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Auth $auth,
        private readonly SessionManager $session,
        private readonly Csrf $csrf,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Mengembalikan daftar peran yang boleh dituju akun sesuai PRD bagian 2 & FR-AUTH-06:
     * - Super Admin / Admin: dapat pindah ke Admin, Dosen, Mahasiswa (dan Super Admin bila dimiliki)
     * - Dosen: dapat pindah ke Dosen, Mahasiswa
     * - Mahasiswa: tidak dapat pindah peran
     *
     * @return list<string>
     */
    public function allowedTargetRoles(int $userId, bool $impersonating = false): array
    {
        $owned = $this->users->getRoleSlugs($userId);
        if ($impersonating) {
            $owned = array_values(array_intersect($owned, ['dosen', 'mahasiswa']));
        }
        if (count($owned) <= 1) {
            return [];
        }

        $highestRank = $this->highestHierarchicalRank($owned);
        if ($highestRank <= Role::Mahasiswa->rank()) {
            return [];
        }

        $allowed = [];
        foreach ($owned as $slug) {
            $role = Role::tryFrom($slug);
            if ($role === null || !$role->isHierarchical()) {
                continue;
            }
            if ($role->rank() <= $highestRank) {
                $allowed[] = $slug;
            }
        }

        return count($allowed) > 1 ? $allowed : [];
    }

    public function canSwitchTo(int $userId, string $targetRoleSlug): bool
    {
        $target = Role::tryFrom($targetRoleSlug);
        if ($target === null || !$target->isHierarchical()) {
            return false;
        }

        $owned = $this->users->getRoleSlugs($userId);
        if (!in_array($targetRoleSlug, $owned, true)) {
            return false;
        }

        $highestRank = $this->highestHierarchicalRank($owned);
        if ($highestRank <= Role::Mahasiswa->rank()) {
            return false;
        }

        return $target->rank() <= $highestRank;
    }

    public function switchTo(string $targetRoleSlug, string $ip, string $userAgent): Role
    {
        if ($this->auth->isImpersonating() && !in_array($targetRoleSlug, ['dosen', 'mahasiswa'], true)) {
            throw new HttpException(403, 'Perpindahan ke peran administratif tidak tersedia saat masuk sebagai pengguna lain.');
        }

        $userId = $this->auth->id();
        if ($userId === null || !$this->canSwitchTo($userId, $targetRoleSlug)) {
            throw new HttpException(403, 'Anda tidak diizinkan berpindah ke peran tersebut.');
        }

        $previousRole = $this->auth->activeRole();
        $this->session->regenerate();
        $this->csrf->rotate();
        $this->auth->setActiveRole($targetRoleSlug);

        $this->audit->log(
            'auth.role_switched',
            'users',
            $userId,
            ['active_role' => $previousRole],
            ['active_role' => $targetRoleSlug],
            $ip,
            $userAgent
        );

        return Role::from($targetRoleSlug);
    }

    /**
     * @param list<string> $roleSlugs
     */
    private function highestHierarchicalRank(array $roleSlugs): int
    {
        $max = 0;
        foreach ($roleSlugs as $slug) {
            $role = Role::tryFrom($slug);
            if ($role !== null && $role->isHierarchical() && $role->rank() > $max) {
                $max = $role->rank();
            }
        }

        return $max;
    }
}
