<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class GradeScaleSeeder
{
    public function run(Connection $conn): void
    {
        $existing = (int) $conn->fetchColumn('SELECT COUNT(*) FROM grade_scales WHERE academic_period_id IS NULL');
        if ($existing > 0) {
            return;
        }

        // PENDING-DECISION: PRD 9.2 — Tabel huruf mutu skala 1–64 (usulan awal = batas lama × 4)
        $scales = [
            ['C', 10.96, 1],
            ['C+', 17.60, 2],
            ['B-', 24.96, 3],
            ['B', 31.60, 4],
            ['B+', 38.96, 5],
            ['A-', 45.60, 6],
            ['A', 64.00, 7],
        ];

        foreach ($scales as [$letter, $upper, $sort]) {
            $conn->table('grade_scales')->insert([
                'academic_period_id' => null,
                'letter' => $letter,
                'upper_bound' => $upper,
                'sort_order' => $sort,
            ]);
        }
    }
}
