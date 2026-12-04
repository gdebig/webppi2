<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class StudentRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $studentId): ?array
    {
        return $this->db->fetchOne(
            'SELECT s.*, u.name, u.email, u.username, u.npm, u.nip, u.registration_number, u.phone, u.status AS user_status,
                    ap.academic_year AS admitted_year, ap.semester AS admitted_semester
             FROM students s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN academic_periods ap ON ap.id = s.admitted_period_id
             WHERE s.id = ? AND s.deleted_at IS NULL AND u.deleted_at IS NULL',
            [$studentId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUserId(int $userId): ?array
    {
        return $this->db->fetchOne(
            'SELECT s.*, u.name, u.email, u.username, u.npm, u.nip, u.registration_number, u.phone, u.status AS user_status,
                    ap.academic_year AS admitted_year, ap.semester AS admitted_semester
             FROM students s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN academic_periods ap ON ap.id = s.admitted_period_id
             WHERE s.user_id = ? AND s.deleted_at IS NULL AND u.deleted_at IS NULL',
            [$userId]
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('students')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $studentId, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('students')->where('id', '=', $studentId)->update($data);
    }

    public function softDelete(int $studentId): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('students')->where('id', '=', $studentId)->update([
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function countInPeriod(int $periodId, string $track): int
    {
        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM students WHERE admitted_period_id = ? AND track = ? AND deleted_at IS NULL',
            [$periodId, $track]
        );
    }

    /**
     * Daftar mahasiswa dengan filter standar PRD FR-ACAD-06.
     */
    public function paginate(ListQuery $query, ?int $activePeriodId = null, ?int $onlyForDosenId = null): Paginator
    {
        $qb = $this->db->table('students')
            ->select([
                'students.id',
                'students.user_id',
                'students.cohort_year',
                'students.track',
                'students.admitted_period_id',
                'students.fair_status',
                'students.submitted_at',
                'students.faip_id',
                'students.faip_cert_type',
                'students.faip_sent_at',
                'u.name',
                'u.email',
                'u.npm',
                'u.registration_number',
                'u.status AS user_status',
                'ap.academic_year AS admitted_year',
                'ap.semester AS admitted_semester',
            ])
            ->join('users AS u', 'u.id', 'students.user_id')
            ->leftJoin('academic_periods AS ap', 'ap.id', 'students.admitted_period_id')
            ->whereNull('students.deleted_at')
            ->whereNull('u.deleted_at');

        if (isset($query->filters['user_status'])) {
            $qb->where('u.status', '=', $query->filters['user_status']);
        } else {
            $qb->where('u.status', '!=', 'pending');
        }

        if (isset($query->filters['cohort_year'])) {
            $qb->where('students.cohort_year', '=', (int) $query->filters['cohort_year']);
        }
        if (isset($query->filters['academic_year'])) {
            $qb->where('ap.academic_year', '=', $query->filters['academic_year']);
        }
        if (isset($query->filters['semester'])) {
            $qb->where('ap.semester', '=', $query->filters['semester']);
        }
        if (isset($query->filters['track'])) {
            $qb->where('students.track', '=', $query->filters['track']);
        }
        if (isset($query->filters['fair_status'])) {
            $qb->where('students.fair_status', '=', $query->filters['fair_status']);
        }

        if ($onlyForDosenId !== null) {
            $qb->join('assignments AS ad', 'ad.student_id', 'students.id')
                ->where('ad.dosen_id', '=', $onlyForDosenId)
                ->where('ad.is_active', '=', 1);
            if ($activePeriodId !== null) {
                $qb->where('ad.academic_period_id', '=', $activePeriodId);
            }
        } else {
            if (isset($query->filters['pembimbing_id'])) {
                $qb->join('assignments AS apb', 'apb.student_id', 'students.id')
                    ->where('apb.role', '=', 'pembimbing')
                    ->where('apb.is_active', '=', 1)
                    ->where('apb.dosen_id', '=', (int) $query->filters['pembimbing_id']);
            }
            if (isset($query->filters['penilai_id'])) {
                $qb->join('assignments AS apn', 'apn.student_id', 'students.id')
                    ->where('apn.role', '=', 'penilai')
                    ->where('apn.is_active', '=', 1)
                    ->where('apn.dosen_id', '=', (int) $query->filters['penilai_id']);
            }
        }

        $paginator = $query->applyAndPaginate(
            $qb,
            ['u.name', 'u.npm', 'u.email', 'u.registration_number'],
            [
                'name' => 'u.name',
                'npm' => 'u.npm',
                'cohort_year' => 'students.cohort_year',
                'fair_status' => 'students.fair_status',
                'track' => 'students.track',
            ],
            'students.id',
            'DESC'
        );

        // Lengkapi info pembimbing & penilai aktif pada periode aktif
        $items = [];
        foreach ($paginator->items as $row) {
            $studentId = (int) $row['id'];
            $periodId = $activePeriodId ?? (is_numeric($row['admitted_period_id'] ?? null) ? (int) $row['admitted_period_id'] : 0);
            $assignments = $periodId > 0
                ? $this->db->fetchAll(
                    'SELECT a.id, a.role, a.dosen_id, u.name AS dosen_name, sub.status AS assessment_status
                     FROM assignments a
                     INNER JOIN users u ON u.id = a.dosen_id
                     LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
                     WHERE a.student_id = ? AND a.academic_period_id = ? AND a.is_active = 1',
                    [$studentId, $periodId]
                )
                : [];

            $row['pembimbing_name'] = null;
            $row['penilai_name'] = null;
            $row['pembimbing_status'] = null;
            $row['penilai_status'] = null;
            $row['my_role'] = null;
            $row['my_assessment_status'] = null;

            foreach ($assignments as $as) {
                if ($as['role'] === 'pembimbing') {
                    $row['pembimbing_name'] = $as['dosen_name'];
                    $row['pembimbing_status'] = $as['assessment_status'] ?? 'draft';
                } elseif ($as['role'] === 'penilai') {
                    $row['penilai_name'] = $as['dosen_name'];
                    $row['penilai_status'] = $as['assessment_status'] ?? 'draft';
                }
                if ($onlyForDosenId !== null && (int) $as['dosen_id'] === $onlyForDosenId) {
                    $row['my_role'] = $as['role'];
                    $row['my_assessment_status'] = $as['assessment_status'] ?? 'draft';
                }
            }
            $items[] = $row;
        }

        return new Paginator($items, $paginator->total, $paginator->perPage, $paginator->currentPage);
    }

    /**
     * @return list<int>
     */
    public function distinctCohorts(): array
    {
        $rows = $this->db->fetchAll('SELECT DISTINCT cohort_year FROM students WHERE deleted_at IS NULL ORDER BY cohort_year DESC');

        return array_values(array_map(static fn (array $r): int => (int) $r['cohort_year'], $rows));
    }
}
