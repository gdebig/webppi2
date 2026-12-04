<?php

declare(strict_types=1);

namespace App\Policies;

final class ReportPolicy
{
    /**
     * @param array<string, mixed> $user
     */
    public function view(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function export(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function reopenFinal(array $user, string $activeRole): bool
    {
        return $activeRole === 'superadmin';
    }
}
