<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AssessmentStatus;

final class AssessmentPolicy
{
    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $assignment
     */
    public function view(array $user, string $activeRole, array $assignment): bool
    {
        if (in_array($activeRole, ['superadmin', 'admin'], true)) {
            return true;
        }

        if ($activeRole !== 'dosen') {
            return false;
        }

        return (int) ($assignment['dosen_id'] ?? 0) === (int) $user['id']
            && (int) ($assignment['is_active'] ?? 0) === 1;
    }

    /**
     * Dosen hanya boleh menilai assignment miliknya di periode aktif selama submission belum terkunci.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $assignment
     */
    public function score(array $user, string $activeRole, array $assignment): bool
    {
        if ($activeRole !== 'dosen') {
            return false;
        }

        if ((int) ($assignment['dosen_id'] ?? 0) !== (int) $user['id'] || (int) ($assignment['is_active'] ?? 0) !== 1) {
            return false;
        }

        $status = AssessmentStatus::tryFrom((string) ($assignment['submission_status'] ?? 'draft')) ?? AssessmentStatus::Draft;

        return $status->isEditable();
    }

    /**
     * @param array<string, mixed> $user
     */
    public function unlock(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin'], true);
    }
}
