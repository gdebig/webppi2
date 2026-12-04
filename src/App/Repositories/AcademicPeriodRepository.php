<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class AcademicPeriodRepository
{
    private bool $activeLoaded = false;

    /** @var array<string, mixed>|null */
    private ?array $activeCache = null;

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    public function clearCache(): void
    {
        $this->activeLoaded = false;
        $this->activeCache = null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM academic_periods WHERE id = ?', [$id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActive(): ?array
    {
        if (!$this->activeLoaded) {
            $this->activeCache = $this->db->fetchOne('SELECT * FROM academic_periods WHERE is_active = 1 LIMIT 1');
            $this->activeLoaded = true;
        }

        return $this->activeCache;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByYearAndSemester(string $academicYear, string $semester): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM academic_periods WHERE academic_year = ? AND semester = ? LIMIT 1',
            [$academicYear, strtolower($semester)]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT * FROM academic_periods ORDER BY starts_on DESC, id DESC');
    }

    public function paginate(ListQuery $query): Paginator
    {
        $qb = $this->db->table('academic_periods');

        return $query->applyAndPaginate(
            $qb,
            ['academic_year', 'semester'],
            [
                'academic_year' => 'academic_year',
                'semester' => 'semester',
                'starts_on' => 'starts_on',
                'is_active' => 'is_active',
            ],
            'starts_on',
            'DESC'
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
        $this->clearCache();

        return $this->db->table('academic_periods')->insert($data);
    }

    public function activate(int $periodId): void
    {
        $this->db->transaction(function (Connection $conn) use ($periodId): void {
            $now = $this->clock->nowSql();
            $conn->execute('UPDATE academic_periods SET is_active = 0, updated_at = ? WHERE is_active = 1', [$now]);
            $conn->execute(
                'UPDATE academic_periods SET is_active = 1, is_closed = 0, updated_at = ? WHERE id = ?',
                [$now, $periodId]
            );
        });
        $this->clearCache();
    }

    public function close(int $periodId): void
    {
        $this->db->execute(
            'UPDATE academic_periods SET is_active = 0, is_closed = 1, updated_at = ? WHERE id = ?',
            [$this->clock->nowSql(), $periodId]
        );
        $this->clearCache();
    }

    public function reopen(int $periodId, string $reason): void
    {
        $this->db->execute(
            'UPDATE academic_periods SET is_closed = 0, reopened_reason = ?, updated_at = ? WHERE id = ?',
            [$reason, $this->clock->nowSql(), $periodId]
        );
        $this->clearCache();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findOpenRegistrationWindow(?string $track = null): ?array
    {
        $now = $this->clock->nowSql();
        if ($track !== null) {
            return $this->db->fetchOne(
                'SELECT rw.*, ap.academic_year, ap.semester
                 FROM registration_windows rw
                 INNER JOIN academic_periods ap ON ap.id = rw.academic_period_id
                 WHERE rw.track = ? AND rw.opens_at <= ? AND rw.closes_at >= ?
                 ORDER BY rw.opens_at ASC LIMIT 1',
                [$track, $now, $now]
            );
        }

        return $this->db->fetchOne(
            'SELECT rw.*, ap.academic_year, ap.semester
             FROM registration_windows rw
             INNER JOIN academic_periods ap ON ap.id = rw.academic_period_id
             WHERE rw.opens_at <= ? AND rw.closes_at >= ?
             ORDER BY rw.opens_at ASC LIMIT 1',
            [$now, $now]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findNextRegistrationWindow(): ?array
    {
        return $this->db->fetchOne(
            'SELECT rw.*, ap.academic_year, ap.semester
             FROM registration_windows rw
             INNER JOIN academic_periods ap ON ap.id = rw.academic_period_id
             WHERE rw.opens_at > ?
             ORDER BY rw.opens_at ASC LIMIT 1',
            [$this->clock->nowSql()]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findWindowById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM registration_windows WHERE id = ?', [$id]);
    }

    public function paginateWindows(ListQuery $query): Paginator
    {
        $qb = $this->db->table('registration_windows')
            ->select(['registration_windows.*', 'ap.academic_year', 'ap.semester'])
            ->join('academic_periods AS ap', 'ap.id', 'registration_windows.academic_period_id');

        return $query->applyAndPaginate(
            $qb,
            ['ap.academic_year', 'registration_windows.track', 'registration_windows.message'],
            [
                'opens_at' => 'registration_windows.opens_at',
                'closes_at' => 'registration_windows.closes_at',
                'track' => 'registration_windows.track',
            ],
            'registration_windows.opens_at',
            'DESC'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createWindow(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('registration_windows')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateWindow(int $id, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('registration_windows')->where('id', '=', $id)->update($data);
    }
}
