<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class RefOptionSeeder
{
    public function run(Connection $conn): void
    {
        $groups = [
            'edu_degree' => [
                ['d3', 'Diploma 3 (D3)'],
                ['d4', 'Diploma 4 (D4)'],
                ['s1', 'Sarjana (S1)'],
                ['ir', 'Insinyur (Ir.)'],
                ['s2', 'Magister (S2)'],
                ['s3', 'Doktor (S3)'],
            ],
            'org_type' => [
                ['pii', 'Persatuan Insinyur Indonesia (PII)'],
                ['ins', 'Organisasi Keinsinyuran Non-PII'],
                ['non', 'Organisasi Non-Keinsinyuran'],
            ],
            'org_duration' => [
                ['sd5', '1 – 5 tahun'],
                ['smp10', '6 – 10 tahun'],
                ['smp15', '11 – 15 tahun'],
                ['lbh15', '> 15 tahun'],
            ],
            'org_position' => [
                ['anggota', 'Anggota Biasa'],
                ['pengurus', 'Pengurus'],
                ['pimpinan', 'Pimpinan / Ketua'],
            ],
            'org_level' => [
                ['lokal', 'Lokal'],
                ['nasional', 'Nasional'],
                ['regional', 'Regional'],
                ['internasional', 'Internasional'],
            ],
            'org_scope' => [
                ['aso', 'Asosiasi Profesi'],
                ['pem', 'Pemerintahan'],
                ['pen', 'Pendidikan'],
                ['neg', 'BUMN / Lembaga Negara'],
                ['swa', 'Swasta / Industri'],
                ['mas', 'Kemasyarakatan'],
                ['lai', 'Lainnya'],
            ],
            'award_level' => [
                ['muda', 'Muda / Pemula'],
                ['madya', 'Madya'],
                ['utama', 'Utama'],
            ],
            'institute_level' => [
                ['lokal', 'Lokal'],
                ['nasional', 'Nasional'],
                ['regional', 'Regional'],
                ['internasional', 'Internasional'],
            ],
            'training_hours' => [
                ['sd36', 's/d 36 jam'],
                ['smp100', '37 – 100 jam'],
                ['smp240', '101 – 240 jam'],
                ['lbh240', '> 240 jam'],
            ],
            'training_level' => [
                ['dasar', 'Dasar'],
                ['lanjut', 'Lanjut'],
            ],
            'qual_duration' => [
                ['smp3', '1 – 3 tahun'],
                ['smp7', '4 – 7 tahun'],
                ['smp10', '8 – 10 tahun'],
                ['lbh10', '> 10 tahun'],
            ],
            'qual_position' => [
                ['anggota', 'Anggota / Staf / Dosen'],
                ['supervisor', 'Supervisor / Site Engineer / Ka. Lab'],
                ['direktur', 'Direktur / Ketua Tim / Dekan'],
                ['pengarah', 'Pengarah / Penasihat / Adviser'],
            ],
            'qual_project_value' => [
                ['sd1m', '≤ US$ 1 juta (atau setara)'],
                ['1m_5m', '> US$ 1 juta s/d US$ 5 juta'],
                ['5m_10m', '> US$ 5 juta s/d US$ 10 juta'],
                ['lbh10m', '> US$ 10 juta'],
            ],
            'qual_hr' => [
                ['sedikit', 'Sedikit (< 10 orang)'],
                ['sedang', 'Sedang (10 – 50 orang)'],
                ['banyak', 'Banyak (51 – 100 orang)'],
                ['sangat_banyak', 'Sangat Banyak (> 100 orang)'],
            ],
            'difficulty_level' => [
                ['rendah', 'Rendah'],
                ['sedang', 'Sedang'],
                ['tinggi', 'Tinggi'],
                ['sangat_tinggi', 'Sangat Tinggi'],
            ],
            'teach_period' => [
                ['smp9', '1 – 9 tahun'],
                ['smp14', '10 – 14 tahun'],
                ['smp19', '15 – 19 tahun'],
                ['lbh19', '≥ 20 tahun'],
            ],
            'teach_position' => [
                ['pengajar', 'Staf Pengajar / Dosen'],
                ['pimpinan', 'Pimpinan / Koordinator / Dekan'],
            ],
            'teach_sks' => [
                ['sks1', '1 SKS'],
                ['sks2_3', '2 – 3 SKS'],
                ['sks4', '≥ 4 SKS'],
            ],
            'pub_level' => [
                ['lokal', 'Lokal'],
                ['nasional', 'Nasional'],
                ['regional', 'Regional'],
                ['internasional', 'Internasional'],
            ],
            'seminar_level' => [
                ['lokal', 'Lokal'],
                ['nasional', 'Nasional'],
                ['internasional', 'Internasional'],
                ['keynote', 'Undangan / Keynote Speaker'],
            ],
            // PENDING-DECISION: PRD 9.8 — Persetujuan isian peran di form V.3
            'seminar_role' => [
                ['peserta', 'Peserta'],
                ['pemateri', 'Pemateri / Narasumber'],
            ],
            'lang_type' => [
                ['daerah', 'Bahasa Daerah'],
                ['nasional', 'Bahasa Nasional'],
                ['asing', 'Bahasa Asing'],
            ],
            'lang_verbal' => [
                ['pasif', 'Pasif (Tertulis)'],
                ['aktif', 'Aktif (Tertulis & Lisan)'],
            ],
        ];

        foreach ($groups as $group => $items) {
            $sort = 1;
            foreach ($items as [$code, $label]) {
                $conn->table('ref_options')->upsert([
                    'option_group' => $group,
                    'code' => $code,
                    'label' => $label,
                    'sort_order' => $sort++,
                    'is_active' => 1,
                ], ['label', 'sort_order', 'is_active']);
            }
        }
    }
}
