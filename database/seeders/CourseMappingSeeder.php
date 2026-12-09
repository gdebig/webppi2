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

        $profPatterns = ['W.1.1%', 'W.2.2%'];
        $etikPatterns = ['W.1.2%'];
        // Sesuai "2024 - Mapping Mata Kuliah (2) FAIR.txt" (W1.3; W1.4 + baris 23)
        $k3llPatterns = [
            'W.1.3%',
            'W.1.4%',
            'W.2%',
            'W.3.1.5',
            'W.4.5.8',
            'W.4.5.9',
            'P.8.3.6',
            'P.9.1.4',
            'P.9.1.5',
            'P.9.4.1',
            'P.9.4.2',
            'P.9.4.6',
            'P.10.2.1',
            'P.11.1.2',
            'P.11.3%',
        ];
        // Sesuai "2024 - Mapping Mata Kuliah (2) FAIR.txt" (W4.4; W4.5)
        $semPatterns = ['W.4.4%', 'W.4.5%'];
        // Sesuai "2024 - Mapping Mata Kuliah (2) FAIR.txt" (W2.1; W2.3-6; W3.1-6; W4.1-3)
        $skPatterns = [
            'W.2.1%',
            'W.2.3%',
            'W.2.4%',
            'W.2.5%',
            'W.2.6%',
            'W.3.%',
            'W.4.1%',
            'W.4.2%',
            'W.4.3%',
        ];

        // PENDING-DECISION: PRD 9.7 — Pemetaan kompetensi K3LL dan Profesionalisme mengikuti 2024 Mapping Mata Kuliah FAIR (dapat diubah Super Admin)
        // PENDING-DECISION: PRD 9.8 — Persetujuan isian peran di form V.3 (hanya peran pemateri dengan W.4.4/W.4.5 masuk SEM)
        $mappings = [
            // ETIK (kodeetik: W1.2): II.1, II.2 (semua entri), I.3, I.4, I.6
            ['ETIK', '2.1', null, 1, null],
            ['ETIK', '2.2', null, 1, null],
            ['ETIK', '1.3', $etikPatterns, 0, null],
            ['ETIK', '1.4', $etikPatterns, 0, null],
            ['ETIK', '1.6', $etikPatterns, 0, null],

            // PROF (profesi: W1.1; W.2.2): I.2, I.3, I.4, I.5, I.6, III, IV, V.3
            ['PROF', '1.2', $profPatterns, 0, null],
            ['PROF', '1.3', $profPatterns, 0, null],
            ['PROF', '1.4', $profPatterns, 0, null],
            ['PROF', '1.5', $profPatterns, 0, null],
            ['PROF', '1.6', $profPatterns, 0, null],
            ['PROF', '3', $profPatterns, 0, null],
            ['PROF', '4', $profPatterns, 0, null],
            ['PROF', '5.3', $profPatterns, 0, null],

            // K3LL (K3LH: W1.3; W1.4 + kode spesifik K3LL): I.3, I.4, I.6, III (satu pemetaan bersama untuk Pembimbing & Penilai)
            ['K3LL', '1.3', $k3llPatterns, 0, null],
            ['K3LL', '1.4', $k3llPatterns, 0, null],
            ['K3LL', '1.6', $k3llPatterns, 0, null],
            ['K3LL', '3', $k3llPatterns, 0, null],

            // SEM (Seminar: W4.4; W4.5): I.5, I.6, III, IV, V.1, V.2, VI (+ V.3 khusus pemateri dengan W4.4/W4.5)
            ['SEM', '1.5', $semPatterns, 0, null],
            ['SEM', '1.6', $semPatterns, 0, null],
            ['SEM', '3', $semPatterns, 0, null],
            ['SEM', '4', $semPatterns, 0, null],
            ['SEM', '5.1', $semPatterns, 0, null],
            ['SEM', '5.2', $semPatterns, 0, null],
            ['SEM', '5.3', $semPatterns, 0, ['role_code' => 'pemateri']],
            ['SEM', '6', $semPatterns, 0, null],

            // SK (Studi Kasus: W2.1; W2.3-6; W3.1-6; W4.1-3): I.2, I.5, I.6, III, IV, V.1, V.2, V.3, VI (+ V.4 Inovasi untuk komponen StudiKasusCalculator)
            ['SK', '1.2', $skPatterns, 0, null],
            ['SK', '1.5', $skPatterns, 0, null],
            ['SK', '1.6', $skPatterns, 0, null],
            ['SK', '3', $skPatterns, 0, null],
            ['SK', '4', $skPatterns, 0, null],
            ['SK', '5.1', $skPatterns, 0, null],
            ['SK', '5.2', $skPatterns, 0, null],
            ['SK', '5.3', $skPatterns, 0, null],
            ['SK', '5.4', null, 1, null],
            ['SK', '6', $skPatterns, 0, null],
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
