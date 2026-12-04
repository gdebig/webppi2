<?php

declare(strict_types=1);

namespace App\Repositories;

use Core\Database\Connection;
use Core\Support\Clock;

final class RecapRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestDecision(int $studentId, int $periodId, int $courseId): ?array
    {
        return $this->db->fetchOne(
            'SELECT rd.*, u.name AS decider_name
             FROM recap_decisions rd
             INNER JOIN users u ON u.id = rd.decided_by
             WHERE rd.student_id = ? AND rd.academic_period_id = ? AND rd.course_id = ?
             ORDER BY rd.id DESC LIMIT 1',
            [$studentId, $periodId, $courseId]
        );
    }

    public function recordDecision(
        int $studentId,
        int $periodId,
        int $courseId,
        string $action,
        ?float $overrideValue,
        string $reason,
        int $decidedBy,
    ): int {
        $now = $this->clock->nowSql();

        return $this->db->table('recap_decisions')->insert([
            'student_id' => $studentId,
            'academic_period_id' => $periodId,
            'course_id' => $courseId,
            'action' => $action,
            'override_value' => $overrideValue,
            'reason' => $reason,
            'decided_by' => $decidedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function upsertFinalGrade(array $data): void
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $data['created_at'] ?? $now;
        $data['updated_at'] = $now;

        $this->db->table('final_grades')->upsert($data, [
            'avg_pembimbing',
            'avg_penilai',
            'difference',
            'final_value',
            'letter',
            'source',
            'reason',
            'confirmed_by',
            'confirmed_at',
            'rubric_version_id',
            'updated_at',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function finalGradesForStudent(int $studentId, ?int $periodId = null): array
    {
        if ($periodId !== null) {
            return $this->db->fetchAll(
                'SELECT fg.*, c.code AS course_code, c.name AS course_name, c.sks, ap.academic_year, ap.semester
                 FROM final_grades fg
                 INNER JOIN courses c ON c.id = fg.course_id
                 INNER JOIN academic_periods ap ON ap.id = fg.academic_period_id
                 WHERE fg.student_id = ? AND fg.academic_period_id = ?
                 ORDER BY c.sort_order ASC',
                [$studentId, $periodId]
            );
        }

        return $this->db->fetchAll(
            'SELECT fg.*, c.code AS course_code, c.name AS course_name, c.sks, ap.academic_year, ap.semester
             FROM final_grades fg
             INNER JOIN courses c ON c.id = fg.course_id
             INNER JOIN academic_periods ap ON ap.id = fg.academic_period_id
             WHERE fg.student_id = ?
             ORDER BY ap.starts_on DESC, c.sort_order ASC',
            [$studentId]
        );
    }

    public function archiveAndDeleteFinalGrades(int $studentId, int $periodId, string $reason, int $actorId): int
    {
        return $this->db->transaction(function (Connection $conn) use ($studentId, $periodId, $reason, $actorId): int {
            $existing = $conn->fetchAll(
                'SELECT * FROM final_grades WHERE student_id = ? AND academic_period_id = ?',
                [$studentId, $periodId]
            );
            $now = $this->clock->nowSql();
            foreach ($existing as $row) {
                $conn->table('final_grade_histories')->insert([
                    'student_id' => $studentId,
                    'academic_period_id' => $periodId,
                    'course_id' => (int) $row['course_id'],
                    'snapshot_json' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'reason' => $reason,
                    'archived_by' => $actorId,
                    'created_at' => $now,
                ]);
            }

            return $conn->execute(
                'DELETE FROM final_grades WHERE student_id = ? AND academic_period_id = ?',
                [$studentId, $periodId]
            )->rowCount();
        });
    }

    /**
     * Laporan 1: Rekap nilai per mata kuliah (FR-REPORT-01).
     *
     * @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    public function reportByCourse(int $courseId, array $filters = []): array
    {
        $sql = 'SELECT fg.*, s.cohort_year, s.track, u.name AS student_name, u.npm, ap.academic_year, ap.semester
                FROM final_grades fg
                INNER JOIN students s ON s.id = fg.student_id
                INNER JOIN users u ON u.id = s.user_id
                INNER JOIN academic_periods ap ON ap.id = fg.academic_period_id
                WHERE fg.course_id = ?';
        $bindings = [$courseId];

        if (isset($filters['period_id']) && is_numeric($filters['period_id'])) {
            $sql .= ' AND fg.academic_period_id = ?';
            $bindings[] = (int) $filters['period_id'];
        }
        if (isset($filters['cohort_year']) && is_numeric($filters['cohort_year'])) {
            $sql .= ' AND s.cohort_year = ?';
            $bindings[] = (int) $filters['cohort_year'];
        }
        if (isset($filters['track']) && in_array($filters['track'], ['rpl', 'reguler'], true)) {
            $sql .= ' AND s.track = ?';
            $bindings[] = $filters['track'];
        }

        $sql .= ' ORDER BY u.name ASC';

        return $this->db->fetchAll($sql, $bindings);
    }

    /**
     * Laporan 3: Rekap nilai akhir semua mahasiswa (6 MK, FR-REPORT-03).
     *
     * @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    public function reportAllStudents(array $filters = []): array
    {
        $sql = 'SELECT s.id AS student_id, u.name, u.npm, s.cohort_year, s.track, ap.id AS period_id, ap.academic_year, ap.semester
                FROM students s
                INNER JOIN users u ON u.id = s.user_id
                LEFT JOIN academic_periods ap ON ap.id = s.admitted_period_id
                WHERE s.deleted_at IS NULL AND u.deleted_at IS NULL AND u.status = ?';
        $bindings = ['active'];

        if (isset($filters['period_id']) && is_numeric($filters['period_id'])) {
            $sql .= ' AND s.admitted_period_id = ?';
            $bindings[] = (int) $filters['period_id'];
        }
        if (isset($filters['cohort_year']) && is_numeric($filters['cohort_year'])) {
            $sql .= ' AND s.cohort_year = ?';
            $bindings[] = (int) $filters['cohort_year'];
        }
        if (isset($filters['track']) && in_array($filters['track'], ['rpl', 'reguler'], true)) {
            $sql .= ' AND s.track = ?';
            $bindings[] = $filters['track'];
        }

        $sql .= ' ORDER BY u.name ASC';
        $students = $this->db->fetchAll($sql, $bindings);

        foreach ($students as &$st) {
            $grades = $this->finalGradesForStudent((int) $st['student_id'], is_numeric($filters['period_id'] ?? null) ? (int) $filters['period_id'] : null);
            $byCode = [];
            $totalSks = 0;
            foreach ($grades as $g) {
                $byCode[(string) $g['course_code']] = $g;
                $totalSks += (int) $g['sks'];
            }
            $st['grades'] = $byCode;
            $st['total_sks'] = $totalSks;
        }

        return $students;
    }

    /**
     * Laporan 4: Progres penilaian per dosen (FR-REPORT-04).
     *
     * @return list<array<string, mixed>>
     */
    public function reportLecturerProgress(int $periodId): array
    {
        return $this->db->fetchAll(
            'SELECT u.id AS dosen_id, u.name AS dosen_name, u.nip,
                    COUNT(a.id) AS total_assigned,
                    SUM(CASE WHEN s.fair_status = "draft" THEN 1 ELSE 0 END) AS fair_draft,
                    SUM(CASE WHEN s.fair_status = "submitted" THEN 1 ELSE 0 END) AS fair_submitted,
                    SUM(CASE WHEN sub.status = "draft" THEN 1 ELSE 0 END) AS assess_draft,
                    SUM(CASE WHEN sub.status = "submitted" THEN 1 ELSE 0 END) AS assess_submitted,
                    SUM(CASE WHEN EXISTS (
                        SELECT 1 FROM final_grades fg WHERE fg.student_id = a.student_id AND fg.academic_period_id = a.academic_period_id
                    ) THEN 1 ELSE 0 END) AS confirmed_count
             FROM assignments a
             INNER JOIN users u ON u.id = a.dosen_id
             INNER JOIN students s ON s.id = a.student_id
             LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
             WHERE a.academic_period_id = ? AND a.is_active = 1
             GROUP BY u.id, u.name, u.nip
             ORDER BY u.name ASC',
            [$periodId]
        );
    }

    /**
     * Laporan 5: Kalibrasi dosen (rata-rata T & deviasi terhadap usulan, FR-REPORT-05).
     *
     * @return list<array<string, mixed>>
     */
    public function reportLecturerCalibration(int $periodId): array
    {
        return $this->db->fetchAll(
            'SELECT u.id AS dosen_id, u.name AS dosen_name, c.code AS course_code, c.name AS course_name,
                    COUNT(isc.id) AS scored_items,
                    ROUND(AVG(isc.t), 2) AS avg_t,
                    ROUND(AVG(isc.suggested_p * isc.suggested_q * isc.suggested_r), 2) AS avg_suggested_t,
                    SUM(CASE WHEN ABS(isc.p - isc.suggested_p) >= 2 OR ABS(isc.q - isc.suggested_q) >= 2 OR ABS(isc.r - isc.suggested_r) >= 2 THEN 1 ELSE 0 END) AS deviation_count
             FROM item_scores isc
             INNER JOIN assignments a ON a.id = isc.assignment_id
             INNER JOIN users u ON u.id = a.dosen_id
             INNER JOIN courses c ON c.id = isc.course_id
             WHERE a.academic_period_id = ? AND a.is_active = 1
             GROUP BY u.id, u.name, c.id, c.code, c.name
             ORDER BY u.name ASC, c.sort_order ASC',
            [$periodId]
        );
    }
}
