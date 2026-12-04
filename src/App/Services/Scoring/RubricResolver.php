<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use App\Repositories\RubricRepository;

final class RubricResolver
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $rulesCache = [];

    private ?int $cachedVersionId = null;

    public function __construct(
        private readonly RubricRepository $rubrics,
    ) {
    }

    public function currentVersionId(): int
    {
        if ($this->cachedVersionId === null) {
            $ver = $this->rubrics->currentVersion();
            $this->cachedVersionId = $ver !== null ? (int) $ver['id'] : 0;
        }

        return $this->cachedVersionId;
    }

    public function clearCache(): void
    {
        $this->rulesCache = [];
        $this->cachedVersionId = null;
    }

    /**
     * Menghitung skor usulan {p, q, r} dan penjelasan dari tabel `rubric_rules` versi aktif.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $studentContext (is_pii_member, org_count, lang_count)
     * @return array{p: int, q: int, r: int, t: int, explanations: array{P: string, Q: string, R: string}}
     */
    public function suggest(string $formCode, array $entry, array $studentContext = []): array
    {
        $versionId = $this->currentVersionId();
        $rules = $this->getRules($versionId, $formCode);
        $merged = array_merge($entry, $studentContext);

        $scores = ['P' => 1, 'Q' => 1, 'R' => 1];
        $explanations = ['P' => 'Default', 'Q' => 'Default', 'R' => 'Default'];

        foreach (['P', 'Q', 'R'] as $factor) {
            foreach ($rules as $rule) {
                if ((string) $rule['factor'] !== $factor) {
                    continue;
                }

                if ($this->ruleMatches($rule, $merged)) {
                    $scores[$factor] = max(1, min(4, (int) $rule['score']));
                    $explanations[$factor] = (string) $rule['explanation'];
                    break;
                }
            }
        }

        return [
            'p' => $scores['P'],
            'q' => $scores['Q'],
            'r' => $scores['R'],
            't' => $scores['P'] * $scores['Q'] * $scores['R'],
            'explanations' => $explanations,
        ];
    }

    /**
     * Mengembalikan daftar opsi rubrik per faktor untuk ditampilkan pada tooltip/select dosen.
     *
     * @return array{P: list<array<string, mixed>>, Q: list<array<string, mixed>>, R: list<array<string, mixed>>, T: list<array<string, mixed>>}
     */
    public function factorOptions(string $formCode): array
    {
        $rules = $this->getRules($this->currentVersionId(), $formCode);
        $grouped = ['P' => [], 'Q' => [], 'R' => [], 'T' => []];
        foreach ($rules as $r) {
            $f = (string) $r['factor'];
            if (isset($grouped[$f])) {
                $grouped[$f][] = $r;
            }
        }

        return $grouped;
    }

    /**
     * Validasi rentang rubrik T langsung untuk II.1 & II.2 (FR-SCORE-04):
     * Sangat baik = 64, Baik = 50–63, Sedang = 35–49, Kurang = 1–34.
     */
    public function isValidDirectScore(string $level, int $t): bool
    {
        return match ($level) {
            'sangat_baik' => $t === 64,
            'baik' => $t >= 50 && $t <= 63,
            'sedang' => $t >= 35 && $t <= 49,
            'kurang' => $t >= 1 && $t <= 34,
            default => false,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRules(int $versionId, string $formCode): array
    {
        $cacheKey = $versionId . ':' . $formCode;
        if (!isset($this->rulesCache[$cacheKey])) {
            $this->rulesCache[$cacheKey] = $versionId > 0
                ? $this->rubrics->rulesForForm($versionId, $formCode)
                : [];
        }

        return $this->rulesCache[$cacheKey];
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $data
     */
    private function ruleMatches(array $rule, array $data): bool
    {
        $field = (string) $rule['source_field'];
        if ($field === 'constant') {
            return true;
        }

        if (!array_key_exists($field, $data) || $data[$field] === null) {
            return false;
        }

        $value = $data[$field];

        if ($rule['match_value'] !== null && $rule['match_value'] !== '') {
            return strtolower((string) $value) === strtolower((string) $rule['match_value']);
        }

        if ($rule['range_min'] !== null || $rule['range_max'] !== null) {
            if (!is_numeric($value)) {
                return false;
            }
            $num = (float) $value;
            $minOk = $rule['range_min'] === null || $num >= (float) $rule['range_min'];
            $maxOk = $rule['range_max'] === null || $num <= (float) $rule['range_max'];

            return $minOk && $maxOk;
        }

        return false;
    }
}
