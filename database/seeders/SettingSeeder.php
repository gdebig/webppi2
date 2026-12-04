<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class SettingSeeder
{
    public function run(Connection $conn): void
    {
        $settings = [
            // PENDING-DECISION: PRD 9.1 — Threshold selisih pada skala 1–64 (default 2 poin, dapat diubah Admin)
            [
                'setting_key' => 'score.difference_threshold',
                'setting_group' => 'Penilaian',
                'label' => 'Threshold Selisih Nilai Dua Dosen (poin)',
                'description' => 'Selisih rata-rata T di atas nilai ini memblokir konfirmasi hingga Admin memutuskan.',
                'value_json' => json_encode(2.0, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 1,
            ],
            // PENDING-DECISION: PRD 9.3 — Bobot komponen Studi Kasus (portofolio 1–6, V.4 Inovasi, dan nilai PK)
            [
                'setting_key' => 'studikasus.weights',
                'setting_group' => 'Studi Kasus',
                'label' => 'Bobot Komponen Studi Kasus',
                'description' => 'Bobot gabungan portofolio dokumen 1–6, V.4 Inovasi, dan nilai Praktik Keinsinyuran (total 1,0).',
                'value_json' => json_encode([
                    'portfolio' => 0.60,
                    'innovation' => 0.20,
                    'pk' => 0.20,
                ], JSON_THROW_ON_ERROR),
                'is_pending_decision' => 1,
            ],
            // PENDING-DECISION: PRD 9.5 — Apakah nilai angkatan lama dikonversi ke skala baru
            [
                'setting_key' => 'legacy.convert_old_scores',
                'setting_group' => 'Penilaian',
                'label' => 'Konversi Otomatis Nilai Angkatan Lama',
                'description' => 'Jika false, nilai migrasi lama ditandai skala lama dan tidak dikonversi otomatis.',
                'value_json' => json_encode(false, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 1,
            ],
            // Diputuskan: menggunakan Captcha gambar lokal (GD) tanpa pihak ketiga (PRD 9.6)
            [
                'setting_key' => 'captcha.provider',
                'setting_group' => 'Integrasi',
                'label' => 'Penyedia Captcha',
                'description' => 'Captcha gambar lokal bawaan aplikasi (tanpa layanan pihak ketiga).',
                'value_json' => json_encode('local', JSON_THROW_ON_ERROR),
                'is_pending_decision' => 0,
            ],
            [
                'setting_key' => 'upload.max_kb',
                'setting_group' => 'Unggahan',
                'label' => 'Batas Ukuran Berkas Bukti FAIR (KB)',
                'description' => 'Ukuran maksimal berkas bukti PDF/JPG/PNG dalam kilobyte (default 2048 KB = 2 MB).',
                'value_json' => json_encode(2048, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 0,
            ],
            [
                'setting_key' => 'summernote.max_plain_chars',
                'setting_group' => 'Unggahan',
                'label' => 'Batas Karakter Teks Polos Editor Uraian',
                'description' => 'Panjang maksimal teks polos per field Summernote.',
                'value_json' => json_encode(5000, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 0,
            ],
            [
                'setting_key' => 'security.hibp_enabled',
                'setting_group' => 'Integrasi',
                'label' => 'Pemeriksaan Password Bocor (HIBP k-anonymity)',
                'description' => 'Memeriksa 5 karakter awal hash SHA-1 password baru ke Have I Been Pwned.',
                'value_json' => json_encode(true, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 0,
            ],
            [
                'setting_key' => 'faip.enabled',
                'setting_group' => 'Integrasi',
                'label' => 'Aktifkan Pengiriman FAIP ke API PII (HTTPS)',
                'description' => 'Hanya dapat aktif bila endpoint API PII memakai HTTPS.',
                'value_json' => json_encode(false, JSON_THROW_ON_ERROR),
                'is_pending_decision' => 0,
            ],
        ];

        foreach ($settings as $row) {
            $existing = $conn->fetchOne('SELECT id FROM settings WHERE setting_key = ?', [$row['setting_key']]);
            if ($existing === null) {
                $conn->table('settings')->insert($row);
            }
        }
    }
}
