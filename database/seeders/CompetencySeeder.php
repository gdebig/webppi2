<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class CompetencySeeder
{
    public function run(Connection $conn): void
    {
        $items = [
            // W1: Kode Etik, Etika Profesi, K3LL, dan Profesionalisme
            ['W.1.1', 'Menerapkan profesionalisme keinsinyuran', 'W1'],
            ['W.1.1.1', 'Menjalankan praktik keinsinyuran secara profesional dan akuntabel', 'W1'],
            ['W.1.1.2', 'Mengembangkan kompetensi profesional secara berkelanjutan', 'W1'],
            ['W.1.1.3', 'Berperan aktif dalam organisasi profesi keinsinyuran', 'W1'],
            ['W.1.2', 'Menerapkan Kode Etik Insinyur Indonesia dan etika profesi', 'W1'],
            ['W.1.2.1', 'Memahami dan menaati Kode Etik Insinyur Indonesia (Catur Karsa & Sapta Dharma)', 'W1'],
            ['W.1.2.2', 'Menghindari benturan kepentingan dan menjaga integritas profesi', 'W1'],
            ['W.1.2.3', 'Menjaga kerahasiaan dan hak kekayaan intelektual', 'W1'],
            ['W.1.3', 'Menerapkan Keselamatan, Kesehatan Kerja, dan Keamanan (K3)', 'W1'],
            ['W.1.3.1', 'Mengidentifikasi bahaya dan menilai risiko K3 dalam pekerjaan keinsinyuran', 'W1'],
            ['W.1.3.2', 'Menerapkan sistem manajemen K3 dan pengendalian risiko', 'W1'],
            ['W.1.4', 'Menerapkan perlindungan dan pengelolaan lingkungan hidup', 'W1'],
            ['W.1.4.1', 'Mengidentifikasi dampak lingkungan proyek keinsinyuran', 'W1'],
            ['W.1.4.2', 'Menerapkan prinsip pembangunan berkelanjutan dan efisiensi sumber daya', 'W1'],

            // W2: Pekerjaan Keinsinyuran
            ['W.2.1', 'Melakukan penelitian, pengembangan, dan analisis keinsinyuran', 'W2'],
            ['W.2.1.1', 'Mengidentifikasi dan merumuskan masalah keinsinyuran kompleks', 'W2'],
            ['W.2.1.2', 'Menerapkan prinsip sains dan matematika dalam pemecahan masalah', 'W2'],
            ['W.2.2', 'Menerapkan standar, kode, dan regulasi keinsinyuran', 'W2'],
            ['W.2.2.1', 'Menerapkan SNI, NSPK, dan standar internasional yang relevan', 'W2'],
            ['W.2.2.2', 'Memastikan kepatuhan terhadap peraturan perundangan teknis', 'W2'],
            ['W.2.2.3', 'Melakukan verifikasi dan jaminan mutu teknis', 'W2'],
            ['W.2.3', 'Melakukan konsultansi dan kajian kelayakan teknis', 'W2'],
            ['W.2.4', 'Melaksanakan produksi, manufaktur, konstruksi, dan instalasi', 'W2'],
            ['W.2.5', 'Mengoperasikan dan memelihara sistem/fasilitas keinsinyuran', 'W2'],
            ['W.2.6', 'Melakukan pengujian, inspeksi, dan sertifikasi teknis', 'W2'],

            // W3: Perencanaan dan Perancangan
            ['W.3.1', 'Menyusun konsep dan spesifikasi perancangan keinsinyuran', 'W3'],
            ['W.3.1.5', 'Mempertimbangkan aspek K3LL dan keselamatan publik dalam desain', 'W3'],
            ['W.3.2', 'Melaksanakan perancangan rinci dan rekayasa sistem', 'W3'],
            ['W.3.3', 'Mengevaluasi alternatif desain berdasarkan kelayakan teknis dan ekonomi', 'W3'],
            ['W.3.4', 'Melakukan optimasi dan simulasi rancangan', 'W3'],
            ['W.3.5', 'Menyusun dokumen teknis, gambar kerja, dan spesifikasi', 'W3'],
            ['W.3.6', 'Melakukan kaji ulang desain (design review)', 'W3'],

            // W4: Manajemen dan Komunikasi
            ['W.4.1', 'Merencanakan dan mengendalikan proyek keinsinyuran', 'W4'],
            ['W.4.2', 'Mengelola sumber daya manusia, biaya, dan mutu', 'W4'],
            ['W.4.3', 'Mengelola risiko dan kontrak pekerjaan keinsinyuran', 'W4'],
            ['W.4.4', 'Berkomunikasi teknis secara lisan dan tertulis', 'W4'],
            ['W.4.4.1', 'Menyusun laporan, makalah, dan publikasi keinsinyuran', 'W4'],
            ['W.4.4.2', 'Mempresentasikan karya keinsinyuran pada seminar/lokakarya', 'W4'],
            ['W.4.5', 'Bekerja sama dalam tim multidisiplin dan kepemimpinan', 'W4'],
            ['W.4.5.8', 'Mengelola tanggap darurat dan keselamatan tim', 'W4'],
            ['W.4.5.9', 'Melakukan audit kepatuhan K3LL pada tim proyek', 'W4'],

            // Pilihan (P5 – P11)
            ['P.5.1', 'Melaksanakan pendidikan dan pelatihan keinsinyuran', 'P'],
            ['P.6.1', 'Melakukan penelitian, inovasi, dan pengembangan paten/HKI', 'P'],
            ['P.7.1', 'Melaksanakan konsultansi manajemen teknologi dan bisnis', 'P'],
            ['P.8.3.6', 'Menerapkan keselamatan operasi produksi dan manufaktur', 'P'],
            ['P.9.1', 'Mengelola keselamatan proses dan fasilitas industri', 'P'],
            ['P.9.1.4', 'Melakukan analisis risiko bahaya proses (HAZOP/LOPA)', 'P'],
            ['P.9.1.5', 'Menerapkan prosedur izin kerja aman dan isolasi energi', 'P'],
            ['P.9.4', 'Mengelola limbah B3 dan pengendalian pencemaran', 'P'],
            ['P.9.4.1', 'Mengendalikan emisi udara dan kualitas lingkungan kerja', 'P'],
            ['P.9.4.2', 'Mengelola pengolahan limbah cair dan padat industri', 'P'],
            ['P.9.4.6', 'Mengelola keselamatan pengangkutan, penyimpanan, dan pembuangan bahan berbahaya (B3)', 'P'],
            ['P.10.2.1', 'Menjamin keselamatan konstruksi dan integritas struktur', 'P'],
            ['P.11.1', 'Melaksanakan pengelolaan lingkungan dan konservasi energi', 'P'],
            ['P.11.1.2', 'Melaksanakan audit energi dan efisiensi sumber daya', 'P'],
            ['P.11.3', 'Melaksanakan kajian dampak lingkungan dan pengelolaan K3LL berkelanjutan', 'P'],
            ['P.11.3.1', 'Menyusun dokumen AMDAL/UKL-UPL dan pemantauan lingkungan', 'P'],
        ];

        foreach ($items as [$code, $desc, $unit]) {
            $conn->table('competencies')->upsert([
                'code' => $code,
                'description' => $desc,
                'unit' => $unit,
                'is_active' => 1,
            ], ['description', 'unit', 'is_active']);
        }
    }
}
