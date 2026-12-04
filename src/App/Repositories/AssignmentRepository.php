<?php

declare(strict_types=1);

namespace App\Repositories;

use Core\Database\Connection;
use Core\Support\Clock;

final class AssignmentRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT a.*, u.name AS dosen_name, u.nip AS dosen_nip, sub.status AS submission_status, sub.submitted_at
             FROM assignments a
             INNER JOIN users u ON u.id = a.dosen_id
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.id = ?',
            [$id]
        );
    }

    /**
     * Mencari assignment aktif untuk dosen yang sedang login (berdasarkan Auth::id() dan periode).
     *
     * @return array<string, mixed>|null
     */
    public function findActiveForDosenAndStudent(int $dosenId, int $studentId, int $periodId): ?array
    {
        return $this->db->fetchOne(
            'SELECT a.*, sub.status AS submission_status, sub.submitted_at, sub.rubric_version_id
             FROM assignments a
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.dosen_id = ? AND a.student_id = ? AND a.academic_period_id = ? AND a.is_active = 1
             LIMIT 1',
            [$dosenId, $studentId, $periodId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveByRole(int $studentId, int $periodId, string $role): ?array
    {
        return $this->db->fetchOne(
            'SELECT a.*, u.name AS dosen_name, sub.status AS submission_status, sub.submitted_at
             FROM assignments a
             INNER JOIN users u ON u.id = a.dosen_id
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.student_id = ? AND a.academic_period_id = ? AND a.role = ? AND a.is_active = 1
             LIMIT 1',
            [$studentId, $periodId, $role]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findActiveForStudent(int $studentId, int $periodId): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, u.name AS dosen_name, u.nip AS dosen_nip, sub.status AS submission_status, sub.submitted_at
             FROM assignments a
             INNER JOIN users u ON u.id = a.dosen_id
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.student_id = ? AND a.academic_period_id = ? AND a.is_active = 1
             ORDER BY a.role ASC',
            [$studentId, $periodId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findActiveForDosen(int $dosenId, int $periodId): array
    {
        return $this->db->fetchAll(
            'SELECT a.*, s.cohort_year, s.track, s.fair_status, u.name AS student_name, u.npm,
                    sub.status AS submission_status, sub.submitted_at
             FROM assignments a
             INNER JOIN students s ON s.id = a.student_id
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.dosen_id = ? AND a.academic_period_id = ? AND a.is_active = 1
             ORDER BY u.name ASC',
            [$dosenId, $periodId]
        );
    }

    public function hasAnyScores(int $assignmentId): bool
    {
        $c1 = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM item_scores WHERE assignment_id = ?', [$assignmentId]);
        if ($c1 > 0) {
            return true;
        }
        $c2 = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM direct_scores WHERE assignment_id = ?', [$assignmentId]);

        return $c2 > 0;
    }

    public function deactivate(int $assignmentId, ?string $reason = null): void
    {
        $this->db->execute(
            'UPDATE assignments SET is_active = 0, replaced_reason = ?, updated_at = ? WHERE id = ?',
            [$reason, $this->clock->nowSql(), $assignmentId]
        );
    }

    public function create(int $studentId, int $periodId, int $dosenId, string $role): int
    {
        $now = $this->clock->nowSql();
        $id = $this->db->table('assignments')->insert([
            'student_id' => $studentId,
            'academic_period_id' => $periodId,
            'dosen_id' => $dosenId,
            'role' => $role,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->db->table('assessment_submissions')->insert([
            'assignment_id' => $id,
            'status' => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    public function isDosenAssignedToStudentAnyPeriod(int $dosenId, int $studentId): bool
    {
        $count = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM assignments WHERE dosen_id = ? AND student_id = ? AND is_active = 1',
            [$dosenId, $studentId]
        );

        return $count > 0;
    }
}
