<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class StudentImportRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createImport(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('student_imports')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateImport(int $importId, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('student_imports')->where('id', '=', $importId)->update($data);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findImport(int $importId): ?array
    {
        return $this->db->fetchOne(
            'SELECT si.*, u.name AS importer_name
             FROM student_imports si
             INNER JOIN users u ON u.id = si.imported_by
             WHERE si.id = ?',
            [$importId]
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>|null $errors
     */
    public function addRow(int $importId, int $rowNumber, string $actionType, array $payload, ?array $errors = null): int
    {
        $now = $this->clock->nowSql();

        return $this->db->table('student_import_rows')->insert([
            'import_id' => $importId,
            'line_number' => $rowNumber,
            'action_type' => $actionType,
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'errors_json' => $errors !== null ? json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rowsByImport(int $importId, ?string $actionType = null): array
    {
        $sql = 'SELECT * FROM student_import_rows WHERE import_id = ?';
        $bindings = [$importId];
        if ($actionType !== null) {
            $sql .= ' AND action_type = ?';
            $bindings[] = $actionType;
        }
        $sql .= ' ORDER BY line_number ASC';

        $rows = $this->db->fetchAll($sql, $bindings);
        foreach ($rows as &$row) {
            $row['payload'] = json_decode((string) $row['payload_json'], true) ?: [];
            $row['errors'] = is_string($row['errors_json'] ?? null)
                ? (json_decode($row['errors_json'], true) ?: [])
                : [];
        }

        return $rows;
    }

    public function markRowProcessed(int $rowId): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('student_import_rows')->where('id', '=', $rowId)->update([
            'processed_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function paginateImports(ListQuery $query): Paginator
    {
        $qb = $this->db->table('student_imports')
            ->select(['student_imports.*', 'u.name AS importer_name'])
            ->join('users AS u', 'u.id', 'student_imports.imported_by');

        return $query->applyAndPaginate(
            $qb,
            ['student_imports.original_name', 'u.name', 'student_imports.status'],
            ['created_at' => 'student_imports.created_at', 'status' => 'student_imports.status'],
            'student_imports.id',
            'DESC'
        );
    }
}
