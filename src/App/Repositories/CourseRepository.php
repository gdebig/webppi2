<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class CourseRepository
{
    /** @var list<array<string, mixed>>|null */
    private ?array $coursesCache = null;

    /** @var array<int, list<array<string, mixed>>> */
    private array $mappingsCache = [];

    /** @var array<string, list<array{letter: string, upper_bound: float, sort_order: int}>> */
    private array $gradeScaleCache = [];

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    public function clearCache(): void
    {
        $this->coursesCache = null;
        $this->mappingsCache = [];
        $this->gradeScaleCache = [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allCourses(): array
    {
        if ($this->coursesCache === null) {
            $this->coursesCache = $this->db->fetchAll('SELECT * FROM courses ORDER BY sort_order ASC, id ASC');
        }

        return $this->coursesCache;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM courses WHERE id = ?', [$id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->db->fetchOne('SELECT * FROM courses WHERE code = ?', [strtoupper($code)]);
    }

    public function paginateCourses(ListQuery $query): Paginator
    {
        $qb = $this->db->table('courses');

        return $query->applyAndPaginate(
            $qb,
            ['code', 'name'],
            ['sort_order' => 'sort_order', 'code' => 'code', 'sks' => 'sks'],
            'sort_order',
            'ASC'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createCourse(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['code'] = strtoupper(trim((string) $data['code']));
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        $this->clearCache();

        return $this->db->table('courses')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateCourse(int $id, array $data): void
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('courses')->where('id', '=', $id)->update($data);
        $this->clearCache();
    }

    public function courseHasUsage(int $id): bool
    {
        $tables = ['item_scores', 'direct_scores', 'recap_decisions', 'final_grades', 'final_grade_histories'];
        foreach ($tables as $table) {
            $cnt = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM `' . $table . '` WHERE course_id = ?', [$id]);
            if ($cnt > 0) {
                return true;
            }
        }

        return false;
    }

    public function deleteCourse(int $id): void
    {
        $this->db->execute('DELETE FROM courses WHERE id = ?', [$id]);
        $this->clearCache();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findMappingById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM course_mappings WHERE id = ?', [$id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function mappingsForCourse(int $courseId): array
    {
        if (isset($this->mappingsCache[$courseId])) {
            return $this->mappingsCache[$courseId];
        }

        $rows = $this->db->fetchAll(
            'SELECT * FROM course_mappings WHERE course_id = ? AND is_active = 1 ORDER BY id ASC',
            [$courseId]
        );
        foreach ($rows as &$row) {
            $row['competency_patterns_arr'] = is_string($row['competency_patterns'] ?? null)
                ? (json_decode($row['competency_patterns'], true) ?: [])
                : null;
            $row['extra_condition_arr'] = is_string($row['extra_condition'] ?? null)
                ? (json_decode($row['extra_condition'], true) ?: null)
                : null;
        }

        $this->mappingsCache[$courseId] = $rows;

        return $rows;
    }

    public function paginateMappings(ListQuery $query): Paginator
    {
        $qb = $this->db->table('course_mappings')
            ->select(['course_mappings.*', 'c.code AS course_code', 'c.name AS course_name'])
            ->join('courses AS c', 'c.id', 'course_mappings.course_id');

        if (isset($query->filters['course_id'])) {
            $qb->where('course_mappings.course_id', '=', (int) $query->filters['course_id']);
        }

        return $query->applyAndPaginate(
            $qb,
            ['c.code', 'c.name', 'course_mappings.form_code'],
            ['course_code' => 'c.code', 'form_code' => 'course_mappings.form_code'],
            'course_mappings.id',
            'ASC'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveMapping(array $data): int
    {
        $now = $this->clock->nowSql();
        $this->mappingsCache = [];
        if (isset($data['id']) && (int) $data['id'] > 0) {
            $id = (int) $data['id'];
            unset($data['id']);
            $data['updated_at'] = $now;
            $this->db->table('course_mappings')->where('id', '=', $id)->update($data);

            return $id;
        }
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('course_mappings')->insert($data);
    }

    public function deleteMapping(int $id): void
    {
        $this->db->execute('DELETE FROM course_mappings WHERE id = ?', [$id]);
        $this->mappingsCache = [];
    }

    /**
     * Mengambil tabel huruf mutu untuk periode tertentu, fallback ke default (academic_period_id IS NULL).
     *
     * @return list<array{letter: string, upper_bound: float, sort_order: int}>
     */
    public function gradeScaleForPeriod(?int $periodId): array
    {
        $cacheKey = $periodId !== null ? 'p:' . $periodId : 'default';
        if (isset($this->gradeScaleCache[$cacheKey])) {
            return $this->gradeScaleCache[$cacheKey];
        }

        $rows = [];
        if ($periodId !== null) {
            $rows = $this->db->fetchAll(
                'SELECT letter, upper_bound, sort_order FROM grade_scales WHERE academic_period_id = ? ORDER BY upper_bound ASC',
                [$periodId]
            );
        }

        if ($rows === []) {
            $rows = $this->db->fetchAll(
                'SELECT letter, upper_bound, sort_order FROM grade_scales WHERE academic_period_id IS NULL ORDER BY upper_bound ASC'
            );
        }

        $result = array_values(array_map(
            static fn (array $r): array => [
                'letter' => (string) $r['letter'],
                'upper_bound' => (float) $r['upper_bound'],
                'sort_order' => (int) $r['sort_order'],
            ],
            $rows
        ));
        $this->gradeScaleCache[$cacheKey] = $result;

        return $result;
    }

    /**
     * Mengonversi skor T rata-rata ke huruf mutu. Null atau ≤ 0 -> null ("Belum dinilai").
     */
    public function resolveLetter(?float $score, ?int $periodId = null): ?string
    {
        if ($score === null || $score <= 0.0) {
            return null;
        }

        $scales = $this->gradeScaleForPeriod($periodId);
        foreach ($scales as $scale) {
            if ($score <= $scale['upper_bound'] + 0.0001) {
                return $scale['letter'];
            }
        }

        return $scales !== [] ? $scales[array_key_last($scales)]['letter'] : 'A';
    }

    /**
     * Mengambil baris lengkap huruf mutu (termasuk id) untuk pengelolaan CRUD.
     *
     * @return list<array<string, mixed>>
     */
    public function gradeScaleRowsForPeriod(?int $periodId): array
    {
        if ($periodId !== null) {
            return $this->db->fetchAll(
                'SELECT id, academic_period_id, letter, upper_bound, sort_order FROM grade_scales WHERE academic_period_id = ? ORDER BY upper_bound ASC, sort_order ASC, id ASC',
                [$periodId]
            );
        }

        return $this->db->fetchAll(
            'SELECT id, academic_period_id, letter, upper_bound, sort_order FROM grade_scales WHERE academic_period_id IS NULL ORDER BY upper_bound ASC, sort_order ASC, id ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findGradeScaleById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM grade_scales WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createGradeScaleItem(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        $this->gradeScaleCache = [];

        return $this->db->table('grade_scales')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateGradeScaleItem(int $id, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('grade_scales')->where('id', '=', $id)->update($data);
        $this->gradeScaleCache = [];
    }

    public function countGradeScalesForPeriod(?int $periodId): int
    {
        if ($periodId === null) {
            return (int) $this->db->fetchColumn('SELECT COUNT(*) FROM grade_scales WHERE academic_period_id IS NULL');
        }

        return (int) $this->db->fetchColumn('SELECT COUNT(*) FROM grade_scales WHERE academic_period_id = ?', [$periodId]);
    }

    public function deleteGradeScaleItem(int $id): void
    {
        $this->db->execute('DELETE FROM grade_scales WHERE id = ?', [$id]);
        $this->gradeScaleCache = [];
    }

    /**
     * @param list<array{letter: string, upper_bound: float}> $scales
     */
    public function saveGradeScale(?int $periodId, array $scales): void
    {
        $this->gradeScaleCache = [];
        $this->db->transaction(function (Connection $conn) use ($periodId, $scales): void {
            if ($periodId === null) {
                $conn->execute('DELETE FROM grade_scales WHERE academic_period_id IS NULL');
            } else {
                $conn->execute('DELETE FROM grade_scales WHERE academic_period_id = ?', [$periodId]);
            }

            $now = $this->clock->nowSql();
            $sort = 1;
            foreach ($scales as $s) {
                $conn->table('grade_scales')->insert([
                    'academic_period_id' => $periodId,
                    'letter' => $s['letter'],
                    'upper_bound' => $s['upper_bound'],
                    'sort_order' => $sort++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }
}
