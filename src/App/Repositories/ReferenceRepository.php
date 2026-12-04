<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class ReferenceRepository
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $groupCache = [];

    /** @var list<array<string, mixed>>|null */
    private ?array $competenciesCache = null;

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    public function clearCache(): void
    {
        $this->groupCache = [];
        $this->competenciesCache = null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function optionsByGroup(string $group): array
    {
        if (!isset($this->groupCache[$group])) {
            $this->groupCache[$group] = $this->db->fetchAll(
                'SELECT * FROM ref_options WHERE option_group = ? AND is_active = 1 ORDER BY sort_order ASC, id ASC',
                [$group]
            );
        }

        return $this->groupCache[$group];
    }

    /**
     * @return list<string>
     */
    public function allowedCodes(string $group): array
    {
        $rows = $this->optionsByGroup($group);

        return array_values(array_map(static fn (array $r): string => (string) $r['code'], $rows));
    }

    /**
     * @return array<string, string>
     */
    public function labelMap(string $group): array
    {
        $map = [];
        foreach ($this->optionsByGroup($group) as $row) {
            $map[(string) $row['code']] = (string) $row['label'];
        }

        return $map;
    }

    public function paginateRefOptions(ListQuery $query): Paginator
    {
        $qb = $this->db->table('ref_options');
        if (isset($query->filters['option_group'])) {
            $qb->where('option_group', '=', $query->filters['option_group']);
        }

        return $query->applyAndPaginate(
            $qb,
            ['option_group', 'code', 'label'],
            [
                'option_group' => 'option_group',
                'code' => 'code',
                'label' => 'label',
                'sort_order' => 'sort_order',
            ],
            'option_group',
            'ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRefOptionById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ref_options WHERE id = ?', [$id]);
    }

    /**
     * @return list<string>
     */
    public function distinctGroups(): array
    {
        $rows = $this->db->fetchAll('SELECT DISTINCT option_group FROM ref_options ORDER BY option_group ASC');

        return array_values(array_map(static fn (array $r): string => (string) $r['option_group'], $rows));
    }

    public function existsGroupCode(string $group, string $code, ?int $ignoreId = null): bool
    {
        if ($ignoreId !== null) {
            return (int) $this->db->fetchColumn(
                'SELECT COUNT(*) FROM ref_options WHERE option_group = ? AND code = ? AND id != ?',
                [$group, $code, $ignoreId]
            ) > 0;
        }

        return (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM ref_options WHERE option_group = ? AND code = ?',
            [$group, $code]
        ) > 0;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveRefOption(array $data): int
    {
        $now = $this->clock->nowSql();
        $this->groupCache = [];
        if (isset($data['id']) && (int) $data['id'] > 0) {
            $id = (int) $data['id'];
            unset($data['id']);
            $data['updated_at'] = $now;
            $this->db->table('ref_options')->where('id', '=', $id)->update($data);

            return $id;
        }
        $data['created_at'] = $now;
        $data['updated_at'] = $now;

        return $this->db->table('ref_options')->insert($data);
    }

    public function deleteRefOption(int $id): void
    {
        $this->db->execute('DELETE FROM ref_options WHERE id = ?', [$id]);
        $this->groupCache = [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allCompetencies(): array
    {
        if ($this->competenciesCache === null) {
            $this->competenciesCache = $this->db->fetchAll(
                'SELECT * FROM competencies WHERE is_active = 1 ORDER BY code ASC'
            );
        }

        return $this->competenciesCache;
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    public function validCompetencyIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $clean = array_values(array_unique(array_map('intval', $ids)));
        $rows = $this->db->table('competencies')
            ->select(['id'])
            ->whereIn('id', $clean)
            ->where('is_active', '=', 1)
            ->get();

        return array_values(array_map(static fn (array $r): int => (int) $r['id'], $rows));
    }
}
