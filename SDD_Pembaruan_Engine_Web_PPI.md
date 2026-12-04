# SDD Pembaruan Engine Web PPI FT UI

Versi 3 Desember 2026 · Gde Dharma

## 1. Ringkasan

Engine baru Web PPI FT UI dibangun ulang sebagai aplikasi fullstack **PHP 8.6 berparadigma MVC yang ditulis dari nol, tanpa framework**, dengan MySQL 8.4 LTS, Bootstrap 5.3.9, dan editor Summernote. Pengembangan lokal memakai WAMP. Tujuannya menutup celah keamanan engine lama, memperbaiki semua bug yang tercatat, dan membuat penilaian dosen konsisten dengan Bakuan PII (T = P × Q × R).

Perubahan utama dibanding engine lama:

- **Keamanan:** hak akses per peran lewat middleware dan policy, captcha di registrasi dan login, perlindungan SQL injection, XSS, dan CSRF di semua form, serta audit log.
- **Administrasi akademik:** tahun ajaran dan semester aktif, periode registrasi, import mahasiswa yang diterima, dan filter mahasiswa per angkatan atau semester diterima.
- **Penilaian:** skor P, Q, R terisi otomatis dari satu tabel rubrik bersama, dihitung di server, sama untuk Pembimbing dan Penilai, dan dikunci setelah submit.
- **Laporan:** rekap nilai per mata kuliah dan rekap nilai akhir per mahasiswa, bisa difilter dan diekspor.

**Acuan:** [SDD Web PPI FT UI (engine saat ini)](https://claude.ai/artifact/GCzMd2sDTcfhKBHGFJQ7zE), Bakuan Penilaian Insinyur Profesional PII, panduan prodi "Penyetaraan Portofolio RPL dengan Mata Kuliah", dan keputusan prodi tanggal 3 Desember 2026.

**Ruang lingkup:** modul registrasi, FAIR (16 form + Rekapitulasi + Lampiran), penilaian RPL, rekap dan laporan, administrasi akademik, serta integrasi FAIP PII. Modul Tugas Akhir/Praktik Keinsinyuran ikut dibangun ulang sejauh nilainya masuk ke rekap Studi Kasus.

Pengguna: kurang dari 100 orang per angkatan, dengan beban puncak di sekitar tenggat semester.

## 2. Arsitektur dan teknologi

Aplikasi tetap monolit MVC yang dirender di server, tetapi semua aturan bisnis (hak akses, skor, rekap) dipindah dari view ke lapisan service di server. View hanya menampilkan data dan membantu pengisian lewat JavaScript.

| Komponen | Pilihan | Alasan |
| --- | --- | --- |
| Bahasa | PHP 8.6 (rilis 19 Nov 2026), minimal 8.5 | Versi terbaru. Tanpa framework, tidak ada lagi batasan versi dari Laravel. Bila ada pustaka yang belum mendukung 8.6, produksi memakai 8.5 (dukungan aktif s.d. 31 Des 2027) |
| Arsitektur MVC | MVC buatan sendiri di `src/Core`: router, middleware, controller, view PHP, akses database PDO, validator, sesi, CSRF, policy, antrean, CLI | Sesuai permintaan: tanpa Laravel, CodeIgniter, atau framework lain. Inti kecil dan eksplisit, setiap bagian diuji |
| Database | MySQL 8.4 LTS, semua tabel InnoDB, utf8mb4, akses lewat PDO prepared statement | Transaksi dan foreign key; engine lama mencampur MyISAM dan tidak punya foreign key |
| Web server | Apache 2.4 (`mod_rewrite`, `mod_headers`), document root hanya `public/` | Sama dengan WAMP di lokal |
| Frontend | Bootstrap 5.3.9 (rilis 11 Nov 2026) | Versi stabil terbaru. Bootstrap 6 masih alpha 2 (23 Nov 2026), belum untuk produksi |
| Editor teks | Summernote 0.9.1, build `summernote-bs5` | Menggantikan semua textarea; butuh jQuery, dimuat hanya di halaman yang memakai editor |
| Tabel data | DataTables (Bootstrap 5) dengan server-side processing | Pagination, cari, urut, ekspor tanpa memuat semua baris |
| Pustaka pendukung | HTMLPurifier, PhpSpreadsheet, dompdf, PHPMailer, phpdotenv | Hanya untuk tugas yang berisiko jika ditulis sendiri (sanitasi HTML, XLSX, PDF, SMTP) |
| Captcha | Cloudflare Turnstile (alternatif: Google reCAPTCHA v3) | Diverifikasi di server; lihat bagian 4 |
| Berkas | `storage/private` di luar document root, tanpa direct link, diunduh lewat `/files/{id}` | Bukti FAIR tidak bisa dibuka lewat URL langsung; lihat bagian 4.3 |

Versi diperiksa 3 Desember 2026 dari [php.net](https://www.php.net/supported-versions.php), [blog Bootstrap](https://blog.getbootstrap.com/), dan [rilis Summernote](https://github.com/summernote/summernote/releases).

**Struktur kode (PHP MVC tanpa framework):**

- `public/index.php` sebagai front controller tunggal; `public/.htaccess` mengarahkan semua request ke sana.
- `src/Core` untuk inti framework buatan sendiri: Router, Request/Response, pipeline middleware, base Controller, View (template PHP dengan escape `e()`), Database (PDO), Validator, Session, Csrf, Auth/Gate, RateLimiter, Queue, Mailer, Logger.
- `src/App/Controllers/{Mahasiswa,Dosen,Admin,Auth}` untuk controller tipis per peran.
- `src/App/Validation` untuk aturan validasi tiap form, dan `src/App/Policies` untuk aturan siapa boleh melihat atau mengubah apa.
- `src/App/Services` untuk logika bisnis: `ScoringService` (rubrik P, Q, R), `CourseMappingService` (pemetaan dokumen ke MK), `RecapService` (rekap dan selisih), `StudentImportService` (import mahasiswa).
- `src/App/Repositories` sebagai satu-satunya tempat SQL, selalu dengan prepared statement.
- `views/{mahasiswa,dosen,admin}` untuk template PHP, `resources/js/scoring.js` untuk bantuan populasi nilai.
- `database/migrations` (berkas SQL) dan `database/seeders` untuk skema, rubrik Bakuan, dan data awal, dijalankan lewat `php bin/console`.
- `storage/` untuk berkas unggahan, import, log, dan backup, di luar document root.

**Lingkungan:** `APP_ENV=production`, `APP_DEBUG=false`, dan `display_errors=Off` di server, HTTPS wajib, document root hanya `public/`, dump SQL dan berkas lain di luar document root. **Pengembangan lokal memakai WAMP (WampServer)**: proyek di `C:\wamp64\www\webppi-next`, VirtualHost `webppi.test` dengan DocumentRoot ke folder `public/`, PHP 8.6 (atau 8.5) dan MySQL 8.4 dipilih lewat menu/addon WampServer, modul Apache `rewrite` dan `headers` aktif. Karena proyek berada di bawah `www`, root proyek wajib punya `.htaccess` `Require all denied` supaya `.env`, `storage/`, dan kode tidak bisa dibuka dari `http://localhost/...`.

## 3. Peran dan hak akses

Setiap halaman dan aksi dilindungi dua lapis: middleware memeriksa peran, lalu policy memeriksa hubungan pengguna dengan data yang dibuka. Pemeriksaan `&&` di setiap method (engine lama) dihapus seluruhnya.

| Peran | Bisa melakukan | Tidak bisa |
| --- | --- | --- |
| Calon peserta | Registrasi saat periode registrasi dibuka, melengkapi data awal, konfirmasi | Mengakses FAIR dan nilai |
| Mahasiswa | Mengisi dan mengubah FAIR miliknya sampai diajukan, melihat status dan nilai akhirnya sendiri | Melihat data mahasiswa lain atau halaman dosen dan admin |
| Dosen Pembimbing | Membaca FAIR dan menilai mahasiswa yang ditugaskan kepadanya sebagai Pembimbing | Menilai mahasiswa lain, menilai sebagai Penilai pada mahasiswa yang sama |
| Dosen Penilai | Menilai mahasiswa yang ditugaskan kepadanya sebagai Penilai | Membaca atau menilai mahasiswa lain |
| Admin prodi | Tahun ajaran, periode, import, seleksi, penugasan dosen, rekap, konfirmasi, laporan | Mengubah skor butir milik dosen |
| Super Admin | Semua fungsi Admin, kelola akun dan peran, konfigurasi sistem, audit log | Tidak ada batasan fungsi, tetapi semua aksi tercatat |
| Admin PII | Membaca FAIR peserta yang diizinkan, mengirim FAIP | Mengubah data apa pun |

Aturan yang ditegakkan di server:

1. Peran disimpan di tabel `roles` dan `role_user` (banyak-ke-banyak), menggantikan string `tipe_user` seperti `nnny`. Satu akun boleh punya beberapa peran dan berpindah peran lewat menu Ubah Peran.
2. Identitas dosen **selalu diambil dari sesi login**, tidak pernah dari URL atau form. URL penilaian hanya memuat ID mahasiswa; policy `AssessmentPolicy` memeriksa bahwa dosen yang login memang Pembimbing atau Penilai untuk mahasiswa itu pada periode aktif.
3. Satu mahasiswa per periode punya tepat satu Pembimbing dan satu Penilai, dan keduanya harus orang berbeda. Ini dijaga dengan unique index dan validasi di form penugasan.
4. ID di URL dimuat lewat repository lalu diperiksa policy, dan setiap akses ke data milik orang lain ditolak dengan 403, termasuk unduhan berkas bukti (404 agar keberadaan berkas tidak bocor).
5. Akun calon peserta yang belum dikonfirmasi tidak bisa login. Pesannya jelas: belum terkonfirmasi, ditolak, atau di luar periode.

## 4. Keamanan

Setiap temuan keamanan di SDD engine lama (K1–K8, D2, D6, D8, A5) punya kontrol pengganti di engine baru, dan semuanya diuji otomatis sebelum rilis.

### 4.1 Registrasi dan login

1. **Captcha** Cloudflare Turnstile di form registrasi, login, lupa password, dan setelah 3 kali gagal login. Token divalidasi di server ke endpoint Turnstile; tanpa token valid, request ditolak sebelum menyentuh database. Kunci rahasia disimpan di `.env`.
2. **Rate limiting:** maksimal 5 percobaan login per menit per kombinasi username dan IP, lalu akun dikunci sementara 15 menit.
3. **Password:** hash Argon2id dengan `password_hash(..., PASSWORD_ARGON2ID)`, minimal 10 karakter, dicek terhadap daftar password bocor (Have I Been Pwned, hanya 5 karakter awal hash yang dikirim; bisa dimatikan di pengaturan). Hash bcrypt lama di-rehash saat login. Reset password lewat email bertoken sekali pakai.
4. **Sesi:** cookie `HttpOnly`, `Secure`, `SameSite=Lax`; ID sesi diganti setelah login; logout otomatis setelah 60 menit tidak aktif.
5. **SSO UI** tetap disediakan untuk dosen dan staf, dipetakan ke akun lokal berdasarkan email atau NIP.
6. **Registrasi** hanya terbuka di dalam periode registrasi aktif (bagian 5) dan dibatasi 3 akun per IP per jam.

### 4.2 SQL injection, XSS, dan CSRF

| Ancaman | Kontrol di engine baru |
| --- | --- |
| SQL injection | Semua query lewat Eloquent atau Query Builder dengan parameter binding. String SQL yang dirangkai dari input dilarang dan dicek oleh static analysis (Larastan) di CI. Filter kompetensi MK dibaca dari tabel, bukan dirangkai di controller |
| XSS pada teks biasa | Semua output Blade memakai `{{ }}` (escape otomatis). `{!! !!}` hanya diizinkan untuk HTML yang sudah disanitasi |
| XSS pada isian Summernote | Disanitasi di server dengan HTMLPurifier sebelum disimpan dan sebelum ditampilkan. Tag yang diizinkan: p, br, b, i, u, ul, ol, li, a (http/https), table dasar. Script, iframe, style, atribut `on*`, dan gambar base64 ditolak. Unggah gambar dari editor dimatikan |
| CSRF | Middleware CSRF aktif untuk semua request POST, PUT, PATCH, DELETE. Aksi hapus tidak lagi lewat tautan GET |
| Manipulasi nilai dari browser | Skor, bobot, rata-rata, dan nilai akhir selalu dihitung ulang di server. Input tersembunyi tidak dipakai untuk angka |
| Header | Content-Security-Policy, X-Frame-Options DENY, X-Content-Type-Options, Referrer-Policy, HSTS |

### 4.3 Berkas unggahan

- Hanya PDF, JPG, PNG, maksimal 2 MB (dapat diatur admin). Tipe dicek dari isi berkas (MIME dan magic bytes), bukan dari ekstensi. Gambar di-encode ulang, PDF berisi JavaScript ditolak.
- **Tidak ada direct link ke berkas.** Berkas hanya bisa dibuka lewat aplikasi di route `/files/{public_id}` (ID acak, bukan nomor urut), setelah login dan lolos policy (pemilik, dosen yang ditugaskan, Admin). Path fisik tidak pernah tampil di HTML atau JSON. Berkas yang tidak berhak diakses menghasilkan 404.
- **Folder penyimpanan aman:** `storage/private` berada di luar document root. Berkas disimpan dengan nama UUID **tanpa ekstensi**, sehingga server tidak bisa mengeksekusinya. Folder `storage/` ditolak oleh konfigurasi Apache (`Require all denied`) dan juga oleh `.htaccess` di dalamnya, yang mematikan eksekusi skrip (`php_flag engine off`, `RemoveHandler`, `SetHandler none`) dan daftar isi folder (`Options -Indexes`). Izin folder hanya untuk akun layanan Apache/PHP.
- **Tidak diindeks mesin pencari:** respons berkas dan folder storage mengirim `X-Robots-Tag: noindex, nofollow`, `robots.txt` memuat `Disallow: /files/`, dan berkas hanya bisa diambil setelah login, jadi crawler tidak bisa menjangkaunya.
- Respons unduhan memakai `Content-Type` dari database, `Content-Disposition`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, dan CSP `sandbox`. Setiap unduhan tercatat di audit log.
- Berkas lama dari `public/uploads/docs/` dipindah ke `storage/private` saat migrasi (bagian 11), lalu folder lama dihapus dari web root.

### 4.4 Rahasia, audit, dan operasional

- Kredensial API PII, kunci captcha, dan kredensial database hanya di `.env`. Pengiriman FAIP ke PII lewat HTTPS; bila PII belum menyediakan HTTPS, hal ini dicatat sebagai risiko terbuka.
- **`.gitignore` sejak commit pertama**, supaya sinkronisasi repositori tidak membawa berkas yang bisa berisi kredensial atau data pribadi: `.env` (kecuali `.env.example`), kunci/sertifikat, `storage/private`, log, sesi, backup, dump SQL (kecuali `database/migrations/*.sql`), `vendor/`, `node_modules/`, dan hasil build. CI menjalankan pemindai rahasia (misalnya gitleaks) di setiap push. Isi lengkapnya ada di SECURITY.md bagian 9.1.
- **Akun Super Admin pertama** dibuat lewat script CLI `php bin/console admin:create`, atau otomatis oleh `php bin/console install` pada instalasi baru (migrasi, data referensi, pengamanan folder storage, lalu pembuatan admin). Script hanya berjalan dari command line, password diketik tersembunyi atau dibuat acak dan ditampilkan sekali, tidak pernah lewat argumen atau log, dan akun wajib ganti password saat login pertama. Tidak ada akun bawaan dengan password tetap di kode atau seeder.
- Audit log untuk login, perubahan peran, penugasan dosen, simpan/submit nilai, konfirmasi, buka kunci nilai, import, dan ekspor laporan: siapa, kapan, apa, nilai sebelum dan sesudah.
- Backup database harian terenkripsi, disimpan 30 hari, diuji restore setiap semester.
- Pembaruan dependensi bulanan (`composer audit`, `npm audit`).

## 5. Administrasi akademik (fitur Admin baru)

Admin mengatur tahun ajaran aktif, periode registrasi, dan import mahasiswa dari satu menu Akademik. Semua data mahasiswa, penugasan, dan nilai terikat ke periode, sehingga bisa difilter per angkatan dan per semester diterima.

### 5.1 Tahun ajaran dan semester aktif

- Tabel `academic_periods`: tahun ajaran (mis. 2026/2027), semester (Gasal/Genap), tanggal mulai, tanggal selesai, status aktif.
- Hanya **satu periode aktif** pada satu waktu. Mengaktifkan periode baru menonaktifkan periode lama setelah konfirmasi Admin.
- Periode aktif dipakai otomatis saat mahasiswa diterima, dosen ditugaskan, dan nilai dikonfirmasi. Ini menggantikan konfigurasi teks `tahun_aktif` dan `sem_aktif` di engine lama.
- Periode yang sudah ditutup bersifat baca-saja; nilai di dalamnya hanya bisa dibuka kembali oleh Super Admin dengan alasan tercatat.

### 5.2 Periode registrasi

- Tabel `registration_windows`: periode akademik, tanggal dan jam buka, tanggal dan jam tutup, kuota (opsional), jalur (RPL/Reguler), pesan untuk pendaftar.
- Halaman registrasi hanya menerima pendaftar di dalam jendela aktif. Di luar itu, halaman menampilkan jadwal registrasi berikutnya.
- Admin bisa memperpanjang atau menutup lebih awal; setiap perubahan tercatat di audit log.

### 5.3 Import mahasiswa yang diterima

1. Admin mengunduh template XLSX/CSV. Kolom wajib: nama lengkap, email, NPM, nomor pendaftaran, jalur (RPL/Reguler), tahun ajaran, semester diterima. Kolom opsional: NIP/NIK, nomor HP, ID FAIP.
2. Admin mengunggah berkas. Sistem memvalidasi tiap baris (format email, NPM unik, periode ada) dan menampilkan **pratinjau**: baris baru, baris yang memperbarui akun lama, dan baris galat dengan alasannya.
3. Admin menekan Proses. Import berjalan di antrean (queue) dalam satu transaksi per batch. Akun baru dibuat dengan status diterima, peran Mahasiswa, dan email aktivasi untuk membuat password sendiri.
4. Hasil import tersimpan sebagai riwayat (siapa, kapan, jumlah baris berhasil/gagal) dan berkas galat bisa diunduh.

Import bisa dilakukan kapan saja selama periode berjalan, termasuk untuk mahasiswa yang diterima di tengah semester.

### 5.4 Filter mahasiswa

Semua daftar mahasiswa (Admin dan dosen) punya filter yang sama: **tahun masuk/angkatan**, **tahun ajaran dan semester diterima**, jalur, status FAIR (draf, diajukan, dinilai, dikonfirmasi), Pembimbing, dan Penilai. Filter terakhir disimpan per pengguna, dan hasil filter bisa diekspor ke XLSX atau PDF.

### 5.5 Penugasan dosen

- Form penugasan memilih satu Pembimbing dan satu Penilai per mahasiswa untuk periode aktif, bisa massal dengan centang.
- Sistem menolak dosen yang sama untuk kedua peran, dan menolak penugasan ganda.
- Mengganti dosen setelah ada nilai meminta konfirmasi dan memindahkan nilai lama ke riwayat, tidak menghapusnya.

## 6. Alur mahasiswa dan form FAIR

Mahasiswa tetap mengisi 16 form FAIR seperti di engine lama, tetapi setiap entri kini punya status, divalidasi di server, dan dikunci setelah diajukan.

### 6.1 Alur

1. **Registrasi** di dalam periode registrasi (dengan captcha), atau akun dibuat lewat import Admin.
2. **Aktivasi** lewat email, lalu login.
3. **Mengisi FAIR:** setiap form menampilkan daftar entri, tombol Tambah, Ubah, Hapus, dan indikator kelengkapan. Status FAIR: Draf.
4. **Pernyataan (VII):** mahasiswa mencentang pernyataan dan menekan Ajukan. Sistem menyimpan waktu pengajuan, mengubah status menjadi Diajukan, dan mengunci semua entri. Ini memperbaiki tombol Submit lama yang tidak menyimpan apa pun.
5. **Revisi:** Pembimbing dapat mengembalikan FAIR ke Draf dengan catatan; entri terbuka kembali sampai diajukan ulang.
6. **Melihat nilai:** setelah Admin mengonfirmasi, mahasiswa melihat nilai akhir per mata kuliah di menu Nilai Saya (menggantikan menu Lihat Nilai RPL yang galat 404).

### 6.2 Perubahan pada form

| Form | Perubahan |
| --- | --- |
| Semua form 2–15 | Validasi di Form Request, pilihan dropdown dari tabel referensi (`ref_options`) sehingga kode yang dikirim form pasti sama dengan kode di database. Klaim kompetensi memakai pemilih dengan pencarian (Select2/Tom Select), bukan Ctrl + klik |
| I.2 Pendidikan | Ditambah klaim kompetensi. Nilai IPK dan jenjang dipetakan sesuai Bakuan (tanpa tingkat 4 tambahan) |
| I.3 Organisasi | Pilihan tingkat Lokal disimpan dengan kode yang sama dengan rubrik; tidak ada lagi tingkat kosong |
| II.2 Pendapat, uraian di III, IV, V | Textarea diganti Summernote. Isi disanitasi di server (bagian 4.2) |
| III Kualifikasi | Nilai proyek, tanggung jawab, SDM, kesulitan, dan skala dipakai untuk menghitung R sesuai Bakuan |
| V.2 / V.3 | V.3 dipisah tegas: seminar yang dihadiri vs. menjadi pemateri. Hanya peran pemateri yang masuk MK Seminar (lihat bagian 8) |
| V.4 Inovasi | Ikut dinilai, masuk ke MK Studi Kasus |
| VII Pernyataan | Menyimpan persetujuan dan waktu, lalu mengunci FAIR |
| Rekapitulasi | Estimasi IPP/IPM/IPU memeriksa batas tiap unit (W1–W4, Pilihan), bukan hanya jumlah total, dan memakai T = P × Q × R sekali per entri |
| Lampiran | Daftar bukti dari semua form, dibuka lewat controller berizin |

### 6.3 Summernote

- Toolbar dibatasi: tebal, miring, garis bawah, daftar, tautan, tabel sederhana, undo/redo. Tanpa sisip gambar, video, atau kode HTML.
- Batas panjang isian per field (mis. 5.000 karakter) dicek di browser dan di server.
- Isi disimpan sebagai HTML yang sudah disanitasi, plus salinan teks polos untuk pencarian dan ekspor.

### 6.4 Acuan 18 form untuk peran mahasiswa dan dosen

Tabel ini menjadi acuan tunggal bagi layar mahasiswa (yang diisi) dan layar dosen (yang dibaca dan dinilai). Kedua peran melihat form dengan nomor, nama, dan urutan yang sama, mengikuti formulir FAIP PII yang dipakai engine saat ini.

| No | Form | Diisi mahasiswa | Padanan Bakuan PII | Dasar skor usulan untuk dosen (P / Q / R) | Masuk MK |
| --- | --- | --- | --- | --- | --- |
| 1 | I.1 Data Pribadi | Identitas, kontak, foto, alamat | Tidak ada | Tidak dinilai | Tidak ada |
| 2 | I.2 Pendidikan Formal | Jenjang, perguruan tinggi, jurusan, tahun lulus, IPK, yudisium, judul TA, ijazah, klaim kompetensi | I.2 | P: jenjang dan usia lulus / Q dan R: IPK | Profesionalisme, Studi Kasus |
| 3 | I.3 Organisasi Profesi dan Lainnya | Nama, jenis (PII, keinsinyuran, non-keinsinyuran), periode, jabatan, tingkat, lingkup, aktivitas, bukti, klaim kompetensi | I.3 | P: jumlah organisasi (anggota PII = 4) / Q: jabatan / R: tingkat organisasi | Profesionalisme, Kode Etik, K3LL, Studi Kasus |
| 4 | I.4 Tanda Penghargaan | Tahun, nama penghargaan, lembaga, tingkat, uraian, bukti, klaim kompetensi | I.4 | P: 1 per penghargaan / Q: tingkat (Muda, Madya, Utama) / R: lembaga (lokal s.d. internasional) | Profesionalisme, Kode Etik, K3LL |
| 5 | I.5 Pendidikan/Pelatihan Teknik dan Manajemen | Nama, penyelenggara, waktu, jumlah jam, tingkat, bukti, klaim kompetensi | I.5 | P: jumlah jam / Q: peserta = 2 / R: Dasar 2, Lanjut 3 | Profesionalisme, Studi Kasus |
| 6 | I.6 Sertifikat Kompetensi | Sama dengan I.5 | I.5 (aturan sama) | Sama dengan I.5 | Profesionalisme, Kode Etik, K3LL, Studi Kasus |
| 7 | II.1 Referensi Kode Etik | Pemberi referensi: nama, alamat, kontak, hubungan | II.1 | Rubrik T langsung: Sangat baik 64, Baik 50–63, Sedang 35–49, Kurang di bawah 35 | Kode Etik |
| 8 | II.2 Pengertian dan Pendapat tentang Kode Etik | Uraian (Summernote) | II.2 | Rubrik T langsung seperti II.1 | Kode Etik |
| 9 | III Kualifikasi Profesional | Masa kerja, instansi, jabatan, nama proyek, pemberi tugas, lokasi, nilai proyek, nilai tanggung jawab, SDM, kesulitan, skala, uraian (Summernote), bukti, klaim kompetensi | III.1, III.3, III.4, III.5 | P: lama pengalaman / Q: jabatan / R: nilai proyek, tanggung jawab, SDM | Profesionalisme, K3LL, Studi Kasus |
| 10 | IV Pengalaman Mengajar | Periode, lembaga, mata ajaran, jabatan, SKS, uraian, bukti, klaim kompetensi | III.2 | P: lama mengajar / Q: jabatan / R: SKS | Profesionalisme, Studi Kasus |
| 11 | V.1 Karya Tulis yang Dipublikasikan | Judul, media, tingkat media, waktu, kesulitan dan manfaat, uraian, bukti, klaim kompetensi | IV.1 | P: 1 per tulisan / Q: tingkat media / R: kesulitan dan manfaat | Pemateri seminar, Studi Kasus |
| 12 | V.2 Makalah yang Disajikan | Judul makalah, nama seminar, penyelenggara, tingkat (termasuk undangan/keynote), kesulitan, bukti, klaim kompetensi | IV.2 | P / Q: tingkat (keynote = 4) / R: kesulitan dan manfaat | Pemateri seminar, Studi Kasus |
| 13 | V.3 Seminar/Lokakarya yang Diikuti | Nama seminar, penyelenggara, **peran (peserta atau pemateri)**, tingkat, kesulitan, bukti, klaim kompetensi | IV.3 | P / Q: tingkat / R: kesulitan dan manfaat | Pemateri seminar (hanya peran pemateri), Studi Kasus |
| 14 | V.4 Karya Temuan/Inovasi/Paten | Judul, uraian, waktu, tingkat publikasi, kesulitan, bukti, klaim kompetensi | IV.4 | P / Q: tingkat publikasi / R: kesulitan dan manfaat | Studi Kasus |
| 15 | VI Bahasa yang Dikuasai | Bahasa, jenis (daerah, nasional, asing), kemampuan verbal, skor uji, bukti, klaim kompetensi | V | P: jumlah bahasa / Q: jenis / R: kemampuan | Studi Kasus |
| 16 | VII Pernyataan | Centang pernyataan dan tombol Ajukan | Tidak ada | Tidak dinilai; mengunci FAIR | Tidak ada |
| 17 | Rekapitulasi | Dihitung otomatis | Tidak ada | Jumlah T per unit W1–W4 dan Pilihan, estimasi IPP/IPM/IPU | Tidak ada |
| 18 | Lampiran | Dihitung otomatis | Tidak ada | Daftar semua bukti | Tidak ada |

Angka rinci tiap skor (mis. batas jam pelatihan atau IPK) diambil dari tabel `rubric_rules` (bagian 7.2), yang diisi dari Bakuan PII dan transkripnya `(bakuan_pii_scoring_transkrip.md di folder SDD proyek)`. Kolom "Masuk MK" adalah usulan awal; aturan finalnya ada di `course_mappings` dan bisa diubah Admin (bagian 8.1).

**Hak akses per form:**

| Peran | Form 1–15 | Form 16 (Pernyataan) | Form 17–18 |
| --- | --- | --- | --- |
| Mahasiswa | Tambah, ubah, hapus entri miliknya selama FAIR berstatus Draf; baca-saja setelah Diajukan | Mengajukan FAIR (sekali per pengajuan) | Baca |
| Dosen Pembimbing | Baca semua entri mahasiswa bimbingannya, memberi catatan revisi per entri, menilai P/Q/R per MK setelah FAIR diajukan | Mengembalikan FAIR ke Draf dengan catatan | Baca |
| Dosen Penilai | Baca dan menilai P/Q/R per MK setelah FAIR diajukan; tidak memberi catatan revisi | Baca | Baca |
| Admin | Baca semua | Mengubah status pengajuan dengan alasan | Baca, ekspor |

## 7. Penilaian oleh dosen

Dosen tetap mendapat nilai P, Q, R yang terisi otomatis seperti di engine lama, tetapi sumbernya kini satu tabel rubrik Bakuan PII yang sama untuk semua dosen, dan semua hitungan dilakukan di server dengan T = P × Q × R.

### 7.1 Rumus

Nilai tiap butir (satu entri FAIR yang dinilai satu dosen untuk satu MK):

```latex
T = P \times Q \times R, \quad P, Q, R \in \{1, 2, 3, 4\}, \quad 1 \le T \le 64
```

Nilai MK per dosen adalah rata-rata T semua butir MK itu, dan nilai MK akhir adalah rata-rata kedua dosen:

```latex
\bar{T}_{d,mk} = \frac{1}{n}\sum_{i=1}^{n} P_i Q_i R_i, \qquad N_{mk} = \frac{\bar{T}_{Pembimbing,mk} + \bar{T}_{Penilai,mk}}{2}
```

Form II.1 dan II.2 memakai rubrik T langsung sesuai Bakuan (Sangat baik 64, Baik 50–63, Sedang 35–49, Kurang di bawah 35): dosen memilih tingkat dan angka T dalam rentangnya.

### 7.2 Rubrik bersama (sumber skor otomatis)

- Tabel `rubric_rules` berisi aturan Bakuan per form dan per faktor: form, faktor (P/Q/R), kolom data yang dibaca (mis. `org_level`), nilai data (mis. `nasional`), skor (1–4), dan teks penjelasan dari Bakuan.
- `ScoringService` membaca aturan ini untuk menghitung **skor usulan** setiap butir. Skor usulan yang sama dipakai di layar Pembimbing, Penilai, dan skor mandiri mahasiswa.
- Admin dapat melihat dan, dengan peran Super Admin, menyunting rubrik; setiap perubahan diberi versi. Nilai yang sudah disubmit tetap mencatat versi rubrik yang dipakai.
- Celah engine lama ditutup di rubrik: kode enum yang tidak cocok (`Loc`/`Lok`, `lbih10`, `lbih240`, ren/sed/tin/stin), P organisasi PII per mahasiswa, R pendidikan untuk semua butir, Q undangan/keynote = 4, R pengalaman kerja dari nilai proyek.

### 7.3 Layar penilaian dan bantuan JavaScript

1. Dosen membuka daftar mahasiswa yang ditugaskan kepadanya (dengan filter periode dan status), lalu satu mahasiswa. Halaman ringkasan menampilkan 6 MK dengan jumlah butir, rata-rata T, huruf mutu, dan status.
2. Di halaman MK, butir dikelompokkan per form dengan nomor dan nama yang sama seperti di layar mahasiswa (acuan bagian 6.4). Setiap butir tampil sebagai kartu: data isian mahasiswa, bukti, klaim kompetensi, dan tiga pilihan P, Q, R yang **sudah terisi skor usulan**. Di samping tiap pilihan ada ikon info yang menampilkan kriteria rubrik untuk skor 1–4.
3. `scoring.js` menghitung T per butir dan rata-rata MK secara langsung saat dosen mengubah pilihan, menandai butir yang skornya berbeda dari usulan (dosen wajib mengisi alasan singkat bila selisihnya 2 tingkat atau lebih), dan menampilkan butir yang belum dinilai.
4. **Simpan Draf** menyimpan otomatis setiap 30 detik dan saat pindah halaman (AJAX, dengan CSRF). Server memvalidasi rentang 1–4 dan menghitung ulang semua angka; angka dari browser hanya untuk tampilan.
5. **Submit** hanya bisa dilakukan bila semua butir di semua MK sudah dinilai dan syarat minimum MK terpenuhi. Setelah submit, nilai dosen itu terkunci. Membuka kunci hanya oleh Admin dengan alasan, tercatat di audit log.

Simpan tidak lagi menghapus lalu menulis ulang baris: setiap butir di-*upsert* berdasarkan (mahasiswa, dosen, peran, MK, entri), sehingga nilai peran lain tidak pernah terhapus.

### 7.4 Konsistensi antar dosen

- **Butir yang sama:** daftar butir per MK dihasilkan oleh `CourseMappingService` dari satu tabel pemetaan, sehingga Pembimbing dan Penilai selalu menilai butir yang persis sama (engine lama memakai filter berbeda untuk K3LH dan Seminar).
- **Titik awal yang sama:** kedua dosen mulai dari skor usulan rubrik yang sama.
- **Penilaian independen:** Penilai tidak melihat skor Pembimbing sebelum keduanya submit, dan sebaliknya.
- **Selisih per butir dan per MK:** setelah keduanya submit, layar rekap Admin menampilkan selisih rata-rata per MK dan daftar butir dengan selisih T terbesar. Selisih yang melewati threshold (default 2 poin, diatur di konfigurasi; lihat keputusan terbuka di bagian 11) ditandai dan wajib diputuskan Admin.
- **Kalibrasi:** laporan per dosen (rata-rata T yang diberikan dan seberapa sering menyimpang dari usulan) membantu prodi melihat dosen yang secara konsisten jauh lebih ketat atau longgar.

### 7.5 Huruf mutu dan syarat minimum

Karena skala berubah dari 1–16 menjadi 1–64, tabel huruf mutu disimpan di tabel `grade_scales` per periode dan **harus ditetapkan prodi** sebelum rilis. Usulan awal adalah batas lama dikali 4: C ≤ 10,96; C+ ≤ 17,6; B− ≤ 24,96; B ≤ 31,6; B+ ≤ 38,96; A− ≤ 45,6; A ≤ 64. Rata-rata 0 ditampilkan "belum dinilai", bukan C.

Ambang submit lama (Σ Q × R ≥ 50 atau ≥ 100) diganti syarat yang bisa diatur per MK, misalnya jumlah butir minimum, dan disimpan di tabel `courses`.

## 8. Pemetaan mata kuliah, rekap, dan laporan

Pemetaan portofolio ke mata kuliah mengikuti panduan prodi "Penyetaraan Portofolio RPL dengan Mata Kuliah" dan disimpan di tabel, bukan di kode, sehingga prodi bisa mengubahnya tanpa pengembang.

### 8.1 Mata kuliah dan pemetaan

| Mata kuliah (sks) | Sumber butir | Catatan |
| --- | --- | --- |
| Profesionalisme (2) | Dokumen 1–3 panduan: CV dan biografi (I.1–I.6), portofolio profesionalisme (III, IV) dengan kompetensi W.1.1 atau W.2.2 | I.1 Data pribadi tetap tidak dinilai |
| Kode Etik dan Etika Profesi Insinyur (2) | II.1, II.2 (semua), entri lain dengan W.1.2 | II.1 dan II.2 memakai rubrik T langsung |
| K3LL (2) | Entri dengan kompetensi K3LL (W.1.3, W.1.4, P.8.3.6, P.9.1, P.9.4, P.10.2.1, P.11.x, dan daftar final dari prodi) | Nama MK disamakan dengan panduan: K3LL |
| Pemateri pada seminar, workshop, dan diskusi (2) | V.1, V.2, dan V.3 dengan peran pemateri | Seminar yang hanya dihadiri tidak masuk |
| Studi Kasus (4) | Gabungan dokumen 1–6, ditambah V.4 Inovasi dan nilai Praktik Keinsinyuran | Sesuai keputusan prodi 3 Des 2026; bobot komponen ditetapkan prodi |
| Praktik Keinsinyuran (12) | Nilai dari modul Tugas Akhir/Pengujian PK | Kini ikut tersimpan di rekap |

Tabel `courses` menyimpan kode, nama, sks, urutan, dan syarat minimum. Tabel `course_mappings` menyimpan aturan: form, filter kompetensi (daftar kode, dengan wildcard), dan syarat tambahan (mis. peran = pemateri). Satu tabel dipakai untuk kedua dosen.

### 8.2 Alur rekap dan konfirmasi

```mermaid
flowchart TD
  A[Pembimbing submit nilai] --> C[Server hitung rata-rata T per MK per dosen dan selisih]
  B[Penilai submit nilai] --> C
  C --> D{Selisih > threshold?}
  D -- tidak --> G[Admin konfirmasi: server hitung ulang, simpan final_grades, nilai terkunci]
  D -- ya --> E{Keputusan Admin}
  E -- minta tinjau ulang --> F[Nilai dosen dibuka kembali dengan catatan] --> A
  E -- tetapkan nilai + alasan --> G
  G --> H[Mahasiswa melihat nilai akhir]
```

Konfirmasi hanya bisa dilakukan bila kedua dosen sudah submit dan setiap selisih di atas threshold sudah diputuskan Admin.

1. Kedua dosen submit. Sistem menghitung rata-rata T per MK per dosen dan selisihnya.
2. Layar rekap Admin menampilkan per MK: rata-rata Pembimbing, rata-rata Penilai, rata-rata gabungan, huruf mutu, dan selisih. Selisih di atas threshold diberi tanda merah dan **memblokir konfirmasi** sampai diputuskan.
3. Untuk selisih di atas threshold, Admin memilih: minta dosen meninjau ulang (nilai dosen terbuka kembali dengan catatan), atau menetapkan nilai akhir MK sendiri dengan alasan wajib. Keputusan dan alasannya tercatat.
4. Admin menekan Konfirmasi. Server menghitung ulang semua angka, menyimpan nilai akhir per MK di `final_grades` beserta periode, versi rubrik, dan siapa yang mengonfirmasi. Nilai dosen terkunci.
5. Mahasiswa dapat melihat nilai akhirnya. Nilai yang sudah dikonfirmasi hanya bisa diubah lewat proses buka-kunci oleh Super Admin.

Studi Kasus dihitung dari komponennya sesuai bobot di konfigurasi, lalu ikut alur selisih dan konfirmasi yang sama.

### 8.3 Laporan Admin

| Laporan | Isi | Filter | Format |
| --- | --- | --- | --- |
| Rekap nilai per mata kuliah | Satu MK, semua mahasiswa: NPM, nama, rata-rata Pembimbing, rata-rata Penilai, nilai akhir, huruf mutu, selisih, status. Ringkasan: jumlah per huruf mutu, rata-rata, sebaran | Tahun ajaran, semester, angkatan, jalur, dosen, status | Layar, XLSX, PDF |
| Rekap nilai akhir per mahasiswa | Satu mahasiswa: identitas, periode, dosen, nilai dan huruf mutu keenam MK dengan sks, rincian per butir bila dibuka | Mahasiswa, periode | Layar, PDF siap cetak dengan tanda tangan digital Kaprodi |
| Rekap nilai akhir semua mahasiswa | Satu baris per mahasiswa, enam kolom MK, total sks | Tahun ajaran, semester, angkatan, jalur | Layar, XLSX, PDF |
| Progres penilaian | Jumlah mahasiswa per status (Draf, Diajukan, Dinilai sebagian, Submit, Dikonfirmasi) per dosen | Periode, dosen | Layar, XLSX |
| Kalibrasi dosen | Rata-rata T yang diberikan tiap dosen per MK dan rata-rata selisih dengan pasangannya | Periode | Layar, XLSX |

Semua laporan dibuat dari `final_grades` dan tabel nilai butir dengan query terparameter, dan setiap ekspor tercatat di audit log.

## 9. Model data

Skema baru memakai InnoDB, foreign key, dan unique index untuk menjaga aturan bisnis di tingkat database. Semua tabel punya `created_at`, `updated_at`, dan soft delete untuk data yang bisa dihapus pengguna.

| Tabel | Kolom penting | Aturan |
| --- | --- | --- |
| `users` | nama, email, username, password (Argon2id), NPM, NIP, status, email\_verified\_at | Email dan username unik |
| `roles`, `role_user` | peran: superadmin, admin, admin\_pii, dosen, mahasiswa, calon | Banyak-ke-banyak |
| `academic_periods` | tahun\_ajaran, semester, mulai, selesai, is\_active, is\_closed | Hanya satu `is_active` |
| `registration_windows` | period\_id, jalur, buka, tutup, kuota | Registrasi hanya di dalam jendela |
| `students` | user\_id, angkatan, jalur (RPL/Reguler), period\_diterima\_id, status\_fair, diajukan\_at | Satu baris per mahasiswa |
| `student_imports` | berkas, pengimpor, jumlah berhasil/gagal, laporan galat | Riwayat import |
| `assignments` | student\_id, period\_id, dosen\_id, peran (pembimbing/penilai) | Unique (student, period, peran); pembimbing ≠ penilai |
| `fair_*` (16 tabel form) | user\_id, kolom isian, kode referensi, html\_sanitized, status | Foreign key ke `ref_options` untuk setiap pilihan |
| `fair_competencies` | entry\_type, entry\_id, competency\_id | Menggantikan string `kompetensi` berisi daftar kode |
| `competencies` | kode (W.1.2.3), deskripsi, induk | Kode unik |
| `ref_options` | grup (mis. org\_level), kode, label, urutan | Sumber semua dropdown |
| `rubric_versions`, `rubric_rules` | form, faktor, kolom, nilai, skor, penjelasan | Berversi |
| `courses` | kode, nama, sks, urutan, syarat minimum | 6 MK |
| `course_mappings` | course\_id, form, filter kompetensi, syarat tambahan | Dipakai kedua dosen |
| `item_scores` | assignment\_id, course\_id, entry\_type, entry\_id, p, q, r, t (dihitung), skor usulan, alasan beda | Unique (assignment, course, entry); P, Q, R antara 1 dan 4 |
| `assessment_submissions` | assignment\_id, status (draf/submit/dibuka), submitted\_at, rubric\_version\_id | Kunci setelah submit |
| `final_grades` | student\_id, period\_id, course\_id, rata-rata pembimbing, rata-rata penilai, selisih, nilai akhir, huruf, sumber (rata-rata/keputusan admin), alasan, dikonfirmasi oleh, waktu | Unique (student, period, course) |
| `grade_scales` | period\_id, huruf, batas atas | Per periode |
| `settings` | kunci, nilai | Threshold selisih, ukuran berkas, bobot Studi Kasus |
| `audit_logs` | user\_id, aksi, objek, sebelum, sesudah, IP, waktu | Tidak bisa diubah dari aplikasi |

## 10. Temuan engine lama dan penyelesaiannya

Setiap temuan di SDD engine lama punya penyelesaian di engine baru dan minimal satu uji otomatis yang membuktikannya. Kode temuan merujuk ke bagian 11 SDD engine lama.

| Kode lama | Masalah | Penyelesaian di engine baru | Bagian |
| --- | --- | --- | --- |
| K1, M1 | Cek hak akses `&&` meloloskan semua pengguna login | Middleware peran + policy per data | 3 |
| K2 | SQL injection lewat `$mhs_id` di string `$where` | Eloquent/Query Builder terparameter, filter MK dari tabel | 4.2, 8.1 |
| K3, D6 | Nilai akhir dan bobot dari input tersembunyi | Semua angka dihitung ulang di server | 4.2, 7.3 |
| K4, A5 | CSRF nonaktif, hapus lewat GET | CSRF global, aksi ubah hanya POST/PUT/DELETE | 4.2 |
| K5, D8 | Dokumen orang lain terbuka lewat ID di URL, indeks FAIR tanpa login | Policy kepemilikan dan penugasan, berkas di disk privat | 3, 4.3 |
| K6 | Kredensial API PII di kode, HTTP biasa | `.env`, HTTPS | 4.4 |
| K7 | Dump SQL berisi data pribadi di folder web | Di luar web root, backup terenkripsi | 2, 4.4 |
| K8 | Mode development, CodeIgniter 4.1.4 | PHP 8.6 dengan MVC buatan sendiri, mode production | 2 |
| D2 | `dosen_id` dari URL, bisa menilai atas nama dosen lain | Dosen dari sesi, policy penugasan | 3, 7.3 |
| D3 | Simpan menghapus nilai peran lain | Upsert per (assignment, course, entry) | 7.3 |
| D4, R5, A4 | Dosen sama untuk dua peran, penugasan ganda | Unique index + validasi | 5.5, 9 |
| D5 | Nilai tidak terkunci setelah submit/confirm | Kunci submit dan konfirmasi, buka kunci beralasan | 7.3, 8.2 |
| D7 | Status daftar diambil dari dosen lain | Status per assignment | 9 |
| D9 | Kode mati CRUD di Bimbingfair | Tidak dibawa; controller dosen baca-saja | 3 |
| D10, M8 | Tautan tanpa `index.php`, login gagal tanpa pesan | Router buatan sendiri (404 untuk route tidak dikenal), pesan galat login yang jelas | 2, 3 |
| B1 | Nilai MK memakai Q × R | T = P × Q × R | 7.1 |
| B2 | II.1 dan II.2 tidak memakai rubrik T langsung | Rubrik empat tingkat | 7.1 |
| B3, M5 | Kode enum tidak cocok (Loc/Lok, lbih10, lbih240, ren/sed/tin/stin) | Satu tabel `ref_options` untuk form dan rubrik | 6.2, 7.2 |
| B4 | Q pendidikan selalu 4, R butir kedua tersimpan 0 | Rubrik dan field array diperbaiki | 7.2 |
| B5, D11 | P organisasi PII tidak per mahasiswa | Query per mahasiswa | 7.2 |
| B6 | Undangan/keynote Q = 3 | Q = 4 | 7.2 |
| B7 | R pengalaman kerja tanpa bawaan | R dari nilai proyek sesuai Bakuan | 6.2 |
| B8 | V.4 dan Proyek Keinsinyuran tidak masuk rekap | Masuk Studi Kasus | 8.1 |
| B9, M7 | Skor mandiri dijumlah per kompetensi, estimasi hanya dari total | T sekali per entri, cek per unit | 6.2 |
| R1 | Filter MK beda antara dua dosen | Satu tabel pemetaan | 7.4, 8.1 |
| R2, R3 | Selisih hanya diwarnai, threshold di view | Selisih memblokir konfirmasi, threshold di `settings` | 8.2 |
| R4, A7 | Konfirmasi ulang bisa menimpa baris mahasiswa lain, tahun/semester tidak ikut | `final_grades` unik per (student, period, course) | 8.2, 9 |
| R6 | Nilai 0 tercetak C | "Belum dinilai" | 7.5 |
| M2 | Lihat Nilai RPL galat 404 | Menu Nilai Saya | 6.1 |
| M3 | Submit Pernyataan tidak menyimpan | Pengajuan tersimpan dan mengunci FAIR | 6.1 |
| M4 | I.2 tanpa klaim kompetensi | Ditambah klaim kompetensi | 6.2 |
| M6 | Entri FAIR bisa diubah setelah diajukan | Kunci setelah diajukan | 6.1 |
| A1, A2 | Tambah Penilai dan menu Laporan galat 404 | Kelola dosen di Manajemen User, modul Laporan baru | 5, 8.3 |
| A3 | Status "Pindah ke Regular" tidak ada di enum | Jalur sebagai kolom terpisah di `students` | 9 |
| A6 | Kirim FAIP dengan periode dan jenis tetap | Diambil dari data peserta | 4.4 |
| A8 | Rekap tanpa kolom PK dan tanpa filter | Laporan baru dengan 6 MK dan filter | 8.3 |
| Panduan 10.3 | Seminar ikut menghitung seminar yang dihadiri, sks tidak dipakai | Hanya peran pemateri; sks di `courses` | 8.1 |

## 11. Migrasi, pengujian, dan rilis

Engine baru dirilis di antara dua semester, setelah data lama dimigrasikan dan diuji ulang, sehingga tidak ada penilaian yang berjalan di dua engine sekaligus.

### 11.1 Migrasi data

1. Bekukan engine lama (mode baca-saja) dan ambil dump terakhir.
2. Bersihkan data: baris ganda di `tbl_bimbing` dan `tbl_pengujirpl`, tingkat organisasi kosong (dipetakan ulang ke Lokal setelah dicek), kode enum yang tidak cocok, akun uji.
3. Pindahkan pengguna dan peran: `tipe_user` dipecah ke `role_user`. Password bcrypt lama tetap bisa dipakai dan di-rehash ke Argon2id saat login pertama.
4. Pindahkan isian FAIR ke tabel `fair_*`, string `kompetensi` dipecah ke `fair_competencies`, berkas bukti dipindah ke disk privat dengan nama UUID.
5. Pindahkan nilai butir lama ke `item_scores` (P, Q, R sudah tersimpan, T dihitung ulang) dan nilai final ke `final_grades` dengan tanda "migrasi, skala lama". Nilai lama tidak dikonversi otomatis ke skala baru kecuali prodi memutuskan begitu.
6. Bandingkan jumlah baris dan total per mahasiswa antara sumber dan tujuan; selisih harus nol sebelum lanjut.

### 11.2 Pengujian

- **Unit test** `ScoringService` untuk setiap aturan rubrik Bakuan (setiap form, faktor, dan nilai), termasuk kasus yang dulu rusak.
- **Feature test** hak akses: setiap route diuji dengan setiap peran, termasuk dosen yang bukan pembimbing/penilai mahasiswa tersebut (harus 403).
- **Uji keamanan:** payload SQL injection dan XSS standar di semua field, termasuk Summernote; CSRF; unggah berkas palsu; brute force login; captcha dilewati. Ditambah pemindaian OWASP ZAP sebelum rilis.
- **Uji end-to-end** (Playwright): registrasi dengan captcha mode uji, isi FAIR, ajukan, penilaian dua dosen, selisih di atas threshold, keputusan Admin, konfirmasi, laporan.
- **Uji penerimaan** bersama prodi: satu angkatan data migrasi dinilai ulang dan dibandingkan dengan hasil manual.

### 11.3 Tahapan rilis

1. Fondasi: inti MVC buatan sendiri (`src/Core`), setup WAMP dan VirtualHost, autentikasi, captcha, peran, periode akademik, audit log.
2. Registrasi, import mahasiswa, dan 16 form FAIR dengan Summernote.
3. Rubrik, pemetaan MK, layar penilaian dosen dengan bantuan JavaScript.
4. Rekap, keputusan selisih, konfirmasi, laporan.
5. Migrasi data, uji penerimaan, pelatihan Admin dan dosen.
6. Rilis di antara semester; engine lama tetap baca-saja selama satu semester sebagai arsip.

### 11.4 Keputusan yang masih dibutuhkan dari prodi

- [ ] Threshold selisih pada skala 1–64: tetap 2 poin, atau disetarakan (mis. 8 poin)?
- [ ] Tabel huruf mutu untuk skala 1–64 (usulan di bagian 7.5).
- [ ] Bobot komponen Studi Kasus: gabungan dokumen 1–6, V.4, dan nilai Praktik Keinsinyuran.
- [ ] Syarat minimum per MK sebelum dosen boleh submit.
- [ ] Apakah nilai angkatan lama dikonversi ke skala baru atau dibiarkan dengan skala lama.
- [ ] Captcha: Cloudflare Turnstile (disarankan) atau Google reCAPTCHA, dan apakah diperlukan opsi tanpa layanan pihak ketiga.
- [ ] Daftar akhir kode kompetensi untuk MK K3LL dan Profesionalisme.
