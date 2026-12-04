<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class CourseMappingSeeder
{
    public function run(Connection $conn): void
    {
        $existing = (int) $conn->fetchColumn('SELECT COUNT(*) FROM course_mappings');
        if ($existing > 0) {
            return;
        }

        $courseMap = [];
        foreach ($conn->fetchAll('SELECT id, code FROM courses') as $row) {
            $courseMap[(string) $row['code']] = (int) $row['id'];
        }

        // PENDING-DECISION: PRD 9.7 — Daftar akhir kode kompetensi untuk K3LL dan Profesionalisme
        // PENDING-DECISION: PRD 9.8 — Persetujuan isian peran di form V.3 (hanya peran pemateri masuk SEM)
        $mappings = [
            // PROF: I.2–I.6, III, IV dengan kompetensi W.1.1* atau W.2.2*
            ['PROF', '1.2', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '1.3', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '1.4', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '1.5', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '1.6', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '3', ['W.1.1%', 'W.2.2%'], 0, null],
            ['PROF', '4', ['W.1.1%', 'W.2.2%'], 0, null],

            // ETIK: II.1 dan II.2 (semua entri), serta I.3, I.4, I.6 dengan W.1.2*
            ['ETIK', '2.1', null, 1, null],
            ['ETIK', '2.2', null, 1, null],
            ['ETIK', '1.3', ['W.1.2%'], 0, null],
            ['ETIK', '1.4', ['W.1.2%'], 0, null],
            ['ETIK', '1.6', ['W.1.2%'], 0, null],

            // K3LL: I.3, I.4, I.6, III dengan kompetensi K3LL (satu pemetaan bersama untuk Pembimbing & Penilai)
            ['K3LL', '1.3', ['W.1.3%', 'W.1.4%', 'W.3.1.5', 'W.4.5.8', 'W.4.5.9', 'P.8.3.6', 'P.9.1%', 'P.9.4%', 'P.10.2.1', 'P.11.%'], 0, null],
            ['K3LL', '1.4', ['W.1.3%', 'W.1.4%', 'W.3.1.5', 'W.4.5.8', 'W.4.5.9', 'P.8.3.6', 'P.9.1%', 'P.9.4%', 'P.10.2.1', 'P.11.%'], 0, null],
            ['K3LL', '1.6', ['W.1.3%', 'W.1.4%', 'W.3.1.5', 'W.4.5.8', 'W.4.5.9', 'P.8.3.6', 'P.9.1%', 'P.9.4%', 'P.10.2.1', 'P.11.%'], 0, null],
            ['K3LL', '3', ['W.1.3%', 'W.1.4%', 'W.3.1.5', 'W.4.5.8', 'W.4.5.9', 'P.8.3.6', 'P.9.1%', 'P.9.4%', 'P.10.2.1', 'P.11.%'], 0, null],

            // SEM: V.1, V.2 (semua entri), dan V.3 hanya dengan role_code = pemateri
            ['SEM', '5.1', null, 1, null],
            ['SEM', '5.2', null, 1, null],
            ['SEM', '5.3', null, 1, ['role_code' => 'pemateri']],

            // SK (Studi Kasus): gabungan portofolio (I.2, I.3, I.5, I.6, III, IV, V.1–V.3, VI) + V.4 Inovasi (semua entri)
            ['SK', '1.2', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '1.3', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '1.5', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '1.6', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '3', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '4', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '5.1', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '5.2', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '5.3', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
            ['SK', '5.4', null, 1, null],
            ['SK', '6', ['W.2.%', 'W.3.%', 'W.4.%'], 0, null],
        ];

        foreach ($mappings as [$courseCode, $formCode, $patterns, $allEntries, $extra]) {
            if (!isset($courseMap[$courseCode])) {
                continue;
            }
            $conn->table('course_mappings')->insert([
                'course_id' => $courseMap[$courseCode],
                'form_code' => $formCode,
                'competency_patterns' => $patterns !== null ? json_encode($patterns, JSON_THROW_ON_ERROR) : null,
                'all_entries' => $allEntries,
                'extra_condition' => $extra !== null ? json_encode($extra, JSON_THROW_ON_ERROR) : null,
                'is_active' => 1,
            ]);
        }
    }
}
