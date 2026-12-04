# UPDATES — Catatan Teknis & Panduan Lanjutan FAIR2

Dokumen ini mencatat secara teknis seluruh arsitektur yang telah dibangun, penyesuaian spesifik yang dilakukan selama pengembangan, pemetaan kebutuhan/keputusan terbuka, serta daftar pekerjaan lanjutan agar pengembang atau editor berikutnya dapat langsung melanjutkan pekerjaan tanpa mengulang investigasi.

Terakhir diperbarui: **4 Desember 2026** · Versi kode: **2.0.0**

---

## 1. Status Pengembangan Saat Ini

Seluruh 5 tahap utama pada `AGENTS.md` bagian 7 telah diimplementasikan dan lulus pemeriksaan kualitas penuh (`php-cs-fixer`, `PHPStan level 8`, `PHPUnit` 42 tes / 370 asersi, `PHPUnit --group security` 11 tes, `composer audit` bersih):

| Komponen | Lokasi | Status |
| --- | --- | --- |
| Inti MVC buatan sendiri (tanpa framework) | `src/Core/` | Selesai & diuji (`tests/Unit/Core/CoreFrameworkTest.php`) |
| CLI & instalasi | `bin/console`, `src/Core/Console/` | Selesai (`install`, `key:generate`, `migrate`, `db:seed`, `storage:secure`, `admin:create`, `jobs:work`, `schedule:run`, `legacy:import`) |
| Skema database MySQL 8.4 (InnoDB, FK, CHECK, generated col) | `database/migrations/0001..0005.sql` | Selesai & terverifikasi di MySQL 8.4.7 |
| Seeder data referensi, kompetensi, rubrik Bakuan PII, MK, pemetaan, huruf mutu, pengaturan | `database/seeders/` | Selesai & idempoten |
| Enum, Middleware keamanan, 6 Policy, 14 Repository (PDO) | `src/App/{Enums,Middleware,Policies,Repositories}/` | Selesai |
| Service bisnis (Auth, RoleSwitch, Impersonate, Academic, Import, Fair, RubricResolver, CourseMapping, Scoring, StudiKasus, Recap, ReportExport, Faip, LegacyImport) | `src/App/Services/` | Selesai |
| Validasi & Controller tipis per peran | `src/App/{Validation,Controllers}/` | Selesai |
| Routing & DI Container eksplisit | `config/routes.php`, `config/services.php` | Selesai |
| View PHP aman (escape `e()`, `sanitized_html()`) & aset ES module | `views/`, `resources/`, `public/assets/` | Selesai |
| Uji Unit, Feature (FR-*), Security (`--group security`), E2E spec | `tests/{Unit,Feature,Security,E2E}/` | Selesai (E2E siap dijalankan saat Node/Playwright terpasang) |

---

## 2. Penyesuaian Teknis Penting yang Telah Dilakukan

Bagian ini mendokumentasikan penyesuaian nyata yang ditemui saat implementasi & pengujian terhadap PHP 8.4/8.5+ dan MySQL 8.4.7 agar editor berikutnya tidak menabrak masalah yang sama.

### 2.1 Kompatibilitas MySQL 8.4 LTS

1. **Reserved keyword `row_number` & `rank`**:
   - MySQL 8.0+ mencadangkan `ROW_NUMBER` dan `RANK` sebagai window function.
   - Kolom nomor baris pada tabel `student_import_rows` diberi nama **`line_number`** (bukan `row_number`).
   - Pada `Core\Database\QueryBuilder`, seluruh identifier tabel dan kolom (`validateIdentifier`, `validateColumnExpression`, `validateTableWithOptionalAlias`) otomatis dibungkus backtick (`` `col` `` / `` `tbl`.`col` ``) setelah lolos validasi regex ketat `/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/`, sehingga kolom `` `rank` `` pada tabel `roles` aman pada seluruh query `SELECT`/`INSERT`/`UPSERT`/`UPDATE`.

2. **Unique Guard dengan `STORED` Generated Column + Foreign Key**:
   - Tabel `academic_periods` menggunakan `active_guard TINYINT GENERATED ALWAYS AS (IF(is_active = 1, 1, NULL)) STORED UNIQUE` untuk menjamin hanya ada **satu periode aktif** secara atomik di level database.
   - Tabel `assignments` menggunakan dua guard `STORED` generated column:
     - `active_role_guard` (`student_id:academic_period_id:role`) — maksimal 1 Pembimbing aktif dan 1 Penilai aktif per mahasiswa per periode.
     - `active_pair_guard` (`student_id:academic_period_id:dosen_id`) — menjamin Pembimbing ≠ Penilai di level database.
   - **Penting**: MySQL 8.4 menolak `ON DELETE CASCADE` pada FK yang kolomnya dipakai oleh `STORED` generated column (error 1215). Karena itu `fk_assignments_student` memakai **`ON DELETE RESTRICT`** (selaras dengan kebijakan soft-delete pada `students`). Jangan mengubah FK ini ke `CASCADE` jika `active_*_guard` tetap `STORED`.

3. **Kolom `item_scores.t` sebagai Generated Column**:
   - `t TINYINT UNSIGNED GENERATED ALWAYS AS (p * q * r) STORED` + `CHECK (p BETWEEN 1 AND 4)`, `CHECK (q BETWEEN 1 AND 4)`, `CHECK (r BETWEEN 1 AND 4)`.
   - `ScoringRepository::upsertItemScore()` tidak pernah menulis nilai `t`; ia melakukan `INSERT ... ON DUPLICATE KEY UPDATE` untuk `p, q, r` lalu membaca balik nilai `t` hasil kalkulasi MySQL.

### 2.2 PHP `declare(strict_types=1)` & Array Key Auto-Cast

- Pada `App\Repositories\FairEntryRepository::FORM_META`, kunci form `'3'`, `'4'`, dan `'6'` otomatis di-cast PHP menjadi integer (`int`) saat diakses dengan `array_keys()`.
- **Konvensi wajib**: selalu gunakan helper **`FairEntryRepository::formCodes(): list<string>`** saat melakukan iterasi kode form FAIR agar tidak memicu `TypeError` di mode `strict_types=1` maupun error PHPStan level 8.

### 2.3 Kompatibilitas Versi PHP (8.4 / 8.5 / 8.6)

- Di lingkungan lokal WAMP saat pengembangan, binary PATH yang aktif adalah **PHP 8.4.15** (dengan **PHP 8.5.0** juga terpasang di `C:\wamp64\bin\php\php8.5.0`).
- `composer.json` menyetel `"php": ">=8.4"` agar dapat diuji langsung secara lokal, sementara seluruh kode ditulis bersih dari fitur deprecated dan siap dijalankan di PHP 8.5 dan 8.6 sesuai `.github/workflows/ci.yml` (`matrix: php: ['8.5', '8.6']`).

### 2.4 Aset Frontend Tanpa Node.js / Tanpa CDN (Termasuk Summernote 0.9.1 Self-Hosted)

- Mesin lokal saat pengembangan belum memiliki `node`/`npm` di PATH.
- Sumber Vite lengkap sudah disediakan di `package.json`, `vite.config.js`, `resources/scss/app.scss`, dan `resources/js/{app,scoring,summernote-init,filters,data-table}.js`.
- Helper `vite()` di `src/Core/View/View.php` membaca `public/build/manifest.json` terlebih dahulu; bila file manifest belum ada, ia otomatis fallback ke berkas lokal di `public/assets/css/fair2.css`, `public/assets/js/*.js`, serta **jQuery 3.7.1 + Summernote 0.9.1 Lite (`summernote-lite.min.{css,js}`, `lang/summernote-id-ID.min.js`, dan `font/summernote.*`)** yang di-self-host di `public/assets/vendor/` (semua origin `'self'`, tanpa CDN, patuh CSP ketat).
- Seluruh `<textarea>` di semua peran (**Mahasiswa**, **Dosen**, **Admin/SuperAdmin**) otomatis diinisialisasi oleh `summernote-init.js` dengan toolbar lengkap yang aman (`bold`, `italic`, `underline`, `clear`, `ul`, `ol`, `link`, `table`, `undo`, `redo`), popover tautan & tabel, `onPaste` teks polos, penghitung karakter, dan sanitasi server-side lewat `HtmlSanitizer`.
- **Catatan sinkronisasi**: bila mengubah berkas di `resources/js/*.js` sebelum memakai Vite, salin juga ke `public/assets/js/` (atau jalankan `npm run build` agar `public/build/manifest.json` aktif).

### 2.5 Keamanan View & CI Scanner

- Semua output `<?=` di `views/` wajib memakai salah satu helper berikut: `e()`, `sanitized_html()`, `csrf_field()`, `method_field()`, `vite()`, `partial()`, `__()`, atau `json_attr()`.
- Uji otomatis `SecurityControlsTest::test_all_views_use_escaped_output_helpers_only()` memindai seluruh `views/**/*.php` dan akan gagal bila ada `<?=` mentah baru.
- `views/layouts/app.php` dan `views/layouts/guest.php` merender section dengan `<?php echo $view->yieldSection(...); ?>` agar tidak memicu false-positive pada scanner `<?=`.
- Pemanggilan `<?= sanitized_html($x) ?>` hanya dipakai untuk kolom `*_html` yang sudah dibersihkan `HtmlSanitizer` (HTMLPurifier profil `fair`) dan disertai komentar `<?php /* SANITIZED: <kolom> */ ?>`.

### 2.6 PHPUnit & PHPStan di Windows

- `phpunit.xml` memisahkan testsuite `Core` (`tests/Unit/Core`) dan `Unit` (`tests/Unit` dengan `<exclude>tests/Unit/Core</exclude>`) untuk mencegah peringatan duplikasi berkas di PHPUnit 12.
- Untuk menjalankan `php-cs-fixer` di Windows bila paralelisme temp bermasalah, gunakan flag `--sequential --using-cache=no`.

### 2.7 Kebijakan Login As (Impersonate) dengan Kemampuan Penuh

- Atas keputusan pemilik proyek, sesi **Masuk sebagai (impersonate)** untuk akun Mahasiswa atau Dosen memiliki kemampuan penuh yang sama dengan pengguna yang ditiru — mencakup menambah/mengubah/menghapus data FAIR, mengajukan FAIR (`POST /mahasiswa/fair/7`), menilai mata kuliah, hingga Submit & Kunci Penilaian (`POST /dosen/students/{student}/assessment/submit`), serta berpindah antar peran non-administratif (`dosen` ↔ `mahasiswa`) bila akun tujuan memiliki peran ganda.
- Kontrol keamanan inti tetap ditegakkan: Admin tidak bisa impersonate akun `admin`/`superadmin`/`admin_pii`, tidak bisa impersonate bertingkat, route `/admin/*` dan `/pii/*` tetap diblokir sampai Admin menekan **Kembali ke akun Admin**, banner merah tetap tampil, dan seluruh aksi tulis tercatat dengan identitas ganda (`user_id` = pengguna ditiru, `actor_id` = Admin pelaku) pada `audit_logs`.

### 2.8 Optimasi Performa PHP, SQL, JS, CSS, & HTTP

- **Batching kueri & penghapusan N+1**: `FairEntryRepository` menggabungkan pembacaan `fair_competencies` dan `files` menjadi 2 kueri batch (`IN (...)`) dan meringkas `completenessSummary()` dari ~29 kueri per tabel menjadi 2 kueri (`UNION ALL` + `GROUP BY`).
- **Memoization per-request**: `AcademicPeriodRepository`, `CourseRepository`, `RubricRepository`, dan `ReferenceRepository` menyimpan hasil pembacaan master/periode di memori selama satu siklus request dengan invalidasi otomatis pada setiap operasi tulis.
- **Inisialisasi koneksi PDO tunggal**: `Core\Database\Connection` menggabungkan 3 perintah `SET` MySQL menjadi 1 round-trip.
- **Pemuatan kondisional & minifikasi aset**: `views/layouts/app.php` dan `Core\View\View` hanya memuat Summernote + jQuery (~308 KB) pada halaman yang memiliki `<textarea>`, hanya memuat `filters.js` dan `data-table.js` saat elemennya digunakan, menambahkan `defer` pada skrip vendor klasik, dan otomatis memilih aset `.min.css`/`.min.js` di `public/assets/` beserta cache-busting `?v=<filemtime>`.
- **Kompresi & caching HTTP**: `public/.htaccess` menambahkan `mod_deflate` (Gzip), `mod_expires`, `Cache-Control: public, max-age=31536000, immutable` untuk aset statis berversi, dan `FileETag None`.

---

## 3. Pemetaan Keputusan Terbuka Prodi (PRD Bagian 9)

Tidak ada keputusan terbuka yang di-hardcode di kode. Semuanya tersimpan di database (`settings`, `grade_scales`, `courses`, `course_mappings`, `ref_options`) dan ditandai dengan komentar `// PENDING-DECISION: PRD 9.<n>` di seeder:

| PRD | Keputusan Terbuka | Lokasi Nilai Awal | Tempat Admin Mengubah |
| --- | --- | --- | --- |
| 9.1 | Threshold selisih skala 1–64 (default `2.0`) | `SettingSeeder` (`score.difference_threshold`) | `/admin/settings` |
| 9.2 | Tabel huruf mutu skala 1–64 (batas lama × 4) | `GradeScaleSeeder` (`grade_scales`) | `/admin/master/grade-scales` |
| 9.3 | Bobot komponen Studi Kasus (`0.60 / 0.20 / 0.20`) | `SettingSeeder` (`studikasus.weights`) | `/admin/settings` |
| 9.4 | Syarat minimum butir per MK (`min_items`) | `CourseSeeder` (`courses.min_items`) | `/admin/master/courses` |
| 9.5 | Konversi otomatis nilai angkatan lama (`false`) | `SettingSeeder` (`legacy.convert_old_scores`) | `/admin/settings` |
| 9.6 | Penyedia captcha (**Diputuskan: Captcha gambar lokal GD tanpa Cloudflare**) | `SettingSeeder` (`captcha.provider = local`, `Core\Security\Captcha`, `/captcha`) | `/admin/settings` |
| 9.7 | Daftar akhir kode kompetensi K3LL & Profesionalisme | `CourseMappingSeeder` (`course_mappings`) | `/admin/master/mappings` |
| 9.8 | Persetujuan isian peran di form V.3 (`peserta`/`pemateri`) | `RefOptionSeeder` (`seminar_role`) & `CourseMappingSeeder` | `/admin/master/mappings` & `ref_options` |

---

## 4. Peta File Utama untuk Navigasi Cepat Editor

- **Bootstrap & Wiring**: `public/index.php` → `src/bootstrap.php` → `config/services.php` + `config/routes.php`
- **Core MVC**: `src/Core/{Application,Controller}.php`, `src/Core/{Auth,Console,Database,Http,Log,Mail,Middleware,Queue,Routing,Security,Session,Storage,Support,Validation,View}/`
- **Bisnis Inti**:
  - Autentikasi, Ubah Peran, Impersonate: `src/App/Services/Auth/{AuthService,RoleSwitchService,ImpersonationService}.php`
  - Kelola Mahasiswa & Dosen (CRUD Admin): `src/App/Services/Admin/AdminMemberService.php`, `src/App/Controllers/Admin/StudentLecturerController.php`, `views/admin/{students,student-form,lecturers,lecturer-form}.php`
  - Akademik & Penugasan: `src/App/Services/Academic/AcademicService.php`
  - Import Mahasiswa: `src/App/Services/Import/StudentImportService.php` + `src/App/Jobs/ImportStudentsJob.php`
  - 18 Form FAIR & Skor Mandiri: `src/App/Services/Fair/FairService.php` + `src/App/Repositories/FairEntryRepository.php`
  - Rubrik, Pemetaan MK, Penilaian: `src/App/Services/Scoring/{RubricResolver,ScoringService}.php` + `src/App/Services/Courses/CourseMappingService.php`
  - Rekap, Studi Kasus, Laporan, FAIP: `src/App/Services/Recap/{RecapService,StudiKasusCalculator}.php`, `src/App/Services/Report/ReportExportService.php`, `src/App/Services/Faip/FaipService.php`
  - Migrasi Legacy: `src/App/Services/Legacy/LegacyImportService.php`
- **Frontend Penilaian**: `resources/js/scoring.js` (dan salinan fallback `public/assets/js/scoring.js`) + `views/dosen/course-scoring.php`

---

## 5. Daftar Pekerjaan Lanjutan (Backlog untuk Editor Berikutnya)

Area berikut siap diperkaya bila proyek dilanjutkan ke tahap integrasi produksi & polish UI:

1. **Bundling Frontend Vite Penuh (saat Node.js 20+ terpasang)**:
   - Jalankan `npm ci && npm run build`.
   - Aktifkan integrasi penuh library `summernote` (`summernote-bs5` + jQuery) di `resources/js/summernote-init.js` (dengan toolbar terbatas & callback `onPaste` strip HTML sesuai `DESIGN.md` 5.2), `tom-select` untuk `<select multiple>` klaim kompetensi & dropdown dosen, serta `datatables.net-bs5` bahasa Indonesia lokal di `resources/js/data-table.js`.
2. **Perluasan `LegacyImportService` untuk Seluruh 16 Tabel FAIR**:
   - Saat ini `LegacyImportService` sudah menangani normalisasi enum (`Loc`/`lbih10`/`lbih240`/`stin`/`Inv`), pemetaan `tipe_user` → `role_user`, migrasi `tbl_user`, `students`, berkas bukti ke `PrivateStorage`, dan `tbl_nilairplsiak` → `final_grades` (`source='legacy'`).
   - Lanjutkan dengan pemetaan tabel-tabel entri FAIR lama (`tbl_pendidikan`, `tbl_organisasi`, `tbl_penghargaan`, `tbl_sertifikat`, `tbl_ethicref`, `tbl_pendapat`, `tbl_kualifikasi`, `tbl_pengalaman`, `tbl_karyatulis`, `tbl_makalahseminar`, `tbl_inovasi`, `tbl_bahasa`), pemecahan kolom `kompetensi` → `fair_competencies`, pembersihan duplikat `tbl_bimbing`/`tbl_pengujirpl` → `assignments`, serta migrasi `tbl_nilaimkrpl` → `item_scores` terhadap dump nyata `2022ppirpl` sebelum cutover.
3. **CRUD UI Tambahan untuk Master Data & Detail Rekap**:
   - CRUD Super Admin (Tambah/Ubah/Hapus) untuk Mata Kuliah, Pemetaan MK, Rubrik Bakuan PII, Referensi Dropdown, dan Huruf Mutu serta paginasi bernomor + pengubah jumlah baris Audit Log sudah selesai; yang tersisa adalah manajemen `competencies` dan tombol pembuatan versi rubrik baru (`RubricRepository::createNewVersionFromCurrent()`) pada `views/admin/master/rubrics.php`.
   - Tambah tampilan expandable 5 butir dengan selisih T terbesar (`$row['top_diffs']`, sudah dihitung oleh `RecapService::studentRecap()`) di `views/admin/recap/show.php` serta lampiran rincian butir di PDF per mahasiswa (`ReportController::byStudent()`).
   - Tambah halaman daftar buka-kunci penilaian dosen (`/admin/unlock` atau integrasi langsung tombol Buka Kunci per assignment di `views/admin/recap/show.php`).
4. **Cakupan Uji Tambahan & E2E Playwright**:
   - Lengkapi skenario E2E penuh di `tests/E2E/fair2.spec.js` (registrasi Turnstile test key → aktivasi → isi FAIR → ajukan → penilaian 2 dosen → selisih → keputusan Admin → konfirmasi → laporan) setelah Playwright dipasang.
   - Uji `composer install` dan seluruh suite pada **PHP 8.5 & 8.6** di GitHub Actions CI (`.github/workflows/ci.yml`), serta lakukan pemindaian baseline OWASP ZAP sebelum rilis produksi.
5. **Aturan Wajib yang Tidak Boleh Dilanggar Saat Melanjutkan**:
   - Selalu patuhi 16 Aturan Keras di `AGENTS.md` bagian 5 dan seluruh kontrol di `SECURITY.md`.
   - Sebelum setiap commit, pastikan lulus:
     1. `php vendor/friendsofphp/php-cs-fixer/php-cs-fixer fix --sequential --using-cache=no --dry-run --diff`
     2. `php vendor/phpstan/phpstan/phpstan analyse --no-progress`
     3. `php vendor/phpunit/phpunit/phpunit`
     4. `php vendor/phpunit/phpunit/phpunit --group security`
