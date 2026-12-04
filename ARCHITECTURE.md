# ARCHITECTURE — Web PPI FT UI (engine baru)

Versi 1.1 · 3 Desember 2026. Kebutuhan fungsional ada di PRD.md, kontrol keamanan di SECURITY.md, dan tampilan di DESIGN.md.

## 1. Gambaran umum

Aplikasi ini adalah monolit MVC yang dirender di server dan **dibangun dari nol dengan PHP murni, tanpa framework** (bukan Laravel, CodeIgniter, Symfony, Slim, atau sejenisnya). Inti framework (router, request/response, middleware, controller, view, akses database, validasi, sesi, CSRF, otorisasi, migrasi, CLI) ditulis sendiri di `src/Core`. Pustaka Composer hanya dipakai untuk tugas khusus yang berisiko jika ditulis sendiri (lihat bagian 2).

Semua aturan bisnis ditaruh di lapisan **service** di server: hak akses, skor, pemetaan mata kuliah, rekap, dan import.

- Controller dibuat tipis: terima request, validasi, otorisasi, panggil service, kembalikan view atau redirect.
- View adalah template PHP biasa yang hanya menampilkan data, dengan escape otomatis lewat helper `e()`.
- Model/Repository adalah satu-satunya tempat SQL ditulis, selalu dengan prepared statement PDO.
- JavaScript hanya membantu pengisian dan pratinjau angka. Hasilnya tidak pernah dipercaya server.

```
Browser (Bootstrap 5.3 + Summernote + scoring.js)
   │  HTTPS, token CSRF
   ▼
public/index.php (front controller)
   ▼
Core\Router → pipeline Middleware (SecurityHeaders, Session, Csrf, Auth, Role, ActivePeriod, BlockWhileImpersonating)
   ▼
Controller (tipis) → Validator (aturan per aksi) → Gate/Policy (otorisasi data)
   ▼
Service layer (ScoringService, CourseMappingService, RecapService, StudentImportService, FaipService, ...)
   ▼
Repository/Model → Core\Database (PDO, prepared statement) → MySQL 8.4 (InnoDB, FK, unique index)
   │
   ├── Tabel `jobs` + worker CLI: import, email, ekspor besar
   └── Penyimpanan privat `storage/private` (di luar document root, tanpa eksekusi skrip): berkas bukti, berkas import, PDF laporan
```

## 2. Stack dan versi (diperiksa 3 Des 2026)

| Komponen | Versi / pilihan | Catatan |
| --- | --- | --- |
| PHP | 8.6 (rilis 19 Nov 2026), minimal 8.5 | Versi terbaru. CI menguji 8.5 dan 8.6. Jika ada pustaka yang belum kompatibel dengan 8.6, produksi memakai 8.5 (dukungan aktif sampai 31 Des 2027) sampai pustaka itu diperbarui. Ekstensi: pdo_mysql, mbstring, intl, fileinfo, sodium, curl, zip, gd |
| Framework | **Tidak ada.** MVC buatan sendiri di `src/Core` | Autoload PSR-4 lewat Composer |
| Web server | Apache 2.4 (`mod_rewrite`, `mod_headers`) | Sama dengan WAMP di lokal. VirtualHost dengan document root hanya `public/`; semua request diarahkan ke `public/index.php` lewat `.htaccess` |
| MySQL | 8.4 LTS | InnoDB, `utf8mb4_0900_ai_ci`, `sql_mode` ketat |
| Bootstrap | 5.3.9 | Bootstrap 6 masih alpha, jangan dipakai |
| Summernote | 0.9.1, build `summernote-bs5` | Butuh jQuery. Muat hanya di halaman yang memakai editor |
| Build frontend | Vite (mandiri, tanpa plugin framework) | Menghasilkan `public/build/manifest.json` yang dibaca helper `vite()` di view. Tanpa CDN untuk skrip inti |
| Tabel | DataTables (Bootstrap 5), server-side | Untuk **semua** tabel daftar: pagination, pencarian, sort di server |
| Pemilih multi | Tom Select | Untuk klaim kompetensi |

**Pustaka Composer yang diizinkan** (daftar tertutup; tambahan harus disetujui pemilik proyek):

| Kebutuhan | Pustaka | Alasan tidak ditulis sendiri |
| --- | --- | --- |
| Membaca `.env` | `vlucas/phpdotenv` | Kecil, stabil |
| Sanitasi HTML Summernote | `ezyang/htmlpurifier` | Sanitizer HTML buatan sendiri hampir pasti bocor |
| Import/ekspor XLSX/CSV | `phpoffice/phpspreadsheet` | Format XLSX kompleks |
| PDF laporan | `dompdf/dompdf` | Render HTML ke PDF |
| Email | `phpmailer/phpmailer` | SMTP dengan TLS dan autentikasi |
| Uji unit/fitur | `phpunit/phpunit` | |
| Analisis statis | `phpstan/phpstan` (level 8) | |
| Gaya kode | `friendsofphp/php-cs-fixer` (PSR-12) | |
| E2E | Playwright (npm) | |

Komponen framework (router, ORM, template engine, validator, DI container, session, queue) **tidak boleh** diambil dari pustaka; semuanya ditulis di `src/Core` dan diuji.

Sumber versi: php.net/supported-versions.php, blog.getbootstrap.com, github.com/summernote/summernote/releases.

## 3. Struktur folder

```
.htaccess                Require all denied (root proyek, penting di WAMP karena proyek ada di bawah www/)
public/
  index.php              front controller: bootstrap, jalankan Router
  .htaccess              rewrite semua request ke index.php
  robots.txt             Disallow: /files/
  build/                 aset hasil Vite
bin/
  console                CLI: install, admin:create, migrate, db:seed, jobs:work, schedule:run, legacy:import, key:generate, storage:secure
config/
  app.php, database.php, session.php, security.php, mail.php, routes.php
src/
  Core/                  framework buatan sendiri
    Application.php      bootstrap, error handler, container sederhana
    Http/                Request, Response, RedirectResponse, JsonResponse, UploadedFile
    Routing/             Router (method + pola + nama route + grup + middleware), Route
    Middleware/          MiddlewareInterface, Pipeline
    Controller.php       base: view(), redirect(), json(), authorize(), validate()
    View/                View (template PHP + layout + section + partial), helper e(), vite(), csrf_field(), method_field()
    Database/            Connection (PDO), QueryBuilder (binding saja), Transaction, Migrator
    Validation/          Validator + aturan (required, email, max, in, int, between, date, file, mimetypes, unique, exists)
    Session/             SessionManager (native session, handler database), Flash
    Security/            Csrf, Hasher (password_hash ARGON2ID), RateLimiter, Turnstile, HtmlSanitizer (bungkus HTMLPurifier), Crypto (sodium)
    Auth/                Auth (user dan peran aktif dari sesi), Gate (daftar policy)
    Http/Client/         HttpClientInterface, CurlHttpClient, FakeHttpClient (uji)
    Mail/                Mailer (bungkus PHPMailer), FakeMailer (uji)
    Queue/               Job, JobRepository (tabel `jobs`), Worker
    Storage/             PrivateStorage (path aman, nama UUID)
    Log/                 Logger (berkas, rotasi harian, redaksi data sensitif)
    Support/             Paginator, Str, Arr, Clock
  App/
    Controllers/
      Auth/              Login, Register, Password, Sso, RoleSwitch
      Mahasiswa/         Dashboard, Fair/<Form>Controller (16 form), Submission, Grade
      Dosen/             Dashboard, StudentList, Assessment, CourseScoring, Revision
      Admin/             Period, RegistrationWindow, StudentImport, Student, Lecturer, Assignment,
                         Recap, Confirmation, Report, Course, CourseMapping, Rubric, Setting, User,
                         Impersonation, AuditLog
      Pii/               FaipController
      FileController     (satu-satunya jalan membuka berkas: /files/{public_id}, lewat policy)
    Middleware/          SecurityHeaders, StartSession, VerifyCsrf, Authenticate, RequireRole,
                         EnsureActivePeriod, BlockWhileImpersonating
    Validation/          satu kelas aturan per form/aksi, contoh StoreOrganizationRules
    Models/              entitas sederhana (properti bertipe, readonly bila bisa)
    Repositories/        satu repository per agregat; semua SQL ada di sini
    Policies/            StudentPolicy, FairEntryPolicy, AssessmentPolicy, FilePolicy, ReportPolicy, UserPolicy
    Services/
      Scoring/ScoringService.php, RubricResolver.php
      Courses/CourseMappingService.php
      Recap/RecapService.php, StudiKasusCalculator.php
      Import/StudentImportService.php
      Faip/FaipService.php
      Audit/AuditLogger.php
      Auth/RoleSwitchService.php, ImpersonationService.php
      Listing/ListQuery.php   (pagination, pencarian, sort, filter dengan allowlist)
    Jobs/                ImportStudentsJob, SendActivationEmailJob, ExportReportJob
    Enums/               Role, FairStatus, AssessmentStatus, AssessorRole, Semester, Track
database/
  migrations/            berkas SQL berurutan: 0001_create_users.sql, ... (dicatat di tabel schema_migrations)
  seeders/               RoleSeeder, RefOptionSeeder, CompetencySeeder, RubricSeeder (Bakuan PII),
                         CourseSeeder, CourseMappingSeeder, GradeScaleSeeder, SettingSeeder
views/
  layouts/ (app.php, guest.php), auth/, mahasiswa/, dosen/, admin/, pii/, components/, errors/
lang/id/                 teks antarmuka dan pesan validasi
resources/
  js/{app.js, scoring.js, summernote-init.js, filters.js, data-table.js}
  scss/app.scss
storage/
  .htaccess                  Require all denied + engine off + noindex (SECURITY.md 8.2)
  private/  logs/  cache/    (di luar public/, tidak bisa diakses web)
tests/{Unit,Feature,Security,E2E}
```

### 3.1 Kontrak inti framework

- **Router:** `$router->get|post|put|patch|delete(pattern, [Controller::class, 'method'])->name()->middleware()`. Grup dengan prefix dan middleware. Parameter route bertipe (`{student:int}`); nilai yang tidak cocok menghasilkan 404. Override metode lewat field `_method` hanya untuk PUT/PATCH/DELETE dari form POST.
- **Request:** akses input lewat `$request->input()`, `query()`, `file()`; tidak ada akses langsung ke `$_GET/$_POST/$_FILES` di luar kelas Request.
- **Validator:** `$data = $this->validate($request, StoreOrganizationRules::rules())` mengembalikan hanya field yang tervalidasi (allowlist). Kegagalan → redirect balik dengan galat dan input lama (kecuali password), atau 422 JSON untuk AJAX.
- **Gate/Policy:** `$this->authorize('update', $entry)` memanggil method policy; hasil false → 403. Controller tanpa pemanggilan authorize ditolak oleh uji arsitektur.
- **Database:** `Connection` memakai PDO dengan `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, charset utf8mb4. `QueryBuilder` hanya menerima nama kolom dari allowlist/konstanta dan nilai lewat binding. Method `raw()` hanya menerima string literal dan wajib diberi komentar `// SAFE-RAW`.
- **View:** `View::render('dosen/scoring', $data)` dengan layout dan section. Semua output lewat `<?= e($x) ?>`. Satu-satunya pengecualian adalah `<?= sanitized_html($entry->narrative_html) ?>` untuk kolom `*_html`, lihat SECURITY.md bagian 5.
- **Sesi:** sesi PHP native dengan handler database, `session.use_strict_mode=1`, cookie `HttpOnly`, `Secure`, `SameSite=Lax`.
- **Error handling:** satu handler global. Produksi menampilkan halaman galat umum dan menulis detail ke log; tidak pernah menampilkan stack trace.
- **Container:** registry sederhana untuk service (konstruktor injection manual di `config/services.php`), tanpa reflection magic.

## 4. Model data

Skema dibuat lewat berkas SQL di `database/migrations` yang dijalankan `php bin/console migrate`. Semua tabel memakai InnoDB dan punya `created_at` serta `updated_at`. Foreign key wajib ada. Soft delete hanya dipakai untuk data yang bisa dihapus pengguna, yaitu entri FAIR dan pengguna.

| Tabel | Kolom penting | Aturan |
| --- | --- | --- |
| `users` | name, email, username, password, must_change_password, npm, nip, status, email_verified_at, sso_id, preferences (JSON, contoh filter terakhir) | email dan username unik |
| `roles`, `role_user` | slug: superadmin, admin, admin_pii, dosen, mahasiswa, calon; `roles.rank` (superadmin 40, admin 30, dosen 20, mahasiswa 10) | many-to-many; perpindahan peran hanya ke rank ≤ rank tertinggi akun |
| `impersonations` | impersonator_id, impersonated_id, reason, started_at, ended_at, ip | riwayat impersonate, append-only |
| `academic_periods` | academic_year (contoh "2026/2027"), semester (gasal/genap), starts_on, ends_on, is_active, is_closed | Hanya satu baris `is_active = 1` (dijaga service dan unique index pada kolom generated) |
| `registration_windows` | academic_period_id, track, opens_at, closes_at, quota, message | |
| `students` | user_id, cohort_year, track (rpl/reguler), admitted_period_id, fair_status, submitted_at, faip_id | unique user_id |
| `student_imports`, `student_import_rows` | file_path, imported_by, total, succeeded, failed, status; per baris: data, errors | |
| `assignments` | student_id, academic_period_id, dosen_id, role (pembimbing/penilai), active | unique (student_id, academic_period_id, role, active); CHECK lewat service: dosen pembimbing ≠ dosen penilai |
| `fair_*` | tabel per form: student_id, kolom isian, FK ke `ref_options`, kolom Summernote berpasangan `*_html` (disanitasi) dan `*_text` (teks polos), status | Satu tabel per form, nama: `fair_educations`, `fair_organizations`, `fair_awards`, `fair_trainings`, `fair_certificates`, `fair_ethics_references`, `fair_ethics_opinions`, `fair_qualifications`, `fair_teachings`, `fair_publications`, `fair_papers`, `fair_seminars`, `fair_innovations`, `fair_languages`; I.1 ada di `student_profiles`, VII di `students.submitted_at` |
| `fair_competencies` | entry_type, entry_id, competency_id | morph, unique (entry, competency) |
| `competencies` | code (contoh W.1.2.3), description, parent_id, unit (W1–W4/P) | code unik |
| `ref_options` | group, code, label, sort | unique (group, code); sumber semua dropdown |
| `rubric_versions` | name, effective_from, is_current | |
| `rubric_rules` | rubric_version_id, form, factor (P/Q/R/T), source_field, match_value / range_min / range_max, score, explanation | |
| `courses` | code, name, sks, sort, min_items | 6 baris (PROF, ETIK, K3LL, SEM, SK, PK) |
| `course_mappings` | course_id, form, competency_patterns (JSON, wildcard), all_entries (bool), extra_condition (JSON, contoh {"role":"pemateri"}) | dipakai kedua dosen |
| `item_scores` | assignment_id, course_id, entry_type, entry_id, p, q, r, t (stored generated = p*q*r), suggested_p/q/r, deviation_reason | unique (assignment_id, course_id, entry_type, entry_id); CHECK p,q,r BETWEEN 1 AND 4 |
| `direct_scores` | assignment_id, entry_type, entry_id, level, t | untuk II.1 dan II.2 (rubrik T langsung) |
| `assessment_submissions` | assignment_id, status (draft/submitted/reopened), submitted_at, rubric_version_id, reopened_by, reopen_reason | unique assignment_id |
| `final_grades` | student_id, academic_period_id, course_id, avg_pembimbing, avg_penilai, difference, final_value, letter, source (average/admin_decision), reason, confirmed_by, confirmed_at, rubric_version_id | unique (student_id, academic_period_id, course_id) |
| `grade_scales` | academic_period_id, letter, upper_bound | |
| `settings` | key, value (JSON) | contoh `score.difference_threshold`, `upload.max_kb`, `studikasus.weights` |
| `files` | public_id (UUID, unik), student_id, entry_type, entry_id, stored_path, original_name, mime, size, sha256, uploaded_by | Semua berkas bukti. URL hanya memakai `public_id`; `stored_path` tidak pernah dikirim ke browser |
| `jobs` | queue, payload (JSON), attempts, available_at, reserved_at, failed_at, error | antrean buatan sendiri |
| `sessions`, `rate_limits`, `schema_migrations` | tabel pendukung inti framework | |
| `audit_logs` | user_id, actor_id (Admin saat impersonate, selain itu sama dengan user_id), action, subject_type, subject_id, before (JSON), after (JSON), ip, user_agent, created_at | append-only (tidak ada update/delete dari aplikasi) |

## 5. Service utama

### 5.1 ScoringService

- `suggest(entry, course): {p, q, r}` membaca `rubric_rules` versi aktif dan nilai kolom entri, lalu mengembalikan skor usulan. Fungsi yang sama dipakai untuk layar dosen dan skor mandiri mahasiswa.
- `saveDraft(assignment, course, items[])` memvalidasi nilai 1–4, lalu melakukan upsert (`INSERT ... ON DUPLICATE KEY UPDATE` dengan binding) per (assignment, course, entry). **Fungsi ini tidak pernah menghapus baris** milik assignment lain. Kolom t dihitung oleh database.
- `submit(assignment)` memeriksa bahwa semua butir terisi dan `min_items` tiap mata kuliah terpenuhi. Setelah itu fungsi mengunci submission dan mencatat versi rubrik.
- Selain itu, fungsi ini memakai rubrik T langsung untuk II.1/II.2 dan memastikan alasan diisi bila skor menyimpang ≥ 2 tingkat dari usulan.

### 5.2 CourseMappingService

- `itemsFor(student, course)` mengembalikan daftar entri FAIR untuk satu mata kuliah berdasarkan `course_mappings`.
- Query ada di `FairEntryRepository`: join ke `fair_competencies` dan `competencies` dengan `code LIKE ? ESCAPE '\\'` (binding). Pola wildcard dari tabel diubah ke format LIKE dengan escape `%` dan `_`.
- Hasilnya identik untuk Pembimbing dan Penilai karena tidak bergantung pada siapa dosennya.

### 5.3 RecapService

- `courseSummary(student, period)` menghitung rata-rata T per dosen per mata kuliah, selisih, dan status terhadap threshold dari `settings`.
- `decide(student, course, action, value?, reason)` menjalankan salah satu dari dua keputusan: buka kembali assignment untuk ditinjau, atau tetapkan nilai Admin.
- `confirm(student, period)` dijalankan dalam satu transaksi. Fungsi ini menghitung ulang semua angka, menolak jika masih ada selisih yang belum diputuskan, menulis `final_grades`, dan mengunci nilai.
- `StudiKasusCalculator` menghitung nilai Studi Kasus dari komponennya dengan bobot di `settings`.

### 5.4 StudentImportService

Alurnya: `preview(file)` (PhpSpreadsheet, baca saja) → `commit(import)` (dijalankan sebagai `ImportStudentsJob` di tabel `jobs`, per batch 50 baris, setiap batch dalam transaksi) → kirim email aktivasi.

## 6. Alur status

```
FAIR:        draft ──ajukan──▶ submitted ──(Pembimbing kembalikan)──▶ draft
                                   │
                                   ▼ (penilaian berjalan)
Assessment:  draft ──submit──▶ submitted ──(Admin buka kunci, alasan)──▶ reopened ──submit──▶ submitted
Final grade: (tidak ada) ──konfirmasi──▶ confirmed ──(Super Admin buka, alasan)──▶ dihapus ke riwayat, dihitung ulang
Period:      draft ──aktifkan──▶ active ──tutup──▶ closed (baca-saja)
```

## 7. Routing

- Route didefinisikan di `config/routes.php` dan dikelompokkan per peran dengan prefix dan middleware:
  - `/mahasiswa/*` memakai `RequireRole:mahasiswa`;
  - `/dosen/*` memakai `RequireRole:dosen`;
  - `/admin/*` memakai `RequireRole:admin,superadmin`;
  - `/pii/*` memakai `RequireRole:admin_pii`.
- Router menolak (500 saat boot, gagal di uji) route di luar grup publik yang tidak punya middleware `Authenticate`.
- URL penilaian hanya memuat ID mahasiswa dan mata kuliah, misalnya `/dosen/students/{student}/courses/{course}`. Assignment dicari dari `Auth::id()` dan periode aktif.
- Semua aksi yang mengubah data memakai POST/PUT/PATCH/DELETE. Tidak ada route GET yang mengubah data.
- Perpindahan peran: `POST /role/switch` (field `role`). Impersonate: `POST /admin/impersonate/{user}` dan `POST /impersonate/leave`.
- Semua endpoint daftar menerima `search`, `sort`, `dir`, `page`, `per_page`, dan filter, lalu diproses oleh `ListQuery` dengan allowlist kolom per tabel. Respons dipakai DataTables (JSON) dan halaman ekspor.
- Controller memuat entitas dari repository berdasarkan ID (404 bila tidak ada), lalu memanggil `$this->authorize()` sebelum melakukan apa pun.

## 8. Lingkungan dan deployment

- Produksi memakai `APP_ENV=production`, `APP_DEBUG=false`, `display_errors=Off`, HTTPS wajib, dan document root `public/`.
- Apache hanya melayani `public/` dan meneruskan request ke `public/index.php`. Berkas `.env`, `storage/`, `vendor/`, `database/`, `config/`, dan `src/` tidak bisa diakses dari web (VirtualHost `Require all denied` untuk root aplikasi, ditambah `.htaccess` deny di root proyek dan `storage/`, lihat SECURITY.md bagian 8).
- Worker antrean: `php bin/console jobs:work` dijalankan supervisor/systemd. Tugas terjadwal: cron setiap menit menjalankan `php bin/console schedule:run` (bersihkan berkas import > 30 hari, kedaluwarsa sesi impersonate, rotasi log).
- Penyimpanan privat di `storage/private` untuk bukti, import, dan PDF: di luar document root, berkas tanpa ekstensi, eksekusi skrip dimatikan, dan hanya bisa dibuka lewat route `/files/{public_id}`.
- Backup database harian terenkripsi, disimpan 30 hari, dan restore diuji setiap semester.
- **Pengembangan lokal memakai WAMP (WampServer, Windows)**, sama dengan lingkungan pengembang saat ini:
  - Proyek di `C:\wamp64\www\webppi-next`. Buat VirtualHost (menu WAMP *Your VirtualHosts*) `webppi.test` dengan `DocumentRoot` ke `C:/wamp64/www/webppi-next/public`, bukan ke root proyek. Tambahkan `127.0.0.1 webppi.test` ke berkas hosts.
  - Karena folder proyek berada di bawah `www`, root proyek wajib punya `.htaccess` berisi `Require all denied` supaya `http://localhost/webppi-next/.env` atau `/storage/...` tidak bisa dibuka.
  - Pilih versi PHP 8.6 (atau 8.5 bila addon 8.6 belum ada) dan MySQL 8.4 lewat menu/addon WampServer. Aktifkan modul Apache `rewrite_module` dan `headers_module`, serta ekstensi PHP pdo_mysql, mbstring, intl, fileinfo, sodium, curl, zip, gd.
  - Email uji dikirim ke `FakeMailer` (ditulis ke `storage/logs/mail.log`) atau SMTP lokal seperti smtp4dev.
  - Worker dan perintah CLI dijalankan dari terminal dengan `php` milik WAMP, misalnya `C:\wamp64\bin\php\php8.x.y\php.exe bin/console jobs:work`.
- CI menjalankan php-cs-fixer, PHPStan level 8, PHPUnit (termasuk grup `security`), `composer audit`, dan `npm audit` di setiap push, pada PHP 8.5 dan 8.6.

### 8.1 Instalasi baru dan akun Super Admin

Satu perintah menyiapkan instalasi baru:

```bash
php bin/console install
```

Urutannya:

1. Memeriksa versi PHP, ekstensi wajib, dan bahwa `.env` ada (jika belum, menyalin dari `.env.example` lalu berhenti dan meminta pengisian kredensial database).
2. Membuat `APP_KEY` bila kosong (`key:generate`).
3. Menjalankan `migrate` dan `db:seed` (data referensi saja, tanpa akun pengguna).
4. Menjalankan `storage:secure` (membuat folder `storage/*`, `.htaccess` pengaman, dan izin folder).
5. Memanggil `admin:create` bila belum ada akun Super Admin.

`php bin/console admin:create` juga bisa dijalankan sendiri:

- Meminta nama, username, dan email (atau lewat opsi `--name`, `--username`, `--email`). Email dan username divalidasi dan harus unik.
- Meminta password dua kali secara tersembunyi (di Windows/WAMP memakai input tersembunyi PowerShell, di Linux `stty -echo`). Dengan opsi `--generate`, script membuat password acak 20 karakter dan menampilkannya sekali.
- Password harus memenuhi aturan SECURITY.md bagian 2 (minimal 10 karakter, tidak ada di daftar bocor bila pemeriksaan aktif).
- Membuat baris `users` (status aktif, `must_change_password = 1`) dan `role_user` dengan peran `superadmin`, dalam satu transaksi.
- Menolak berjalan bila sudah ada Super Admin aktif, kecuali dengan `--additional` (untuk menambah Super Admin kedua) yang meminta konfirmasi.
- Kode keluar 0 bila sukses dan bukan 0 bila gagal, sehingga bisa dipakai di script deployment.

Contoh di WAMP:

```powershell
cd C:\wamp64\www\webppi-next
C:\wamp64\bin\php\php8.x.y\php.exe bin\console install
```

## 9. Migrasi dari engine lama

Migrasi dibuat sebagai command `php bin/console legacy:import` yang idempoten. Command ini membaca database lama `2022ppirpl` lewat koneksi PDO kedua.

1. Bersihkan data: baris ganda `tbl_bimbing`/`tbl_pengujirpl`, nilai `OrgLevel` kosong, kode enum `lbih10`/`lbih240`/`Loc`, dan akun uji.
2. Untuk pengguna, `tipe_user` (4 huruf y/n) dipecah menjadi `role_user`. Hash bcrypt lama tetap valid lewat `password_verify()` dan di-rehash ke Argon2id saat login (`password_needs_rehash()`).
3. Entri FAIR dipindah ke tabel `fair_*`. String `kompetensi` dipecah menjadi `fair_competencies`. Berkas bukti disalin ke disk privat dengan nama UUID.
4. `tbl_nilaimkrpl` dipindah ke `item_scores` (t dihitung ulang), dan `tbl_nilairplsiak` ke `final_grades` dengan `source = 'legacy'`.
5. Rekonsiliasi: jumlah baris dan total per mahasiswa harus sama sebelum rilis.

## 10. Pengujian

- **Core:** Router, Validator, QueryBuilder (binding dan allowlist), View `e()`, Csrf, Session, RateLimiter, Paginator, Migrator. Inti framework buatan sendiri wajib punya cakupan uji ≥ 90%.
- **Unit:** setiap aturan di `rubric_rules` untuk setiap form dan faktor, `StudiKasusCalculator`, dan threshold.
- **Feature** (PHPUnit, request dijalankan langsung lewat `Application::handle()` dengan database uji): matriks peran × route (403 untuk yang tidak berhak), dosen yang tidak ditugaskan, upsert yang tidak menyentuh assignment lain, konfirmasi yang diblokir oleh selisih, dan import dengan baris galat.
- **Keamanan:** lihat SECURITY.md bagian 11.
- **E2E (Playwright):** registrasi (Turnstile test key) → FAIR → ajukan → 2 dosen menilai → selisih → keputusan Admin → konfirmasi → laporan.
