<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\FairStatus;
use App\Repositories\AssignmentRepository;

final class FairEntryPolicy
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
            return (int) $student['user_id'] === (int) $user['id'];
        }
        if ($activeRole === 'dosen') {
            return $this->assignments->isDosenAssignedToStudentAnyPeriod((int) $user['id'], (int) $student['id']);
        }

        return false;
    }

    /**
     * Hanya pemilik mahasiswa dan hanya saat FAIR berstatus Draf / Perlu Revisi (SECURITY.md 3).
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $student
     */
    public function modify(array $user, string $activeRole, array $student): bool
    {
        if ($activeRole !== 'mahasiswa') {
            return false;
        }
        if ((int) $student['user_id'] !== (int) $user['id']) {
            return false;
        }

        $status = FairStatus::tryFrom((string) ($student['fair_status'] ?? 'draft')) ?? FairStatus::Draft;

        return $status->isEditableByStudent();
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $student
     * @param array<string, mixed> $entry
     */
    public function update(array $user, string $activeRole, array $student, array $entry): bool
    {
        if (!$this->modify($user, $activeRole, $student)) {
            return false;
        }

        return (int) ($entry['student_id'] ?? 0) === (int) $student['id'];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $student
     * @param array<string, mixed> $entry
     */
    public function delete(array $user, string $activeRole, array $student, array $entry): bool
    {
        return $this->update($user, $activeRole, $student, $entry);
    }

    /**
     * Hanya Pembimbing mahasiswa tersebut yang boleh memberi catatan revisi & mengembalikan ke Draf.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $assignment
     */
    public function advise(array $user, string $activeRole, array $assignment): bool
    {
        if ($activeRole !== 'dosen') {
            return false;
        }

        return (int) ($assignment['dosen_id'] ?? 0) === (int) $user['id']
            && ($assignment['role'] ?? '') === 'pembimbing'
            && (int) ($assignment['is_active'] ?? 0) === 1;
    }
}
