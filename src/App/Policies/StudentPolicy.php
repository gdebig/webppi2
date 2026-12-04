<?php

declare(strict_types=1);

namespace App\Policies;

use App\Repositories\AssignmentRepository;

final class StudentPolicy
{
    public function __construct(
        private readonly AssignmentRepository $assignments,
    ) {
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $student
     */
    public function view(array $user, string $activeRole, array $student): bool
    {
        if (in_array($activeRole, ['superadmin', 'admin', 'admin_pii'], true)) {
            return true;
        }

        if ($activeRole === 'mahasiswa') {
            return (int) ($student['user_id'] ?? 0) === (int) $user['id'];
        }

        if ($activeRole === 'dosen') {
            return $this->assignments->isDosenAssignedToStudentAnyPeriod((int) $user['id'], (int) $student['id']);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $user
     */
    public function manage(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function sendFaip(array $user, string $activeRole): bool
    {
        return in_array($activeRole, ['superadmin', 'admin', 'admin_pii'], true);
    }
}
