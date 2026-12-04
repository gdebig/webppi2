<?php

declare(strict_types=1);

namespace App\Policies;

final class UserPolicy
{
    /**
     * @param array<string, mixed> $user
     */
    public function manage(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin'], true);
    }

    /**
     * Admin hanya bisa memberi peran Dosen/Mahasiswa; Admin/SuperAdmin/AdminPII hanya Super Admin (FR-AUTH-07).
     *
     * @param array<string, mixed> $user
     * @param list<string> $targetRoles
     */
    public function assignRoles(array $user, string $activeRole, array $targetRoles): bool
    {
        if ($activeRole === 'superadmin') {
            return true;
        }

        if ($activeRole !== 'admin') {
            return false;
        }

        $privileged = ['superadmin', 'admin', 'admin_pii'];
        foreach ($targetRoles as $role) {
            if (in_array($role, $privileged, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $targetUser
     */
    public function impersonate(array $user, string $activeRole, array $targetUser): bool
    {
        if (!in_array($activeRole, ['superadmin', 'admin'], true)) {
            return false;
        }

        if ((string) ($targetUser['status'] ?? '') !== 'active') {
            return false;
        }

        $targetRoles = is_array($targetUser['roles'] ?? null) ? $targetUser['roles'] : [];
        foreach (['superadmin', 'admin', 'admin_pii'] as $blocked) {
            if (in_array($blocked, $targetRoles, true)) {
                return false;
            }
        }

        return in_array('mahasiswa', $targetRoles, true) || in_array('dosen', $targetRoles, true);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function superAdminOnly(array $user, string $activeRole): bool
    {
        return $activeRole === 'superadmin';
    }
}
