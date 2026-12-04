<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class FileRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('files')->insert($data);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM files WHERE public_id = ? LIMIT 1', [$publicId]);
    }

    public function paginateForStudent(int $studentId, ListQuery $query): Paginator
    {
        $qb = $this->db->table('files')
            ->select(['id', 'public_id', 'student_id', 'entry_type', 'entry_id', 'original_name', 'mime', 'size', 'created_at'])
            ->where('student_id', '=', $studentId);

        return $query->applyAndPaginate(
            $qb,
            ['original_name', 'entry_type'],
            ['original_name' => 'original_name', 'created_at' => 'created_at', 'size' => 'size'],
            'id',
            'DESC'
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForStudent(int $studentId): array
    {
        return $this->db->fetchAll(
            'SELECT id, public_id, student_id, entry_type, entry_id, original_name, mime, size, created_at
             FROM files WHERE student_id = ? ORDER BY entry_type ASC, id DESC',
            [$studentId]
        );
    }

    public function deleteByPublicId(string $publicId): void
    {
        $this->db->execute('DELETE FROM files WHERE public_id = ?', [$publicId]);
    }
}
