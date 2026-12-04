<?php

declare(strict_types=1);

namespace App\Policies;

use App\Repositories\AssignmentRepository;
use App\Repositories\StudentRepository;

final class FilePolicy
{
    public function __construct(
        private readonly StudentRepository $students,
        private readonly AssignmentRepository $assignments,
    ) {
    }

    /**
     * Pemilik, dosen yang ditugaskan, Admin, Super Admin, atau Admin PII.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $file
     */
    public function download(array $user, string $activeRole, array $file): bool
    {
        if (in_array($activeRole, ['superadmin', 'admin', 'admin_pii'], true)) {
            return true;
        }

        $studentId = (int) ($file['student_id'] ?? 0);
        if ($studentId <= 0) {
            return false;
        }

        if ($activeRole === 'mahasiswa') {
            $student = $this->students->findById($studentId);

            return $student !== null && (int) $student['user_id'] === (int) $user['id'];
        }

        if ($activeRole === 'dosen') {
            return $this->assignments->isDosenAssignedToStudentAnyPeriod((int) $user['id'], $studentId);
        }

        return false;
    }
}
