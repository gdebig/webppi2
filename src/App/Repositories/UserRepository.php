<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class UserRepository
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
        $user = $this->db->fetchOne(
            'SELECT * FROM users WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );
        if ($user === null) {
            return null;
        }
        $user['roles'] = $this->getRoleSlugs($id);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsernameOrEmail(string $identifier): ?array
    {
        $trimmed = trim($identifier);
        $user = $this->db->fetchOne(
            'SELECT * FROM users WHERE (username = ? OR email = ?) AND deleted_at IS NULL LIMIT 1',
            [$trimmed, strtolower($trimmed)]
        );
        if ($user === null) {
            return null;
        }
        $user['roles'] = $this->getRoleSlugs((int) $user['id']);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmailOrNip(string $email, ?string $nip = null): ?array
    {
        if ($nip !== null && $nip !== '') {
            $user = $this->db->fetchOne(
                'SELECT * FROM users WHERE (email = ? OR nip = ?) AND deleted_at IS NULL LIMIT 1',
                [strtolower($email), $nip]
            );
        } else {
            $user = $this->db->fetchOne(
                'SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1',
                [strtolower($email)]
            );
        }

        if ($user === null) {
            return null;
        }
        $user['roles'] = $this->getRoleSlugs((int) $user['id']);

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByNpm(string $npm): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM users WHERE npm = ? AND deleted_at IS NULL LIMIT 1',
            [$npm]
        );
    }

    /**
     * @return list<string>
     */
    public function getRoleSlugs(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT r.slug FROM roles r
             INNER JOIN role_user ru ON ru.role_id = r.id
             WHERE ru.user_id = ?
             ORDER BY r.`rank` DESC, r.slug ASC',
            [$userId]
        );

        return array_values(array_map(static fn (array $r): string => (string) $r['slug'], $rows));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allRoles(): array
    {
        return $this->db->fetchAll('SELECT * FROM roles ORDER BY `rank` DESC, slug ASC');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $data['created_at'] ?? $now;
        $data['updated_at'] = $data['updated_at'] ?? $now;

        return $this->db->table('users')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('users')->where('id', '=', $id)->update($data);
    }

    public function softDelete(int $id): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('users')->where('id', '=', $id)->update([
            'deleted_at' => $now,
            'status' => 'inactive',
            'updated_at' => $now,
        ]);
    }

    public function attachRole(int $userId, string $roleSlug): void
    {
        $role = $this->db->fetchOne('SELECT id FROM roles WHERE slug = ?', [$roleSlug]);
        if ($role === null) {
            return;
        }
        $now = $this->clock->nowSql();
        $this->db->table('role_user')->upsert([
            'user_id' => $userId,
            'role_id' => (int) $role['id'],
            'created_at' => $now,
            'updated_at' => $now,
        ], ['updated_at']);
    }

    /**
     * @param list<string> $roleSlugs
     */
    public function syncRoles(int $userId, array $roleSlugs): void
    {
        $this->db->transaction(function (Connection $conn) use ($userId, $roleSlugs): void {
            $conn->execute('DELETE FROM role_user WHERE user_id = ?', [$userId]);
            foreach (array_unique($roleSlugs) as $slug) {
                $this->attachRole($userId, $slug);
            }
        });
    }

    /**
     * @param array<string, mixed> $preferences
     */
    public function savePreferences(int $userId, array $preferences): void
    {
        $this->update($userId, [
            'preferences' => json_encode($preferences, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPreferences(int $userId): array
    {
        $raw = $this->db->fetchColumn('SELECT preferences FROM users WHERE id = ?', [$userId]);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (\JsonException) {
            return [];
        }
    }

    public function createToken(int $userId, string $type, string $plainToken, int $ttlMinutes = 60): void
    {
        $now = $this->clock->now();
        $this->db->table('user_tokens')->insert([
            'user_id' => $userId,
            'type' => $type,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => $now->modify('+' . $ttlMinutes . ' minutes')->format('Y-m-d H:i:s'),
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findValidToken(string $type, string $plainToken): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM user_tokens
             WHERE type = ? AND token_hash = ? AND used_at IS NULL AND expires_at >= ?
             LIMIT 1',
            [$type, hash('sha256', $plainToken), $this->clock->nowSql()]
        );
    }

    public function markTokenUsed(int $tokenId): void
    {
        $this->db->execute(
            'UPDATE user_tokens SET used_at = ? WHERE id = ?',
            [$this->clock->nowSql(), $tokenId]
        );
    }

    public function paginateUsers(ListQuery $query): Paginator
    {
        $qb = $this->db->table('users')
            ->select(['users.id', 'users.name', 'users.username', 'users.email', 'users.npm', 'users.nip', 'users.unit', 'users.status', 'users.created_at'])
            ->whereNull('users.deleted_at');

        if (isset($query->filters['status'])) {
            $qb->where('users.status', '=', $query->filters['status']);
        }
        if (isset($query->filters['role'])) {
            $qb->join('role_user AS ru', 'ru.user_id', 'users.id')
                ->join('roles AS r', 'r.id', 'ru.role_id')
                ->where('r.slug', '=', $query->filters['role']);
        }

        $paginator = $query->applyAndPaginate(
            $qb,
            ['users.name', 'users.username', 'users.email', 'users.npm', 'users.nip'],
            [
                'name' => 'users.name',
                'username' => 'users.username',
                'email' => 'users.email',
                'status' => 'users.status',
                'created_at' => 'users.created_at',
            ],
            'users.id',
            'DESC'
        );

        $enriched = [];
        foreach ($paginator->items as $row) {
            $row['roles'] = $this->getRoleSlugs((int) $row['id']);
            $enriched[] = $row;
        }

        return new Paginator($enriched, $paginator->total, $paginator->perPage, $paginator->currentPage);
    }

    public function paginateLecturers(ListQuery $query, ?int $periodId = null): Paginator
    {
        $qb = $this->db->table('users')
            ->select(['users.id', 'users.name', 'users.nip', 'users.email', 'users.unit', 'users.status'])
            ->join('role_user AS ru', 'ru.user_id', 'users.id')
            ->join('roles AS r', 'r.id', 'ru.role_id')
            ->where('r.slug', '=', 'dosen')
            ->whereNull('users.deleted_at');

        $paginator = $query->applyAndPaginate(
            $qb,
            ['users.name', 'users.nip', 'users.email', 'users.unit'],
            [
                'name' => 'users.name',
                'nip' => 'users.nip',
                'email' => 'users.email',
                'unit' => 'users.unit',
            ],
            'users.name',
            'ASC'
        );

        $items = [];
        foreach ($paginator->items as $row) {
            $dosenId = (int) $row['id'];
            $params = [$dosenId];
            $periodSql = '';
            if ($periodId !== null) {
                $periodSql = ' AND a.academic_period_id = ?';
                $params[] = $periodId;
            }

            $stats = $this->db->fetchOne(
                'SELECT
                    SUM(CASE WHEN a.role = "pembimbing" THEN 1 ELSE 0 END) AS pembimbing_count,
                    SUM(CASE WHEN a.role = "penilai" THEN 1 ELSE 0 END) AS penilai_count,
                    SUM(CASE WHEN sub.status = "submitted" THEN 1 ELSE 0 END) AS submitted_count,
                    COUNT(a.id) AS total_assignments
                 FROM assignments a
                 LEFT JOIN assessment_submissions sub ON sub.assignment_id = a.id
                 WHERE a.dosen_id = ? AND a.is_active = 1' . $periodSql,
                $params
            );

            $row['pembimbing_count'] = (int) ($stats['pembimbing_count'] ?? 0);
            $row['penilai_count'] = (int) ($stats['penilai_count'] ?? 0);
            $row['submitted_count'] = (int) ($stats['submitted_count'] ?? 0);
            $row['total_assignments'] = (int) ($stats['total_assignments'] ?? 0);
            $items[] = $row;
        }

        return new Paginator($items, $paginator->total, $paginator->perPage, $paginator->currentPage);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActiveLecturers(): array
    {
        return $this->db->fetchAll(
            'SELECT u.id, u.name, u.nip, u.email
             FROM users u
             INNER JOIN role_user ru ON ru.user_id = u.id
             INNER JOIN roles r ON r.id = ru.role_id
             WHERE r.slug = ? AND u.status = ? AND u.deleted_at IS NULL
             ORDER BY u.name ASC',
            ['dosen', 'active']
        );
    }
}
