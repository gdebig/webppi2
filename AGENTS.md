# AGENTS.md — Web PPI FT UI (engine baru)

Panduan untuk agen pengembang (Antigravity dan agen lain). Baca file ini lebih dulu, lalu dokumen yang ditunjuk sesuai tugas. Versi 1.1 · 3 Desember 2026.

## 1. Proyek

Web PPI adalah aplikasi portofolio FAIR untuk Program Profesi Insinyur FT UI (fair.eng.ui.ac.id). Ada tiga alur utama:

1. Mahasiswa mengisi 18 form FAIR lalu mengajukannya.
2. Dua dosen (Pembimbing dan Penilai) menilai butir FAIR per mata kuliah dengan T = P × Q × R sesuai Bakuan PII.
3. Admin merekap, memutuskan selisih nilai, mengonfirmasi nilai akhir 6 mata kuliah, dan mencetak laporan.

Proyek ini membangun ulang engine lama (CodeIgniter 4.1.4) dari nol. Jangan menyalin kode engine lama; banyak bug dan celah keamanannya tercatat di SECURITY.md bagian 10.

## 2. Peta dokumen

| Dokumen | Isi | Baca saat |
| --- | --- | --- |
| `PRD.md` | Kebutuhan fungsional (FR-*), 18 form, mata kuliah, rumus, kriteria penerimaan, keputusan terbuka | Sebelum membuat fitur apa pun |
| `ARCHITECTURE.md` | Stack, struktur folder, model data, service, alur status, routing, migrasi | Sebelum membuat inti framework, migration, repository, service, atau route |
| `SECURITY.md` | Kontrol wajib dan uji keamanan | **Selalu**, untuk setiap perubahan |
| `DESIGN.md` | Tata letak, komponen, halaman per peran, perilaku `scoring.js`, teks baku | Sebelum membuat view atau JavaScript |

Urutan prioritas jika ada pertentangan: SECURITY.md > PRD.md > ARCHITECTURE.md > DESIGN.md. Jika masih ragu, berhenti dan tanyakan ke pemilik proyek.

## 3. Stack

PHP 8.6 (minimal 8.5) dengan **MVC buatan sendiri, tanpa framework** · MySQL 8.4 LTS (PDO) · Apache 2.4 (WAMP di lokal) · Bootstrap 5.3.9 · Summernote 0.9.1 (`summernote-bs5`, jQuery) · Vite · DataTables (server-side) · Tom Select · Cloudflare Turnstile.

Pustaka Composer yang boleh dipakai hanya: `vlucas/phpdotenv`, `ezyang/htmlpurifier`, `phpoffice/phpspreadsheet`, `dompdf/dompdf`, `phpmailer/phpmailer`, serta alat pengembangan `phpunit/phpunit`, `phpstan/phpstan`, `friendsofphp/php-cs-fixer`. E2E memakai Playwright.

**Jangan memakai framework PHP apa pun** (Laravel, CodeIgniter, Symfony full-stack, Slim, Yii, CakePHP, Lumen) maupun komponennya untuk router, ORM, template engine, validator, DI container, session, atau queue. Semua itu ditulis di `src/Core` sesuai ARCHITECTURE.md bagian 3.1. Jangan memakai Bootstrap 6 (masih alpha) atau framework SPA. Menambah pustaka di luar daftar harus disetujui pemilik proyek.

## 4. Perintah

```bash
# Setup
composer install
npm ci
cp .env.example .env                # isi kredensial database lokal; .env tidak pernah di-commit
php bin/console install             # key:generate, migrate, db:seed, storage:secure, lalu admin:create
# atau langkah per langkah:
php bin/console migrate             # jalankan berkas SQL di database/migrations
php bin/console db:seed             # peran, referensi, kompetensi, rubrik Bakuan PII, MK, pemetaan, huruf mutu, pengaturan
php bin/console admin:create        # buat akun Super Admin pertama (password diketik tersembunyi)

# Jalankan lokal di WAMP (lihat ARCHITECTURE.md bagian 8)
#   - proyek di C:\wamp64\www\webppi-next, VirtualHost webppi.test -> folder public/
#   - pilih PHP 8.6 (atau 8.5) dan MySQL 8.4 di menu WampServer
php bin/console storage:secure      # buat/periksa .htaccess deny di root proyek dan storage/
npm run dev
php bin/console jobs:work           # worker untuk import, email, ekspor

# Kualitas (wajib lulus sebelum commit)
vendor/bin/php-cs-fixer fix --dry-run --diff
vendor/bin/phpstan analyse          # level 8
vendor/bin/phpunit
vendor/bin/phpunit --group security # uji SECURITY.md bagian 11
npx playwright test --trace off     # E2E
composer audit && npm audit --audit-level=high
```

Lingkungan uji memakai test key resmi Turnstile, database MySQL terpisah, `FakeMailer`, dan `FakeHttpClient`.

## 4a. Membangun inti framework

Tahap 1 dimulai dengan `src/Core`. Urutan yang disarankan: `Application` + handler galat → `Request`/`Response` → `Router` + `Pipeline` middleware → `Connection`/`QueryBuilder`/`Migrator` → `SessionManager` + `Csrf` → `View` + helper `e()`, `csrf_field()`, `method_field()`, `vite()`, `partial()`, `__()` → `Validator` → `Auth` + `Gate` → `RateLimiter`, `Hasher`, `Turnstile`, `HtmlSanitizer` → `Paginator`/`ListQuery` → `Mailer`, `Queue`, `Logger`, CLI `bin/console`.

- Setiap kelas inti punya uji unit sebelum dipakai fitur. Target cakupan `src/Core` ≥ 90%.
- Jaga inti tetap kecil dan eksplisit: tanpa magic method, tanpa reflection autowiring, tanpa facade statis selain helper view.
- Kontrak publik inti didokumentasikan di ARCHITECTURE.md 3.1. Jika kontrak berubah, perbarui dokumen itu di PR yang sama.

## 5. Aturan keras

Aturan ini tidak boleh dilanggar walaupun tugas tampak lebih mudah tanpanya.

1. **Angka dihitung di server.** T, rata-rata, selisih, huruf mutu, dan nilai akhir selalu dihitung ulang di server. Abaikan angka hasil hitungan yang dikirim browser. Kolom `item_scores.t` adalah kolom generated di database.
2. **Identitas dosen dari sesi.** Assignment dicari dari `Auth::id()` dan periode aktif. Jangan pernah menerima `dosen_id`, `assignment_id` milik orang lain, atau peran dari URL, query string, atau field form.
3. **Otorisasi di setiap aksi.** Setiap route ada di grup middleware peran, dan setiap aksi controller memanggil `$this->authorize()` dengan policy yang sesuai. Tidak ada endpoint tanpa otorisasi.
4. **Tanpa SQL mentah dari input.** Semua SQL ada di repository dan memakai PDO prepared statement (placeholder) lewat `Core\Database`. `QueryBuilder::raw()` hanya untuk string literal statis dengan komentar `// SAFE-RAW: <alasan>`. Kolom sort dan filter lewat allowlist.
5. **Summernote disanitasi saat disimpan** dengan profil purifier `fair`, ke kolom `*_html`, plus salinan `*_text`. Di view semua output lewat `<?= e($x) ?>`. `<?= sanitized_html($x) ?>` hanya untuk kolom `*_html` dengan komentar `<?php /* SANITIZED: <kolom> */ ?>`.
6. **Tidak ada route GET yang mengubah data.** CSRF aktif di semua route web.
7. **Simpan nilai dengan upsert per (assignment, course, entry).** Jangan pernah menghapus lalu menyisipkan ulang, dan jangan menyentuh baris assignment lain.
8. **Pembimbing ≠ Penilai** untuk satu mahasiswa pada satu periode. Validasi di service dan jaga dengan unique index.
9. **Nilai terkunci setelah submit.** Buka kunci hanya oleh Admin/Super Admin dengan alasan, dan tercatat di audit log.
10. **Penilaian independen.** Data skor dosen pasangan tidak boleh sampai ke browser sebelum keduanya submit.
11. **Aturan bisnis di service**, bukan di controller atau view. Rubrik dan pemetaan mata kuliah dibaca dari database (`rubric_rules`, `course_mappings`), bukan ditulis tetap di kode.
12. **Audit log** untuk setiap aksi yang tercantum di SECURITY.md bagian 9, lewat `AuditLogger`. Tabel `audit_logs` hanya ditambah, tidak pernah diubah atau dihapus.
13. **Rahasia hanya di `.env`.** Jangan menulis kredensial, kunci API, atau data pribadi nyata ke kode, seeder, fixture, log, atau komentar. Buat `.gitignore` sesuai SECURITY.md bagian 9.1 di commit pertama, sebelum berkas lain. Tidak ada akun bawaan dengan password tetap; akun pertama hanya lewat `admin:create`.
14. **Berkas unggahan tidak pernah punya direct link.** Disimpan di `storage/private` (di luar document root) dengan nama UUID tanpa ekstensi, folder ditolak Apache, eksekusi skrip dimatikan, noindex. Dibuka hanya lewat route `/files/{public_id}` yang memeriksa login dan `FilePolicy`. Jangan pernah menaruh path fisik atau URL statis berkas di HTML/JSON (SECURITY.md bagian 8).
15. **Perpindahan peran dan impersonate hanya lewat `RoleSwitchService` dan `ImpersonationService`.** Mahasiswa tidak bisa pindah peran, Dosen tidak bisa ke Admin, Admin hanya bisa masuk sebagai Mahasiswa/Dosen, dan aksi yang diblokir saat impersonate (PRD FR-AUTH-09) wajib ditolak di server.
16. **Setiap tabel daftar punya pagination dan pencarian di server** lewat `ListQuery` dan partial `components/data-table`. Jangan memuat semua baris ke browser.

## 6. Keputusan terbuka

PRD.md bagian 9 memuat keputusan yang belum diambil prodi (threshold selisih, tabel huruf mutu, bobot Studi Kasus, syarat minimum per MK, konversi nilai lama, penyedia captcha, daftar kompetensi K3LL/Profesionalisme, peran di V.3).

- **Jangan menebak.** Buat setiap keputusan sebagai pengaturan di tabel `settings` atau data master yang bisa diubah Admin.
- Isi nilai awal dengan usulan di PRD (misalnya threshold 2 poin, huruf mutu = batas lama × 4) dan tandai di seeder dengan komentar `// PENDING-DECISION: PRD 9.<n>`.
- Jangan mengubah rumus T = P × Q × R. Itu sudah diputuskan prodi.

## 7. Tahapan pengerjaan

Kerjakan berurutan. Setiap tahap selesai dengan uji yang lulus dan bisa didemokan.

| Tahap | Cakupan | FR utama |
| --- | --- | --- |
| 1. Fondasi | `.gitignore` dan `.env.example`, inti framework `src/Core` (bagian 4a), `bin/console install` dan `admin:create`, setup WAMP + VirtualHost, CI + pemindai rahasia, layout, `SecurityHeaders`, autentikasi, Turnstile, rate limit, peran dan Ubah Peran, periode akademik, pengaturan, audit log | FR-AUTH-* (termasuk Ubah Peran dan impersonate), FR-LIST-*, FR-ACAD-01, 02 |
| 2. Registrasi dan FAIR | Jendela registrasi, seleksi, import mahasiswa, 16 form input FAIR dengan Summernote, unggah bukti, VII Pernyataan, Rekapitulasi, Lampiran | FR-ACAD-03–09, FR-FAIR-* |
| 3. Penilaian | Seeder rubrik dan pemetaan, `ScoringService`, `CourseMappingService`, penugasan dosen, layar penilaian dengan `scoring.js`, submit dan kunci | FR-SCORE-* |
| 4. Rekap dan laporan | `RecapService`, keputusan selisih, konfirmasi, `StudiKasusCalculator`, Nilai Saya, semua laporan dan ekspor, FAIP | FR-RECAP-*, FR-REPORT-*, FR-FAIP-01 |
| 5. Migrasi dan penerimaan | `php bin/console legacy:import`, rekonsiliasi, uji E2E lengkap, pemindaian OWASP ZAP | ARCHITECTURE.md 9, SECURITY.md 11 |

Mulai setiap tahap dengan migration SQL dan uji, lalu repository dan service, lalu controller, lalu view.

## 8. Konvensi kode

- `declare(strict_types=1);` di setiap berkas PHP. Ikuti PSR-12 lewat php-cs-fixer. Namespace `Core\` untuk `src/Core` dan `App\` untuk `src/App` (PSR-4).
- Nama kelas, method, tabel, dan kolom dalam bahasa Inggris. Teks antarmuka dalam Bahasa Indonesia di `lang/id/`.
- Status dan peran memakai PHP enum di `src/App/Enums`, bukan string lepas.
- Satu kelas aturan validasi (`src/App/Validation`) per aksi yang menerima input. Controller hanya memakai data hasil `validate()`.
- SQL hanya di `src/App/Repositories`. Controller, service, dan view tidak menulis SQL.
- Tidak ada akses langsung ke `$_GET`, `$_POST`, `$_FILES`, `$_COOKIE`, `$_SESSION`, atau `$_SERVER` di luar `src/Core`.
- Controller tipis. Logika di `src/App/Services`.
- Transaksi database untuk operasi yang menulis lebih dari satu tabel (submit, konfirmasi, import per batch).
- Migration (berkas SQL bernomor, tidak pernah diubah setelah di-merge) selalu menyertakan foreign key dan index yang disebut di ARCHITECTURE.md bagian 4.
- JavaScript berupa modul ES yang dibundel Vite. Tanpa skrip inline dan tanpa handler `on*` di HTML (CSP).
- Kode mata kuliah tetap: `PROF`, `ETIK`, `K3LL`, `SEM`, `SK`, `PK`.

## 9. Pengujian

- Setiap FR punya minimal satu uji Feature. Beri nama uji dengan ID FR, misalnya `test_FR_SCORE_08_mengunci_nilai_setelah_submit()`.
- Setiap aturan di `rubric_rules` punya uji Unit per form dan faktor.
- Uji keamanan di SECURITY.md bagian 11 masuk grup `security` dan wajib lulus sebelum merge.
- Data uji dibuat dengan kelas factory sederhana di `tests/Support`. Setiap uji berjalan di dalam transaksi yang di-rollback. Jangan memakai data mahasiswa nyata.

## 10. Definition of done

Sebuah tugas selesai jika:

- [ ] Kebutuhan FR terkait terpenuhi dan kriteria penerimaan di PRD.md bagian 7 terpenuhi.
- [ ] Route punya middleware peran dan controller memanggil policy.
- [ ] Tabel baru memakai partial `components/data-table` dengan pagination dan pencarian.
- [ ] Input divalidasi kelas aturan validasi; SQL hanya lewat prepared statement di repository; output di-escape dengan `e()`; Summernote disanitasi.
- [ ] Aksi penting tercatat di audit log.
- [ ] php-cs-fixer, PHPStan level 8, PHPUnit (termasuk grup `security`) lulus.
- [ ] Tampilan mengikuti DESIGN.md, termasuk badge status dan teks baku.
- [ ] Tidak ada rahasia, data pribadi nyata, atau keputusan terbuka yang ditebak di kode.
- [ ] Deskripsi PR menyebut ID FR yang dikerjakan dan hal yang belum selesai.

## 11. Yang dilarang

- Menonaktifkan CSRF, middleware peran, policy, CSP, atau sanitizer, termasuk "sementara".
- Menyimpan nilai yang dihitung browser sebagai sumber kebenaran.
- Menulis threshold, bobot, huruf mutu, rubrik, atau pemetaan MK langsung di kode.
- Route GET untuk hapus, simpan, submit, konfirmasi, atau kirim.
- Menyimpan berkas di bawah `public/`, termasuk unggahan, dump database, dan backup.
- Membuat symlink dari `public/` ke `storage/` atau menyajikan berkas unggahan sebagai aset statis.
- Mengirim data ke API PII dari lingkungan pengembangan atau uji. Gunakan `FakeHttpClient`.
- Melewati, menonaktifkan, atau menandai skip uji supaya CI hijau.
- Memasang framework PHP atau komponen framework, atau menyalin kode framework ke `src/Core`.
- Memakai `eval`, `extract` pada input, `unserialize` pada data dari luar, atau `include` dengan path dari input.
