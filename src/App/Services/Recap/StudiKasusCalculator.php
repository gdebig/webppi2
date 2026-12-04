<?php

declare(strict_types=1);

namespace App\Services\Recap;

use App\Repositories\SettingRepository;

final class StudiKasusCalculator
{
    public function __construct(
        private readonly SettingRepository $settings,
    ) {
    }

    /**
     * Menghitung nilai Studi Kasus dari komponennya dengan bobot dari tabel `settings` (FR-RECAP-04).
     * Komponen:
     * - portfolio: rata-rata T butir dokumen 1–6 (non-V.4)
     * - innovation: rata-rata T butir V.4 Inovasi/Paten
     * - pk: nilai Praktik Keinsinyuran
     * Jika salah satu komponen opsional null, bobot dinormalisasi otomatis pada komponen yang tersedia.
     *
     * @return array{value: ?float, breakdown: array<string, mixed>, weights: array{portfolio: float, innovation: float, pk: float}}
     */
    public function calculate(?float $portfolioAvg, ?float $innovationAvg, ?float $pkScore): array
    {
        $rawWeights = $this->settings->get('studikasus.weights', [
            'portfolio' => 0.60,
            'innovation' => 0.20,
            'pk' => 0.20,
        ]);

        $weights = [
            'portfolio' => is_array($rawWeights) && is_numeric($rawWeights['portfolio'] ?? null) ? (float) $rawWeights['portfolio'] : 0.60,
            'innovation' => is_array($rawWeights) && is_numeric($rawWeights['innovation'] ?? null) ? (float) $rawWeights['innovation'] : 0.20,
            'pk' => is_array($rawWeights) && is_numeric($rawWeights['pk'] ?? null) ? (float) $rawWeights['pk'] : 0.20,
        ];

        $components = [
            'portfolio' => $portfolioAvg,
            'innovation' => $innovationAvg,
            'pk' => $pkScore,
        ];

        $activeWeightSum = 0.0;
        $weightedSum = 0.0;
        foreach ($components as $key => $val) {
            if ($val !== null && $weights[$key] > 0.0) {
                $activeWeightSum += $weights[$key];
                $weightedSum += $val * $weights[$key];
            }
        }

        $value = $activeWeightSum > 0.0 ? round($weightedSum / $activeWeightSum, 2) : null;

        return [
            'value' => $value,
            'breakdown' => $components,
            'weights' => $weights,
        ];
    }
}
