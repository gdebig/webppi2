# SECURITY — Web PPI FT UI (engine baru)

Versi 1.1 · 3 Desember 2026. Aplikasi dibangun dengan PHP MVC buatan sendiri tanpa framework (ARCHITECTURE.md), sehingga setiap kontrol di bawah harus diimplementasikan di `src/Core` atau `src/App` dan diuji sendiri. Dokumen ini wajib dipatuhi oleh setiap perubahan kode. Jika sebuah aturan di sini tidak bisa dipenuhi, berhenti dan tanyakan ke pemilik proyek. Jangan melemahkan kontrol.

## 1. Prinsip

1. **Server adalah satu-satunya sumber kebenaran.** Skor, rata-rata, selisih, nilai akhir, status, dan identitas dosen selalu dihitung atau dibaca di server. Data dari browser hanya dianggap usulan.
2. **Tolak secara default.** Setiap route punya middleware peran (`RequireRole`), dan setiap akses ke data punya policy yang dipanggil lewat `authorize()`. Tidak ada endpoint tanpa otorisasi.
3. **Tidak ada SQL mentah dari input.** Query hanya lewat repository yang memakai PDO prepared statement (`Core\Database`), dengan `PDO::ATTR_EMULATE_PREPARES = false`.
4. **Escape output, sanitasi HTML.** Teks biasa di-escape. HTML dari Summernote disanitasi dengan allowlist.
5. **Semua aksi penting tercatat** di audit log.

## 2. Autentikasi

| Kontrol | Ketentuan |
| --- | --- |
| Captcha | Cloudflare Turnstile di registrasi, login, dan lupa password, serta setelah 3 kali gagal login. Token divalidasi di server ke `https://challenges.cloudflare.com/turnstile/v0/siteverify` sebelum logika lain berjalan. Kunci di `.env` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`). Lingkungan uji memakai test key resmi Turnstile |
| Rate limit | Login: 5 percobaan per menit per (username, IP), lalu kunci 15 menit. Registrasi: 3 akun per IP per jam. Lupa password: 3 per jam per email |
| Password | `password_hash($p, PASSWORD_ARGON2ID)` lewat `Core\Security\Hasher`. Panjang minimal 10 karakter, dan dicek ke daftar password bocor (Have I Been Pwned, k-anonymity: hanya 5 karakter awal hash SHA-1 yang dikirim; bisa dimatikan di `settings`). Hash bcrypt lama diverifikasi dengan `password_verify()` dan di-rehash otomatis saat login bila `password_needs_rehash()` |
| Sesi | Sesi PHP native dengan handler database. `session.use_strict_mode=1`, `session.use_only_cookies=1`, cookie `HttpOnly`, `Secure`, `SameSite=Lax`, nama cookie khusus (`__Host-webppi`). `session_regenerate_id(true)` setelah login, pindah peran, dan impersonate. Idle timeout 60 menit. Logout menghapus data sesi dan cookie |
| Aktivasi dan reset | Token sekali pakai, kedaluwarsa 60 menit, dikirim lewat email |
| Status akun | Akun yang belum terkonfirmasi, ditolak, atau di luar periode tidak bisa login, dan pesan yang tampil spesifik |
| SSO UI | Dipetakan ke akun lokal berdasarkan email/NIP. Tidak membuat akun dengan peran tinggi secara otomatis |
| Pesan galat | Login gagal memakai pesan umum ("username atau password salah"), tetapi alasan status akun tetap ditampilkan setelah kredensial benar |

## 3. Otorisasi

- Middleware `RequireRole:<slug>` dipasang per grup route. Router menolak route non-publik tanpa `Authenticate`. Peran disimpan di `role_user`.
- Policy (kelas di `src/App/Policies`, didaftarkan di `Gate`) yang wajib ada:
  - `StudentPolicy`: mahasiswa sendiri, dosen yang ditugaskan, Admin.
  - `FairEntryPolicy`: hanya pemilik yang boleh mengubah, dan hanya saat status Draf.
  - `AssessmentPolicy`: dosen hanya untuk assignment miliknya di periode aktif, dan hanya selama submission belum terkunci.
  - `FilePolicy`: mengikuti policy pemilik entri.
  - `ReportPolicy`: hanya Admin dan Super Admin.
- **Perpindahan peran** divalidasi di server lewat `RoleSwitchService` terhadap `role_user` dan tingkatan peran (PRD bagian 2). Peran aktif disimpan di sesi, bukan di cookie atau parameter request. Sesi di-regenerate setelah pindah peran. Mahasiswa tidak bisa pindah peran, dan Dosen tidak bisa pindah ke Admin.
- **Impersonate** (PRD FR-AUTH-09):
  - hanya Admin/Super Admin, hanya ke akun berperan Mahasiswa atau Dosen yang aktif, dengan alasan wajib;
  - dijalankan lewat `ImpersonationService` dan route POST; ID admin asli disimpan di sesi server (`impersonator_id`), sesi di-regenerate saat mulai dan selesai;
  - tidak bisa bertingkat, berakhir otomatis setelah 30 menit;
  - middleware `BlockWhileImpersonating` menolak Ajukan FAIR, Submit nilai, ubah password/email, Kirim FAIP, serta seluruh route `/admin/*` sampai Admin kembali;
  - semua aksi tulis mencatat `actor_id` (Admin) dan `user_id` (yang ditiru) di audit log, dan kolom `updated_by` memakai Admin sebagai pelaku.
- **Identitas dosen tidak pernah dibaca dari URL, query string, atau field form.** Assignment selalu dicari dari `Auth::id()` (ID pengguna di sesi server).
- Pembimbing ≠ Penilai untuk satu mahasiswa pada satu periode, dan penugasan ganda ditolak. Aturan ini divalidasi di service dan dijaga unique index.
- Penilai tidak bisa membaca `item_scores` milik Pembimbing, dan sebaliknya, sebelum keduanya submit.
- Buka kunci submission dan buka kembali periode atau nilai akhir hanya bisa dilakukan Admin/Super Admin dengan alasan wajib, dan tercatat di audit.

## 4. SQL injection

- Dilarang: menggabungkan input ke string SQL, `PDO::query()`/`exec()` dengan input, `QueryBuilder::raw()` yang memuat input, dan nama kolom/tabel/arah sort dari request tanpa allowlist. Semua nilai lewat placeholder `?` atau `:nama`.
- Pengecualian hanya untuk ekspresi statis tanpa input. Pengecualian harus diberi komentar `// SAFE-RAW: <alasan>` dan direview.
- Kolom untuk sort dan filter dari request harus melewati allowlist di kelas aturan validasi dan di `ListQuery`. Arah sort hanya `asc`/`desc`.
- Pencarian tabel memakai `where(... 'like', '%'.$escaped.'%')` dengan binding pada kolom allowlist. `per_page` dibatasi ke 10/25/50/100, dan nomor halaman divalidasi sebagai bilangan bulat positif.
- Pola kompetensi (`W.1.2.%`) dibaca dari tabel `course_mappings`. Karakter `%` dan `_` dari input di-escape sebelum dipakai di LIKE.
- PHPStan level 8 dengan aturan kustom (dan `grep` di CI) memeriksa larangan di atas: tidak ada `->query(`/`->exec(` dengan variabel, tidak ada interpolasi string di argumen SQL.

## 5. XSS

- View PHP: semua output lewat `<?= e($x) ?>` (`htmlspecialchars` dengan `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Dilarang `<?= $x ?>` tanpa `e()`. Satu-satunya pengecualian adalah `<?= sanitized_html($x) ?>` untuk kolom `*_html` yang sudah melewati sanitizer, dengan komentar `<?php /* SANITIZED: <kolom> */ ?>`. Uji CI memindai `views/` untuk `<?=` tanpa `e(` atau `sanitized_html(`.
- **Summernote:** konten disanitasi dengan HTMLPurifier (`ezyang/htmlpurifier`, dibungkus `Core\Security\HtmlSanitizer`, profil `fair`) **saat disimpan**, lalu disimpan ke kolom `*_html`. Salinan teks polos disimpan ke `*_text`.
  - Elemen yang diizinkan: `p, br, b, strong, i, em, u, ul, ol, li, a[href], table, thead, tbody, tr, th, td, blockquote`.
  - `href` hanya `http`/`https`, dan sanitizer menambahkan `rel="noopener noreferrer"`.
  - Yang ditolak: `script, style, iframe, object, embed, img` (unggah gambar dimatikan), semua atribut `on*`, `style`, `class`, `data:` URL, dan `javascript:` URL.
  - Batas panjang per field (default 5.000 karakter teks polos) dicek di browser dan server.
- Data yang disisipkan ke JavaScript memakai atribut `data-*` berisi `e(json_encode($x, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR))`. Jangan pernah menggabungkan string ke skrip inline.
- CSP ketat (bagian 7). Skrip hanya dari origin sendiri dan `challenges.cloudflare.com`.

## 6. CSRF dan metode HTTP

- Middleware `VerifyCsrf` aktif untuk semua request POST/PUT/PATCH/DELETE. Token 32 byte dari `random_bytes`, disimpan di sesi, dibandingkan dengan `hash_equals`, dirotasi saat login. Form memakai `csrf_field()`; AJAX autosave mengirim header `X-CSRF-TOKEN` dari `<meta name="csrf-token">`. Token salah → 419.
- Aksi yang mengubah data hanya lewat POST/PUT/PATCH/DELETE. Hapus memakai form POST dengan `method_field('DELETE')` dan dialog konfirmasi.
- Tidak ada route GET yang mengubah state.

## 7. Header HTTP (middleware `SecurityHeaders`, dipasang global)

```
Content-Security-Policy: default-src 'self'; script-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'
Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
```

`'unsafe-inline'` untuk style dibutuhkan oleh Summernote. Jika memungkinkan, tinjau ulang dan ganti dengan nonce.

## 8. Berkas unggahan

Prinsip: **berkas yang disubmit tidak pernah bisa dibuka lewat URL langsung.** Satu-satunya jalan adalah lewat aplikasi, setelah login dan lolos policy.

### 8.1 Validasi saat unggah

- Hanya PDF, JPG, dan PNG. Validasi berdasarkan isi berkas (MIME dari `finfo_file()` dan magic bytes), bukan dari ekstensi atau header `Content-Type` dari browser. Pastikan juga `is_uploaded_file()`. Ukuran maksimal diambil dari `settings.upload.max_kb` (default 2048), dicek di server, plus `upload_max_filesize` dan `post_max_size` di `php.ini`.
- Gambar JPG/PNG di-encode ulang dengan GD (membuang metadata dan payload tersisip). PDF yang memuat JavaScript (`/JS`, `/JavaScript`, `/Launch`, `/EmbeddedFile`) ditolak.
- Nama berkas asli tidak pernah dipakai di disk. Nama asli disimpan di database saja, setelah dibersihkan dari karakter kontrol dan path.

### 8.2 Penyimpanan

- Berkas disimpan **di luar document root**: `storage/private/fair/{student_id}/{uuid}` (UUID v4 dari `random_bytes`) **tanpa ekstensi**, sehingga server web tidak punya handler untuk mengeksekusinya. Tipe asli disimpan di tabel `files`.
- Tabel `files` menyimpan: `public_id` (UUID acak, bukan ID berurutan), owner (`student_id`), `entry_type`, `entry_id`, `stored_path`, `original_name`, `mime`, `size`, `sha256`, `uploaded_by`, `created_at`.
- Izin folder: `storage/` hanya bisa dibaca/ditulis oleh akun layanan Apache/PHP. Di Linux `0750` untuk folder dan `0640` untuk berkas, tanpa bit eksekusi. Di Windows (WAMP) izin NTFS hanya untuk akun layanan Apache dan administrator.
- **Lapisan pertahanan berlapis** jika folder pernah terekspos karena konfigurasi salah: setiap folder di bawah `storage/` berisi `.htaccess` berikut (dibuat oleh `bin/console storage:secure` dan diperiksa di CI):

```apache
# storage/.htaccess — tolak semua akses web langsung
Require all denied
Options -Indexes -ExecCGI -Includes
<IfModule mod_php.c>
  php_flag engine off
</IfModule>
RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pl .py .cgi .sh .asp .aspx .jsp
RemoveType    .php .phtml .php3 .php4 .php5 .php7 .php8 .phar
SetHandler none
<IfModule mod_headers.c>
  Header set X-Robots-Tag "noindex, nofollow, noarchive"
  Header set X-Content-Type-Options "nosniff"
</IfModule>
```

- Konfigurasi Apache utama (VirtualHost) juga menolak folder itu, sehingga perlindungan tidak bergantung pada `.htaccess` saja:

```apache
<Directory "${APP_ROOT}">
  Require all denied
  AllowOverride None
</Directory>
<Directory "${APP_ROOT}/public">
  Require all granted
  Options -Indexes -ExecCGI
  AllowOverride FileInfo
</Directory>
<Directory "${APP_ROOT}/storage">
  Require all denied
  Options None
  php_admin_flag engine off
</Directory>
```

- Dump database, backup, berkas import, dan log juga berada di `storage/` atau di luar folder aplikasi, tidak pernah di bawah `public/`.

### 8.3 Akses dan unduhan

- URL berkas selalu berbentuk route aplikasi, misalnya `/files/{public_id}` atau `/files/{public_id}/download`. **Tidak ada URL yang menunjuk ke path fisik**, dan path fisik tidak pernah tampil di HTML, JSON, atau pesan galat.
- `FileController::show` berjalan di grup `Authenticate`, mencari berkas berdasarkan `public_id`, memanggil `FilePolicy` (pemilik, dosen yang ditugaskan, Admin), memastikan path hasil `realpath()` tetap di dalam `storage/private`, lalu mengalirkan isi berkas dengan `readfile()`/stream. Berkas yang tidak ada atau tidak berhak menghasilkan 404 (bukan 403) supaya keberadaannya tidak bocor.
- Header respons berkas: `Content-Type` dari database (bukan dari ekstensi), `Content-Disposition: inline; filename="<nama asli yang di-escape>"` untuk PDF/gambar atau `attachment` untuk unduhan, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, `X-Robots-Tag: noindex, nofollow`, `Content-Security-Policy: default-src 'none'; sandbox`.
- Unduhan berkas dicatat di audit log (siapa, berkas mana, kapan) dan dibatasi rate limit per pengguna.
- `public/robots.txt` berisi `Disallow: /files/` dan `Disallow: /storage/`. Semua halaman setelah login juga mengirim `X-Robots-Tag: noindex, nofollow`. Ini tambahan saja; perlindungan utamanya adalah login dan policy.
- Berkas import XLSX/CSV divalidasi tipe dan ukurannya (maks 5 MB), disimpan dengan aturan yang sama, diproses oleh worker `jobs`, lalu dihapus setelah 30 hari.

## 9. Rahasia, audit, dan operasional

### 9.1 `.gitignore` dan rahasia di repositori

Repositori wajib punya `.gitignore` di root sejak commit pertama, supaya sinkronisasi (git push/pull, sinkronisasi folder) tidak pernah membawa berkas yang bisa berisi kredensial atau data pribadi. Isi minimal:

```gitignore
# Rahasia dan konfigurasi lokal
.env
.env.*
!.env.example
config/*.local.php
*.pem
*.key
*.p12
*.pfx
auth.json

# Data pengguna, unggahan, log, backup, dump
storage/private/**
storage/logs/**
storage/cache/**
storage/sessions/**
storage/backups/**
!storage/**/.gitkeep
!storage/**/.htaccess
*.sql
!database/migrations/*.sql
*.sql.gz
*.dump
*.bak
*.log

# Dependensi dan hasil build
vendor/
node_modules/
public/build/
public/hot

# Uji dan alat
.phpunit.cache/
.phpunit.result.cache
coverage/
playwright-report/
test-results/
.php-cs-fixer.cache

# Editor dan OS
.idea/
.vscode/
*.swp
.DS_Store
Thumbs.db
desktop.ini
```

- `.env.example` di-commit dan hanya berisi nama variabel dengan nilai kosong atau contoh palsu.
- `storage/` tetap ada di repositori hanya sebagai kerangka folder: berkas `.gitkeep` dan `.htaccess` pengaman.
- CI menjalankan pemindai rahasia (misalnya `gitleaks detect`) di setiap push dan menolak commit yang memuat pola kunci, password, atau token. Disarankan memasang hook pre-commit yang sama di komputer pengembang.
- Jika rahasia sempat ter-commit, anggap bocor: ganti (rotate) kredensialnya, baru bersihkan riwayat git.

### 9.2 Akun Super Admin pertama (instalasi baru)

- Tidak ada akun bawaan dengan password tetap di kode, migrasi, atau seeder.
- Akun pertama dibuat dengan script CLI `php bin/console admin:create` (lihat ARCHITECTURE.md bagian 8.1). Script hanya bisa dijalankan dari command line (`PHP_SAPI === 'cli'`), tidak pernah lewat web.
- Password dimasukkan secara tersembunyi (tidak tampil di layar dan tidak masuk riwayat shell), atau dibuat acak oleh script dan ditampilkan sekali saja. Password tidak pernah diterima sebagai argumen command line dan tidak ditulis ke log.
- Akun yang dibuat ditandai `must_change_password = 1`, sehingga wajib ganti password saat login pertama.
- Pembuatan akun tercatat di audit log dengan pelaku `system:cli`.

### 9.3 Operasional lain

- Semua rahasia ada di `.env` dan tidak pernah di-commit: kredensial DB, kunci Turnstile, kredensial API PII, dan SMTP. `.env.example` hanya berisi nama variabel.
- Integrasi FAIP ke PII wajib lewat HTTPS. Jika PII belum mendukung HTTPS, fitur dimatikan lewat `settings` dan dicatat sebagai risiko.
- Audit log (append-only) mencatat:
  - login berhasil/gagal;
  - perubahan peran dan perpindahan peran aktif;
  - mulai dan selesai impersonate, beserta setiap aksi tulis di dalamnya;
  - penugasan dosen;
  - simpan/submit/buka kunci nilai;
  - keputusan selisih;
  - konfirmasi;
  - import;
  - ekspor laporan;
  - perubahan rubrik, pemetaan, dan pengaturan.
- Log aplikasi tidak boleh memuat password, token, atau isi berkas.
- Dump database dan backup tidak pernah berada di bawah `public/`.
- `composer audit` dan `npm audit` dijalankan di CI. Dependensi diperbarui setiap bulan.

## 9a. Kontrol inti framework buatan sendiri

Karena tidak memakai framework, kontrol berikut wajib ada di `src/Core` dan punya uji unit:

- `Request` adalah satu-satunya pembaca superglobal; `Response` mengatur status, header, dan cookie.
- Router mengembalikan 404 untuk route/parameter tidak cocok dan 405 untuk metode salah, tanpa membocorkan detail.
- Handler galat global: produksi tidak pernah menampilkan pesan exception, path, atau SQL.
- `RateLimiter` berbasis tabel `rate_limits` dengan pembaruan atomik (`INSERT ... ON DUPLICATE KEY UPDATE`).
- `Turnstile` memanggil siteverify lewat `HttpClientInterface` dengan timeout 5 detik; gagal jaringan berarti tolak.
- Redirect hanya ke path internal (tolak URL absolut dari input untuk mencegah open redirect).
- Logger meredaksi kunci `password`, `token`, `secret`, `_token`, dan isi berkas.

## 10. Pemetaan temuan engine lama

| Temuan lama | Kontrol |
| --- | --- |
| K1, M1 cek `&&` meloloskan semua pengguna | Bagian 3 |
| K2 SQL injection `$mhs_id` di `$where` | Bagian 4 |
| K3, D6 nilai dari input tersembunyi | Prinsip 1 |
| K4, A5 CSRF mati, hapus lewat GET | Bagian 6 |
| K5, D8 dokumen terbuka lewat ID atau URL langsung, indeks tanpa login | Bagian 3, 8 (berkas di luar document root, tanpa direct link, `.htaccess` deny + engine off, noindex) |
| K6 kredensial API di kode, HTTP | Bagian 9 |
| K7 dump SQL di web root | Bagian 9 |
| K8 mode development, framework usang | `APP_DEBUG=false`, `display_errors=Off`, PHP 8.6 (min 8.5), inti MVC buatan sendiri yang diuji |
| D2 `dosen_id` dari URL | Bagian 3 |
| D3 simpan menghapus nilai peran lain | Upsert per assignment (ARCHITECTURE.md 5.1) |
| D4, R5 dosen ganda | Bagian 3 |
| D5 nilai tidak terkunci | Bagian 3 (buka kunci beralasan) |

## 11. Uji keamanan wajib (harus lulus sebelum merge ke main)

1. Matriks peran × route: setiap kombinasi yang tidak berhak mendapat 403 atau redirect ke login. Termasuk matriks perpindahan peran (Mahasiswa → apa pun ditolak, Dosen → Admin ditolak) dan impersonate (Admin → Admin ditolak, aksi terblokir saat impersonate ditolak).
2. Dosen A tidak bisa membuka, menyimpan, atau submit nilai mahasiswa yang hanya ditugaskan ke dosen B, termasuk dengan memanipulasi ID di request.
3. Payload SQLi (`' OR 1=1 --`, `1; DROP TABLE`, payload UNION) di setiap field teks, filter, dan sort tidak mengubah hasil query dan tidak menimbulkan galat 500.
4. Payload XSS (`<script>`, `<img onerror>`, `javascript:` di href, SVG) di setiap field teks dan Summernote tersimpan dalam keadaan bersih dan tidak tereksekusi saat ditampilkan.
5. Request POST tanpa token CSRF ditolak (419).
6. Berkas `.php` yang diganti nama menjadi `.pdf`, PDF berisi JavaScript, dan berkas melebihi batas ukuran, ditolak.
6a. Request langsung ke path fisik berkas (`/storage/...`, `/../storage/...`, dengan nama UUID yang benar) mendapat 403/404; berkas `.php` yang ditaruh manual di `storage/` tidak tereksekusi; `/files/{public_id}` tanpa login diarahkan ke login, dan dengan akun yang tidak berhak mendapat 404; respons berkas memuat `X-Robots-Tag: noindex`.
6b. `.gitignore` memuat `.env`, `storage/private`, dump SQL, dan `vendor/`, tetapi berkas `database/migrations/*.sql` tetap ter-commit; pemindai rahasia di CI lulus; `admin:create` menolak dijalankan lewat web dan menolak password lemah.
7. Registrasi/login tanpa token Turnstile valid ditolak. Rate limit aktif setelah batasnya tercapai.
8. Mengubah angka di browser (rata-rata, bobot, nilai akhir) tidak memengaruhi hasil di database.
9. Pemindaian OWASP ZAP baseline tanpa temuan High sebelum rilis.
