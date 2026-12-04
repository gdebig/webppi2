<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class RubricRepository
{
    private bool $currentLoaded = false;

    /** @var array<string, mixed>|null */
    private ?array $currentVersionCache = null;

    /** @var array<string, list<array<string, mixed>>> */
    private array $rulesCache = [];

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    public function clearCache(): void
    {
        $this->currentLoaded = false;
        $this->currentVersionCache = null;
        $this->rulesCache = [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentVersion(): ?array
    {
        if (!$this->currentLoaded) {
            $this->currentVersionCache = $this->db->fetchOne('SELECT * FROM rubric_versions WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
            $this->currentLoaded = true;
        }

        return $this->currentVersionCache;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allVersions(): array
    {
        return $this->db->fetchAll('SELECT * FROM rubric_versions ORDER BY id DESC');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rulesForForm(int $versionId, string $formCode): array
    {
        $key = $versionId . ':' . $formCode;
        if (!isset($this->rulesCache[$key])) {
            $this->rulesCache[$key] = $this->db->fetchAll(
                'SELECT * FROM rubric_rules
                 WHERE rubric_version_id = ? AND form_code = ?
                 ORDER BY factor ASC, sort_order ASC, id ASC',
                [$versionId, $formCode]
            );
        }

        return $this->rulesCache[$key];
    }

    public function paginateRules(ListQuery $query, ?int $versionId = null): Paginator
    {
        $vid = $versionId ?? (int) (($this->currentVersion()['id'] ?? 0));
        $qb = $this->db->table('rubric_rules')
            ->where('rubric_version_id', '=', $vid);

        if (isset($query->filters['form_code'])) {
            $qb->where('form_code', '=', $query->filters['form_code']);
        }
        if (isset($query->filters['factor'])) {
            $qb->where('factor', '=', $query->filters['factor']);
        }

        return $query->applyAndPaginate(
            $qb,
            ['form_code', 'source_field', 'match_value', 'explanation'],
            ['form_code' => 'form_code', 'factor' => 'factor', 'score' => 'score'],
            'sort_order',
            'ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRuleById(int $ruleId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM rubric_rules WHERE id = ?', [$ruleId]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createRule(array $data): int
    {
        $now = $this->clock->nowSql();
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        $this->rulesCache = [];

        return $this->db->table('rubric_rules')->insert($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateRule(int $ruleId, array $data): void
    {
        $data['updated_at'] = $this->clock->nowSql();
        $this->db->table('rubric_rules')->where('id', '=', $ruleId)->update($data);
        $this->rulesCache = [];
    }

    public function deleteRule(int $ruleId): void
    {
        $this->db->execute('DELETE FROM rubric_rules WHERE id = ?', [$ruleId]);
        $this->rulesCache = [];
    }

    public function createNewVersionFromCurrent(string $name, string $notes = ''): int
    {
        $this->clearCache();
        return $this->db->transaction(function (Connection $conn) use ($name, $notes): int {
            $current = $this->currentVersion();
            $now = $this->clock->nowSql();
            $today = $this->clock->now()->format('Y-m-d');

            $conn->execute('UPDATE rubric_versions SET is_current = 0, updated_at = ?', [$now]);
            $newId = $conn->table('rubric_versions')->insert([
                'name' => $name,
                'effective_from' => $today,
                'is_current' => 1,
                'notes' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($current !== null) {
                $oldRules = $conn->fetchAll(
                    'SELECT form_code, factor, source_field, match_value, range_min, range_max, score, explanation, sort_order
                     FROM rubric_rules WHERE rubric_version_id = ?',
                    [(int) $current['id']]
                );
                foreach ($oldRules as $r) {
                    $r['rubric_version_id'] = $newId;
                    $r['created_at'] = $now;
                    $r['updated_at'] = $now;
                    $conn->table('rubric_rules')->insert($r);
                }
            }

            return $newId;
        });
    }
}
