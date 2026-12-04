<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class RubricSeeder
{
    public function run(Connection $conn): void
    {
        $existing = $conn->fetchOne('SELECT id FROM rubric_versions WHERE name = ?', ['Bakuan PII 2026 v1']);
        if ($existing !== null) {
            return;
        }

        $versionId = $conn->table('rubric_versions')->insert([
            'name' => 'Bakuan PII 2026 v1',
            'effective_from' => '2026-12-03',
            'is_current' => 1,
            'notes' => 'Rubrik standar Bakuan Penilaian Insinyur Profesional PII dengan T = P × Q × R (1–64).',
        ]);

        // Format: [form_code, factor, source_field, match_value, range_min, range_max, score, explanation]
        $rules = [
            // I.2 Pendidikan Formal
            // P: jenjang & usia lulus (atau jenjang langsung)
            ['1.2', 'P', 'degree_code', 'd3', null, null, 1, 'Diploma 3'],
            ['1.2', 'P', 'degree_code', 'd4', null, null, 2, 'Diploma 4'],
            ['1.2', 'P', 'degree_code', 's1', null, null, 2, 'Sarjana (S1)'],
            ['1.2', 'P', 'degree_code', 'ir', null, null, 3, 'Program Profesi Insinyur (Ir.)'],
            ['1.2', 'P', 'degree_code', 's2', null, null, 3, 'Magister (S2)'],
            ['1.2', 'P', 'degree_code', 's3', null, null, 4, 'Doktor (S3)'],
            // Q & R: IPK sesuai Bakuan (tanpa tingkat 4 tambahan)
            ['1.2', 'Q', 'gpa', null, 0.00, 2.99, 2, 'IPK < 3,00'],
            ['1.2', 'Q', 'gpa', null, 3.00, 4.00, 3, 'IPK ≥ 3,00'],
            ['1.2', 'R', 'gpa', null, 0.00, 2.99, 2, 'IPK < 3,00'],
            ['1.2', 'R', 'gpa', null, 3.00, 4.00, 3, 'IPK ≥ 3,00'],

            // I.3 Organisasi Profesi dan Lainnya
            // P: anggota PII = 4; selain itu jumlah organisasi mahasiswa (1–5=1, 6–15=2, 16–20=3, >20=4)
            ['1.3', 'P', 'is_pii_member', '1', null, null, 4, 'Anggota Persatuan Insinyur Indonesia (PII)'],
            ['1.3', 'P', 'org_count', null, 1, 5, 1, '1 – 5 organisasi'],
            ['1.3', 'P', 'org_count', null, 6, 15, 2, '6 – 15 organisasi'],
            ['1.3', 'P', 'org_count', null, 16, 20, 3, '16 – 20 organisasi'],
            ['1.3', 'P', 'org_count', null, 21, 999, 4, '> 20 organisasi'],
            // Q: jabatan
            ['1.3', 'Q', 'position_code', 'anggota', null, null, 2, 'Anggota Biasa'],
            ['1.3', 'Q', 'position_code', 'pengurus', null, null, 3, 'Pengurus'],
            ['1.3', 'Q', 'position_code', 'pimpinan', null, null, 4, 'Pimpinan / Ketua'],
            // R: tingkat organisasi (memperbaiki bug Loc/Lok -> lokal)
            ['1.3', 'R', 'org_level_code', 'lokal', null, null, 1, 'Tingkat Lokal'],
            ['1.3', 'R', 'org_level_code', 'nasional', null, null, 2, 'Tingkat Nasional'],
            ['1.3', 'R', 'org_level_code', 'regional', null, null, 3, 'Tingkat Regional'],
            ['1.3', 'R', 'org_level_code', 'internasional', null, null, 4, 'Tingkat Internasional'],

            // I.4 Tanda Penghargaan
            ['1.4', 'P', 'constant', '1', null, null, 1, '1 poin per tanda penghargaan'],
            ['1.4', 'Q', 'award_level_code', 'muda', null, null, 2, 'Tingkat Muda / Pemula'],
            ['1.4', 'Q', 'award_level_code', 'madya', null, null, 3, 'Tingkat Madya'],
            ['1.4', 'Q', 'award_level_code', 'utama', null, null, 4, 'Tingkat Utama'],
            ['1.4', 'R', 'institute_level_code', 'lokal', null, null, 1, 'Lembaga Lokal'],
            ['1.4', 'R', 'institute_level_code', 'nasional', null, null, 2, 'Lembaga Nasional'],
            ['1.4', 'R', 'institute_level_code', 'regional', null, null, 3, 'Lembaga Regional'],
            ['1.4', 'R', 'institute_level_code', 'internasional', null, null, 4, 'Lembaga Internasional'],

            // I.5 Pendidikan/Pelatihan Teknik dan Manajemen
            ['1.5', 'P', 'hours_code', 'sd36', null, null, 1, 'Pelatihan s/d 36 jam'],
            ['1.5', 'P', 'hours_code', 'smp100', null, null, 2, 'Pelatihan 37 – 100 jam'],
            ['1.5', 'P', 'hours_code', 'smp240', null, null, 3, 'Pelatihan 101 – 240 jam'],
            ['1.5', 'P', 'hours_code', 'lbh240', null, null, 4, 'Pelatihan > 240 jam'],
            ['1.5', 'Q', 'constant', '1', null, null, 2, 'Peserta pelatihan = 2'],
            ['1.5', 'R', 'level_code', 'dasar', null, null, 2, 'Tingkat Dasar'],
            ['1.5', 'R', 'level_code', 'lanjut', null, null, 3, 'Tingkat Lanjut'],

            // I.6 Sertifikat Kompetensi (aturan sama dengan I.5)
            ['1.6', 'P', 'hours_code', 'sd36', null, null, 1, 'Sertifikat s/d 36 jam'],
            ['1.6', 'P', 'hours_code', 'smp100', null, null, 2, 'Sertifikat 37 – 100 jam'],
            ['1.6', 'P', 'hours_code', 'smp240', null, null, 3, 'Sertifikat 101 – 240 jam'],
            ['1.6', 'P', 'hours_code', 'lbh240', null, null, 4, 'Sertifikat > 240 jam'],
            ['1.6', 'Q', 'constant', '1', null, null, 2, 'Pemegang sertifikat = 2'],
            ['1.6', 'R', 'level_code', 'dasar', null, null, 2, 'Tingkat Dasar'],
            ['1.6', 'R', 'level_code', 'lanjut', null, null, 3, 'Tingkat Lanjut'],

            // II.1 Referensi Kode Etik (rubrik T langsung)
            ['2.1', 'T', 'level', 'sangat_baik', 64, 64, 64, 'Sangat baik (64)'],
            ['2.1', 'T', 'level', 'baik', 50, 63, 56, 'Baik (50–63)'],
            ['2.1', 'T', 'level', 'sedang', 35, 49, 42, 'Sedang (35–49)'],
            ['2.1', 'T', 'level', 'kurang', 1, 34, 25, 'Kurang (< 35)'],

            // II.2 Pengertian dan Pendapat tentang Kode Etik (rubrik T langsung)
            ['2.2', 'T', 'level', 'sangat_baik', 64, 64, 64, 'Sangat baik (64)'],
            ['2.2', 'T', 'level', 'baik', 50, 63, 56, 'Baik (50–63)'],
            ['2.2', 'T', 'level', 'sedang', 35, 49, 42, 'Sedang (35–49)'],
            ['2.2', 'T', 'level', 'kurang', 1, 34, 25, 'Kurang (< 35)'],

            // III Kualifikasi Profesional (P: durasi, Q: jabatan, R: nilai proyek/tanggung jawab/SDM)
            ['3', 'P', 'duration_code', 'smp3', null, null, 1, 'Pengalaman 1 – 3 tahun'],
            ['3', 'P', 'duration_code', 'smp7', null, null, 2, 'Pengalaman 4 – 7 tahun'],
            ['3', 'P', 'duration_code', 'smp10', null, null, 3, 'Pengalaman 8 – 10 tahun'],
            ['3', 'P', 'duration_code', 'lbh10', null, null, 4, 'Pengalaman > 10 tahun'],
            ['3', 'Q', 'position_code', 'anggota', null, null, 1, 'Anggota / Staf / Dosen'],
            ['3', 'Q', 'position_code', 'supervisor', null, null, 2, 'Supervisor / Site Engineer / Ka. Lab'],
            ['3', 'Q', 'position_code', 'direktur', null, null, 3, 'Direktur / Ketua Tim / Dekan'],
            ['3', 'Q', 'position_code', 'pengarah', null, null, 4, 'Pengarah / Penasihat / Adviser'],
            ['3', 'R', 'project_value_code', 'sd1m', null, null, 1, 'Nilai proyek ≤ US$ 1 juta'],
            ['3', 'R', 'project_value_code', '1m_5m', null, null, 2, 'Nilai proyek > US$ 1 – 5 juta'],
            ['3', 'R', 'project_value_code', '5m_10m', null, null, 3, 'Nilai proyek > US$ 5 – 10 juta'],
            ['3', 'R', 'project_value_code', 'lbh10m', null, null, 4, 'Nilai proyek > US$ 10 juta'],

            // IV Pengalaman Mengajar
            ['4', 'P', 'period_code', 'smp9', null, null, 1, 'Mengajar 1 – 9 tahun'],
            ['4', 'P', 'period_code', 'smp14', null, null, 2, 'Mengajar 10 – 14 tahun'],
            ['4', 'P', 'period_code', 'smp19', null, null, 3, 'Mengajar 15 – 19 tahun'],
            ['4', 'P', 'period_code', 'lbh19', null, null, 4, 'Mengajar ≥ 20 tahun'],
            ['4', 'Q', 'position_code', 'pengajar', null, null, 2, 'Staf Pengajar / Dosen'],
            ['4', 'Q', 'position_code', 'pimpinan', null, null, 3, 'Pimpinan / Koordinator'],
            ['4', 'R', 'sks_code', 'sks1', null, null, 1, '1 SKS'],
            ['4', 'R', 'sks_code', 'sks2_3', null, null, 2, '2 – 3 SKS'],
            ['4', 'R', 'sks_code', 'sks4', null, null, 3, '≥ 4 SKS'],

            // V.1 Karya Tulis yang Dipublikasikan
            ['5.1', 'P', 'constant', '1', null, null, 1, '1 poin per karya tulis'],
            ['5.1', 'Q', 'media_level_code', 'lokal', null, null, 1, 'Media Lokal'],
            ['5.1', 'Q', 'media_level_code', 'nasional', null, null, 2, 'Media Nasional'],
            ['5.1', 'Q', 'media_level_code', 'regional', null, null, 3, 'Media Regional'],
            ['5.1', 'Q', 'media_level_code', 'internasional', null, null, 4, 'Media Internasional'],
            ['5.1', 'R', 'difficulty_code', 'rendah', null, null, 1, 'Kesulitan & manfaat rendah'],
            ['5.1', 'R', 'difficulty_code', 'sedang', null, null, 2, 'Kesulitan & manfaat sedang'],
            ['5.1', 'R', 'difficulty_code', 'tinggi', null, null, 3, 'Kesulitan & manfaat tinggi'],
            ['5.1', 'R', 'difficulty_code', 'sangat_tinggi', null, null, 4, 'Kesulitan & manfaat sangat tinggi'],

            // V.2 Makalah yang Disajikan (Keynote = 4 sesuai Bakuan PII)
            ['5.2', 'P', 'constant', '1', null, null, 1, '1 poin per makalah'],
            ['5.2', 'Q', 'level_code', 'lokal', null, null, 1, 'Seminar Lokal'],
            ['5.2', 'Q', 'level_code', 'nasional', null, null, 2, 'Seminar Nasional'],
            ['5.2', 'Q', 'level_code', 'internasional', null, null, 3, 'Seminar Internasional'],
            ['5.2', 'Q', 'level_code', 'keynote', null, null, 4, 'Undangan / Keynote Speaker'],
            ['5.2', 'R', 'difficulty_code', 'rendah', null, null, 1, 'Kesulitan & manfaat rendah'],
            ['5.2', 'R', 'difficulty_code', 'sedang', null, null, 2, 'Kesulitan & manfaat sedang'],
            ['5.2', 'R', 'difficulty_code', 'tinggi', null, null, 3, 'Kesulitan & manfaat tinggi'],
            ['5.2', 'R', 'difficulty_code', 'sangat_tinggi', null, null, 4, 'Kesulitan & manfaat sangat tinggi'],

            // V.3 Seminar / Lokakarya yang Diikuti
            ['5.3', 'P', 'constant', '1', null, null, 1, '1 poin per seminar/lokakarya'],
            ['5.3', 'Q', 'level_code', 'lokal', null, null, 1, 'Seminar Lokal'],
            ['5.3', 'Q', 'level_code', 'nasional', null, null, 2, 'Seminar Nasional'],
            ['5.3', 'Q', 'level_code', 'internasional', null, null, 3, 'Seminar Internasional'],
            ['5.3', 'Q', 'level_code', 'keynote', null, null, 4, 'Undangan / Keynote Speaker'],
            ['5.3', 'R', 'difficulty_code', 'rendah', null, null, 1, 'Kesulitan & manfaat rendah'],
            ['5.3', 'R', 'difficulty_code', 'sedang', null, null, 2, 'Kesulitan & manfaat sedang'],
            ['5.3', 'R', 'difficulty_code', 'tinggi', null, null, 3, 'Kesulitan & manfaat tinggi'],
            ['5.3', 'R', 'difficulty_code', 'sangat_tinggi', null, null, 4, 'Kesulitan & manfaat sangat tinggi'],

            // V.4 Karya Temuan / Inovasi / Paten
            ['5.4', 'P', 'constant', '1', null, null, 1, '1 poin per temuan/inovasi/paten'],
            ['5.4', 'Q', 'pub_level_code', 'lokal', null, null, 2, 'Publikasi / Paten Lokal'],
            ['5.4', 'Q', 'pub_level_code', 'nasional', null, null, 3, 'Publikasi / Paten Nasional'],
            ['5.4', 'Q', 'pub_level_code', 'regional', null, null, 3, 'Publikasi / Paten Regional'],
            ['5.4', 'Q', 'pub_level_code', 'internasional', null, null, 4, 'Publikasi / Paten Internasional'],
            ['5.4', 'R', 'difficulty_code', 'rendah', null, null, 1, 'Kesulitan & manfaat rendah'],
            ['5.4', 'R', 'difficulty_code', 'sedang', null, null, 2, 'Kesulitan & manfaat sedang'],
            ['5.4', 'R', 'difficulty_code', 'tinggi', null, null, 3, 'Kesulitan & manfaat tinggi'],
            ['5.4', 'R', 'difficulty_code', 'sangat_tinggi', null, null, 4, 'Kesulitan & manfaat sangat tinggi'],

            // VI Bahasa yang Dikuasai
            ['6', 'P', 'lang_count', null, 1, 2, 2, '1 – 2 bahasa dikuasai'],
            ['6', 'P', 'lang_count', null, 3, 3, 3, '3 bahasa dikuasai'],
            ['6', 'P', 'lang_count', null, 4, 99, 4, '≥ 4 bahasa dikuasai'],
            ['6', 'Q', 'lang_type_code', 'daerah', null, null, 1, 'Bahasa Daerah'],
            ['6', 'Q', 'lang_type_code', 'nasional', null, null, 2, 'Bahasa Nasional'],
            ['6', 'Q', 'lang_type_code', 'asing', null, null, 3, 'Bahasa Asing'],
            ['6', 'R', 'verbal_skill_code', 'pasif', null, null, 2, 'Pasif (Tertulis)'],
            ['6', 'R', 'verbal_skill_code', 'aktif', null, null, 3, 'Aktif (Tertulis & Lisan)'],
        ];

        $sort = 1;
        foreach ($rules as [$form, $factor, $field, $matchVal, $min, $max, $score, $explanation]) {
            $conn->table('rubric_rules')->insert([
                'rubric_version_id' => $versionId,
                'form_code' => $form,
                'factor' => $factor,
                'source_field' => $field,
                'match_value' => $matchVal,
                'range_min' => $min,
                'range_max' => $max,
                'score' => $score,
                'explanation' => $explanation,
                'sort_order' => $sort++,
            ]);
        }
    }
}
