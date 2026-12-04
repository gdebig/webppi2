# SDD Web PPI FT UI (FAIR)

Dec 3, 2026 · @Gde Dharma

## 1. Ringkasan

Web PPI FT UI (fair.eng.ui.ac.id) mengubah portofolio 18 form FAIR calon insinyur menjadi nilai lima mata kuliah RPL. Dua dosen (Pembimbing dan Penilai) memberi skor P, Q, R per dokumen, sistem merata-ratakan Q × R per mata kuliah, lalu Admin mengonfirmasi rata-rata kedua dosen sebagai nilai akhir.

Temuan utama dari pembacaan kode: rumus di aplikasi **tidak sama** dengan Bakuan PII. Bakuan memakai T = P × Q × R (maks 64), sedangkan nilai mata kuliah di kode memakai Q × R (maks 16) dan mengabaikan P. Beberapa skor otomatis juga tidak pernah terisi karena kode nilai enum tidak cocok dengan database (rincian di bagian 9 dan 11).

Prodi sudah menetapkan (bagian 11.7) bahwa nilai MK harus memakai T = P × Q × R penuh, threshold selisih tetap dalam poin, dan Proyek Keinsinyuran serta form V.4 masuk ke penilaian Studi Kasus. Ketiganya belum diterapkan di kode saat ini.

Ruang lingkup dokumen ini adalah modul RPL (FAIR, penilaian, rekap). Modul Reguler, Tugas Akhir, Seminar Reguler, Akreditasi dosen dan integrasi FAIP PII hanya disebut singkat.

Sumber: source code `C:\wamp64\www\webppi` (CodeIgniter 4.1.4), dump database terbaru `20250111 - 2022ppirpl.sql`, Bakuan Penilaian Insinyur Profesional PII (10 halaman), gambar panduan "Penyetaraan Portofolio RPL dengan Mata Kuliah", dan uji langsung di localhost pada 3 Desember 2026 dengan akun mahasiswa (`testmhsrpl`), admin (Super Admin), dan dosen (`test123`, serta admin dalam peran Penilai). Login di localhost berhasil bila halaman dibuka lewat `http://localhost/webppi/public/index.php/home`; lewat `/public/` kembali ke halaman login tanpa pesan galat. Semua uji hanya membuka halaman, tanpa menyimpan, men-submit, atau mengonfirmasi data. Isi dokumen ini dicek ulang terhadap kode pada 3 Desember 2026.

## 2. Arsitektur dan teknologi

Aplikasi adalah monolit PHP MVC tanpa API internal; setiap halaman dirender server dengan template AdminLTE/Bootstrap (`app/Views/maintemp/template.php`).

| Komponen | Nilai saat ini | Catatan |
| --- | --- | --- |
| Framework | CodeIgniter 4.1.4 (folder `system/` disalin manual, tanpa Composer `vendor/`) | `composer.json` menerima PHP ^7.3 atau ^8.0 |
| Database | MySQL/MariaDB, skema `2022ppirpl`, 36 tabel, campuran MyISAM dan InnoDB | Tidak ada foreign key; relasi lewat `user_id`, `mhs_id`, `dosen_id` |
| Routing | `setAutoRoute(true)`; URL = `/<controller>/<method>/<param>` | Hanya 6 rute eksplisit (`register/*`) |
| Sesi | Session CI4 berbasis file | Flag `issadmin`, `isadmin`, `ispenilai`, `ispeserta` |
| Berkas unggahan | `public/uploads/docs/` (sekitar 22 MB) | Validasi `ext_in[jpg,jpeg,png,pdf]`, maks 700 KB |
| Integrasi | `app/Libraries/Sendfaip.php` ke `http://updmember.pii.or.id:9000/api/...` | Kirim data FAIP ke PII melalui HTTP biasa |
| Lingkungan | `.env` berisi `CI_ENVIRONMENT = development` | Toolbar debug aktif bila dipakai di produksi |

Kode dikelompokkan per keluarga controller:

| Keluarga controller | Dipakai oleh | Fungsi |
| --- | --- | --- |
| `Register` | Calon peserta | Buat akun, profil, data awal (pendidikan, kerja, organisasi, pelatihan, sertifikat, karya tulis, seminar), konfirmasi |
| `Peserta`, `Pesertareg`, `Userfair`, `Userfair11` s.d. `Userfair7`, `Userfairrekap`, `Userfairlamp` | Mahasiswa | Mengisi 18 form FAIR |
| `Penilai`, `Bimbingfair*` | Dosen | Melihat dokumen FAIR mahasiswa bimbingan |
| `Nilairpl` | Dosen Pembimbing | Menilai P, Q, R per dokumen untuk 5 MK |
| `Mannilairpl` | Dosen Penilai | Menilai P, Q, R per dokumen untuk 5 MK |
| `Admin`, `Mancapes`, `Manpeserta`, `Manpesertafaip`, `Manuser`, `Manconfig`, `Mankomp`, `Manpengumuman`, `Rekapnilairpl` | Admin | Seleksi calon, penetapan dosen, rekap dan konfirmasi nilai, konfigurasi |
| `Adminpii`, `Piifair*`, `Apifaip` | Admin PII Jabar | Melihat FAIR dan mengirim FAIP ke PII |
| `Superadmin` | Superadmin | Peran tertinggi |
| `Tugasakhir`, `Regtugasakhir`, `Mantugasakhir`, `Mantareg`, `Manujipk*`, `Seminarreg`, `Dosen*`, `Manakreditasi` | Modul lain | Di luar ruang lingkup penilaian RPL |

Perhitungan nilai tersebar di tiga tempat: controller (`Nilairpl`, `Mannilairpl`, `Manpeserta`), view (`kodeetik.php`, `profesi.php`, `k3lh.php`, `studikasus.php`, `seminar.php`, `nilairplpeserta.php`) dan helper `app/Helpers/nilai_helper.php`.

## 3. Peran, autentikasi dan hak akses

Satu akun bisa memegang beberapa peran sekaligus; peran disimpan sebagai string 4 karakter `tipe_user` di `tbl_user`, satu huruf `y`/`n` per peran.

| Posisi di `tipe_user` | Peran | Halaman awal setelah login |
| --- | --- | --- |
| 1 | Superadmin | `/superadmin` |
| 2 | Admin (status `pii_jabar` ke `/adminpii`) | `/admin` |
| 3 | Penilai (dosen) | `/penilai` |
| 4 | Peserta (mahasiswa) | `/peserta` (RPL) atau `/pesertareg` (Reguler) |

Login (`Home::auth`) menerima akun bila `active = 'yes'`, `confirmcapes = 'Ya'` dan `status` bukan `baru` atau `ditolak`. Password diverifikasi dengan `password_verify` (bcrypt). Akun baru dari registrasi mendapat `tipe_user = 'nnny'` dan `status = 'baru'`. Pengguna multi-peran berpindah peran lewat `Home::ubahrole`. Halaman login juga menautkan SSO UI.

Dosen dibedakan per mahasiswa, bukan per akun: satu dosen menjadi **Pembimbing** bila tercatat di `tbl_bimbing (mhs_id, dosen_id)` dan menjadi **Penilai** bila tercatat di `tbl_pengujirpl (mhsrpl_id, dosenrpl_id)`.

Pemeriksaan hak akses ditulis ulang di awal setiap method, misalnya `if ((!$logged_in) && ((!$issadmin) || (!$isadmin) || (!$ispenilai)))`. Karena memakai `&&`, kondisi ini hanya menolak pengguna yang belum login; pengguna yang sudah login dengan peran apa pun lolos (lihat bagian 11). Filter `authcapes` hanya dipasang pada 6 rute `register/*`.

## 4. Alur kerja Mahasiswa

Mahasiswa bergerak dari calon peserta menjadi peserta, lalu mengisi FAIR sampai Admin mengajukannya untuk dinilai.

### 4.1 Dari calon peserta sampai login

1. **Registrasi** di `/register/buatakun`: mengisi username, password dan nomor pendaftaran. Sistem membuat akun `tipe_user = nnny`, `status = baru`, `confirmcapes = Tidak`.
2. **Melengkapi data calon** di `/register/*`: profil, pendidikan, pengalaman kerja, organisasi, pelatihan, sertifikat, karya tulis, seminar. Lalu menyetujui pernyataan di `/register/konfirmasi` sehingga `confirmcapes = Ya`.
3. **Seleksi Admin** di `Mancapes::prosescapes`: Admin mengubah `status` menjadi `diterima` atau `ditolak`. Hanya status selain `baru` dan `ditolak` yang bisa login.
4. **Login sebagai peserta RPL** di halaman login, lalu diarahkan ke Dashboard Peserta (`/peserta`).

### 4.2 Menu peserta (teruji di localhost)

| Menu | URL | Isi | Hasil uji |
| --- | --- | --- | --- |
| Dashboard | `/peserta` | Informasi umum dan daftar pengumuman (kalender akademik, pedoman laporan PK, form evaluasi industri, form log bimbingan) | Tampil |
| Profile Saya | `/myprofile` | Data akun dan profil | Tidak diuji |
| Dokumen FAIR | `/userfair` | 18 tombol: I.1–I.6, II.1, II.2, III, IV, V.1–V.4, VI, VII, Rekapitulasi, Lampiran | Tampil |
| Tugas Akhir Praktik Keinsinyuran | `/tugasakhir` | Unggah laporan PK | Di luar ruang lingkup |
| Lihat Nilai RPL | `/nilairpl` | Seharusnya nilai mahasiswa | **Galat 404**: `Nilairpl` tidak punya method `index` |
| Ubah Password | `/home/ubahpass` | Ganti password | Tidak diuji |
| Ubah Peran | `/home/ubahrole` | Pindah peran bila akun multi-peran | Tidak diuji |

### 4.3 Pola pengisian setiap form FAIR

Form I.2 sampai VI memakai pola yang sama:

1. Buka form dari halaman Dokumen FAIR. Halaman awal (`/userfairNN/docs`) berupa tabel entri yang sudah diisi, dengan tombol ekspor CSV, Excel, PDF dan Print, kolom pencarian, serta tombol **Ubah** dan **Hapus** per baris.
2. Klik **Tambah Data ...**. Form isian terbuka (`tambah...`), field bertanda \* wajib diisi.
3. Isi data kegiatan dan pilih kategori dari dropdown. Kategori ini yang nanti menjadi skor P, Q, R (bagian 9).
4. Pada field **Klaim Kompetensi**, pilih satu atau lebih kode unit kompetensi dari daftar `tbl_kompetensi` (tahan Ctrl + klik untuk memilih lebih dari satu). Field ini wajib dan menentukan entri masuk ke mata kuliah mana (bagian 10).
5. Unggah bukti (PDF, JPG, JPEG, PNG, maks 700 KB). Berkas disimpan di `public/uploads/docs/` dengan nama `{user_id}_{jenis}_{slug}.{ext}`.
6. Klik Simpan. Bila validasi gagal, form tampil ulang dengan pesan galat (view `...valid`). Bila berhasil, controller menghitung skor mandiri P, Q, R dan nilai W, menyimpan baris baru, lalu kembali ke daftar dengan pesan sukses.
7. Entri bisa diubah atau dihapus kapan saja. Tidak ada penguncian setelah Admin mengajukan FAIR atau setelah dosen menilai.

Pengecualian dari pola ini:

- **I.1 Data Pribadi** hanya menampilkan profil dan tombol **Ubah Profile**.
- **I.2 Pendidikan, II.1 Referensi, II.2 Pendapat** tidak punya field klaim kompetensi. II.1 dan II.2 tetap masuk MK Kode Etik karena diambil semua. Entri I.2 baru masuk Profesionalisme atau Studi Kasus bila kolom `kompetensi`-nya terisi, padahal form tidak menyediakannya; di database hanya sekitar 8 dari 408 baris pendidikan yang memuat kode kompetensi.
- **VII Pernyataan** menampilkan kalimat pernyataan dengan tanggal dan jam yang kosong, serta tombol **Submit**. Method `pernyataanproses` hanya mengarahkan kembali ke `/userfair` tanpa menyimpan apa pun, sehingga `confirmfair` tidak pernah berubah.
- **Rekapitulasi** menampilkan tabel "Formulir Permohonan Uji Sertifikasi Insinyur Profesional": jumlah nilai Wajib 1–4 dan Pilihan dibandingkan batas minimum IPP, IPM dan IPU, lalu baris "Estimasi".
- **Lampiran** menampilkan semua berkas bukti dari semua form dalam satu halaman.

### 4.4 Rekapitulasi skor mandiri

Batas minimum yang tercetak di halaman Rekapitulasi:

| Unit kompetensi | IPP | IPM | IPU |
| --- | --- | --- | --- |
| Wajib 1 (W1) | 60 | 300 | 600 |
| Wajib 2 (W2) | 180 | 900 | 1800 |
| Wajib 3 (W3) | 120 | 600 | 1200 |
| Wajib 4 (W4) | 60 | 300 | 600 |
| Pilihan | 180 | 900 | 1800 |
| Jumlah | 600 | 3000 | 6000 |

Estimasi hanya memeriksa **jumlah total** (≥ 600 IPP, ≥ 3000 IPM, ≥ 6000 IPU); batas per unit hanya ditampilkan, tidak dicek. Nilai dijumlahkan dari form I.3–I.6, III, IV, V.1–V.4 dan VI; form I.2 Pendidikan tidak ikut. Akun uji `testmhsrpl` hanya punya satu entri pendidikan, sehingga semua nilai tampil 0 dengan estimasi "Anda belum memenuhi syarat".

### 4.5 Setelah FAIR lengkap

1. **Bimbingan**: Dosen Pembimbing memeriksa dokumen; mahasiswa memperbaiki entri sampai sesuai.
2. **Pengajuan**: Admin menandai `ajukanfair = Ya`; dosen lalu memberi nilai (bagian 5).
3. **Hasil**: nilai akhir per mata kuliah tersimpan di `tbl_nilairplsiak` setelah Admin konfirmasi. Mahasiswa belum bisa melihatnya karena menu Lihat Nilai RPL galat 404.

Peserta tipe Reguler masuk ke `/pesertareg` dengan alur Tugas Akhir dan Seminar, di luar ruang lingkup ini.

## 5. Alur kerja Dosen Pembimbing dan Dosen Penilai

Kedua dosen menilai dokumen yang sama secara terpisah dengan layar yang hampir identik; bedanya hanya controller dan nilai `tipedosen` yang disimpan.

| Aspek | Dosen Pembimbing | Dosen Penilai |
| --- | --- | --- |
| Penetapan oleh Admin | `tbl_bimbing` | `tbl_pengujirpl` |
| Daftar mahasiswa | `/manbimbing` (menu "Daftar Peserta Yang Dibimbing"), dengan kolom FAIR, Nilai RPL, Buku/Log TA, Penilaian PK, Administrasi PK | `/mannilairpl` (menu "Penilaian RPL"), hanya kolom Nama dan Lihat Nilai |
| Halaman ringkasan nilai | `/nilairpl/docs/{mhs}/{dosen}` | `/mannilairpl/penilaianrpl/{mhs}/{dosen}` |
| Halaman per MK | `/nilairpl/{kodeetik, profesi, k3lh, studikasus, seminar}/{mhs}/{dosen}` | `/mannilairpl/{kodeetik, ...}/{mhs}/{dosen}` |
| Nilai `tipedosen` | `Pembimbing` | `Penilai` |
| Tugas tambahan | Melihat dokumen FAIR mahasiswa secara read-only (`/bimbingfair/docs/{mhs}`, 16 form + Rekapitulasi + Lampiran), serta Buku/Log TA dan penilaian PK | Tidak ada |

Langkah penilaian (sama untuk kedua dosen):

1. Buka daftar mahasiswa, pilih satu mahasiswa. Halaman ringkasan menampilkan 5 MK dengan total skor dan jumlah butir yang sudah dinilai.
2. Buka satu MK. Sistem menampilkan semua entri FAIR mahasiswa yang **kode kompetensinya cocok** dengan filter MK tersebut (pemetaan di bagian 10), dikelompokkan per form.
3. Untuk tiap entri, dosen memilih P, Q, R (1 sampai 4) dari dropdown. View sudah memilihkan nilai awal dari isian mahasiswa (misalnya Q organisasi: Anggota biasa = 2, Pengurus = 3, Pimpinan = 4). Dosen boleh mengubahnya.
4. **Simpan** (`*simpan`): semua nilai lama MK itu untuk dosen tersebut dihapus, lalu tiap butir disimpan sebagai satu baris `tbl_nilaimkrpl` dengan `nilairpl_save = Ya`.
5. **Submit** (`submitnilairpl`): hanya berhasil bila total Q × R per MK memenuhi ambang minimum, yaitu Kode Etik ≥ 50, Profesionalisme ≥ 50, K3LH ≥ 50, Studi Kasus ≥ 100, Seminar ≥ 50. Bila berhasil, `nilairpl_submit = Ya`; bila tidak, tetap `Tidak`.
6. Setelah Admin mengonfirmasi, baris berubah menjadi `nilairpl_confirm = Ya`.

Ambang submit tersebut adalah aturan kode, tidak berasal dari Bakuan PII, dan dijumlahkan dari Q × R (bukan dari rata-rata).

### 5.1 Hasil uji langsung peran dosen (3 Desember 2026)

Akun dosen yang diberikan (test123) tidak bisa login. Di database akun itu tercatat sebagai calon peserta: `status = baru`, `tipe_user = nnny`, `confirmcapes = Tidak`, dan tidak punya baris di `tbl_bimbing` maupun `tbl_pengujirpl`. Karena itu peran dosen diuji dengan akun admin yang memiliki peran Penilai (menu "Ubah Peran" lalu Penilai). Uji ini hanya membuka halaman; tidak ada tombol Simpan atau Submit yang ditekan.

Pembaruan: setelah akun test123 diaktifkan oleh pemilik, login berhasil dan langsung masuk ke Dashboard Penilai (`/penilai`) dengan menu yang sama seperti di bawah. Daftar bimbingan dan Penilaian RPL masih kosong ("belum ada") karena akun ini belum ditugaskan ke mahasiswa mana pun.

Yang terlihat di layar:

1. Menu Penilai berisi: Profile Saya, Daftar Peserta Yang Dibimbing (`/manbimbing`), Pengujian Praktik Keinsinyuran (`/manujipk`), Pengujian PK Peserta Reguler (`/manujipkreg`), Penilaian RPL (`/mannilairpl`), Dokumen Akreditasi Penilai, Ubah Password. Menu Seminar/TA Regular hanya muncul bila user tercatat sebagai `koor_tugasakhir` di konfigurasi.
2. Sebagai Pembimbing, admin membimbing 26 mahasiswa. Status Nilai RPL tampil sebagai Belum diproses, Sudah save, Sudah submit, atau Sudah confirm. Ada nama yang muncul lebih dari sekali (baris ganda di `tbl_bimbing`).
3. Halaman ringkasan (`/nilairpl/docs/448/1`) menampilkan per MK: Bobot (Σ Q×R), Jumlah Item, dan Rata-rata dengan nilai huruf. Contoh mahasiswa uji: Kode Etik 60/5 = 12 (A), Profesionalisme 8/2 = 4 (C+), K3LH 28/3 = 9,33 (B+), Studi Kasus 24/3 = 8 (B+), Seminar 8/1 = 8 (B+). Tombol "Submit Nilai RPL" selalu tampil; untuk contoh ini submit pasti ditolak karena bobot Profesionalisme 8 < 50.
4. Halaman MK Profesionalisme menampilkan tabel per form (mis. I.3 Organisasi dan V.3 Seminar) dengan kolom Check, data isian mahasiswa, bukti, klaim kompetensi, lalu dropdown 1–4 untuk P, Q, R. Untuk I.3, P diisi sekali untuk seluruh organisasi ("Informasi jenis dan jumlah organisasi"), bukan per baris. Kolom Tingkatan Organisasi kosong, sesuai temuan M5 (bug `Loc`/`Lok`).
5. Sebagai Penilai, admin ditugaskan ke 2 mahasiswa, dan keduanya juga dibimbing oleh admin. Jadi sistem membiarkan satu dosen menjadi Pembimbing sekaligus Penilai untuk mahasiswa yang sama.
6. Untuk mahasiswa 407, daftar Penilai dan daftar Pembimbing menampilkan "Sudah submit", tetapi halaman nilai milik admin berisi 0 butir di semua MK. Status di daftar diambil dari baris dosen mana pun, bukan dari dosen yang login.
7. Halaman MK untuk mahasiswa berstatus "Sudah confirm" (mis. `/nilairpl/kodeetik/19/1`) masih menampilkan tombol "Simpan Data Kode Etik". Nilai yang sudah dikonfirmasi admin masih bisa diubah.

## 6. Alur kerja Admin

Admin menyeleksi calon, menetapkan dua dosen per mahasiswa, lalu mengonfirmasi nilai akhir dari layar rekap.

### 6.1 Menu Admin (teruji di localhost)

Akun `admin` di localhost bertipe Super Admin, sehingga login diarahkan ke `/superadmin` dengan 15 menu. Admin biasa (`/admin`) hanya punya 5 menu: Manajemen Penilai, Calon Peserta, Peserta, Praktik Keinsinyuran, dan Laporan.

| Menu | URL | Isi dan aksi | Hasil uji |
| --- | --- | --- | --- |
| Manajemen User | `/manuser` | Daftar akun (username, no. daftar, NPM, NIP, ID FAIP, status, tipe user, tipe peserta). Tambah, ubah, hapus akun | Tampil |
| Manajemen Penilai | `/manpenilai` | Daftar akun dengan peran Penilai (`tipe_user LIKE '__y_'`) dan jumlah mahasiswa bimbingan. Tombol tambah dan ubah penilai | Daftar tampil; **tombol Tambah Penilai galat 404** |
| Manajemen Calon Peserta | `/mancapes` | Daftar calon dengan kelengkapan 8 jenis data (Ada/Tidak), kesediaan pindah Reguler, tautan ke tiap dokumen. Centang beberapa calon, pilih status baru, klik Ubah Status | Tampil |
| Manajemen Peserta | `/manpeserta` | Daftar peserta RPL dengan Dosen Pembimbing, Dosen Penilai RPL, status Pengajuan FAIR, tautan Lihat Nilai RPL. Enam tombol: Atur/Ganti Pembimbing, Atur/Ganti Penilai RPL, Ajukan FAIR, Ubah Pengajuan | Tampil |
| Lihat Nilai RPL | `/manpeserta/lihatnilairpl/{mhs}` | Rekap 5 MK per mahasiswa dan tombol Konfirmasi Nilai RPL | Tampil (tidak dikonfirmasi) |
| Rekap Nilai RPL | `/rekapnilairpl` | Daftar nilai final semua mahasiswa: NPM, tahun, semester, nilai dan huruf mutu 5 MK, ekspor CSV/Excel/PDF/Print | Tampil |
| Manajemen Kompetensi | `/mankomp` | CRUD kode unit kompetensi W dan P | Tidak diuji |
| Konfigurasi Web | `/manconfig` | CRUD pasangan nama dan nilai di `tbl_config` | Tidak diuji |
| Manajemen Pengumuman | `/manpengumuman` | CRUD pengumuman dengan file dan target peran | Tidak diuji |
| Manajemen Akreditasi Penilai | `/manakreditasi` | Data riset, publikasi, PKM, HAKI, kompetensi dosen | Di luar ruang lingkup |
| Kirim FAIP | `/apifaip` | Daftar akun yang punya ID FAIP dan tombol kirim per akun ke API PII | Daftar saja; tombol kirim tidak ditekan karena mengirim data ke server PII |
| Praktik Keinsinyuran, Seminar Regular, Tugas Akhir Regular | `/mantugasakhir`, `/mansemreg`, `/mantareg` | Modul Tugas Akhir dan Reguler | Di luar ruang lingkup |

### 6.2 Alur kerja Admin untuk satu angkatan RPL

1. **Siapkan semester** di Konfigurasi Web: ubah `tahun_aktif` dan `sem_aktif`. Nilai ini ikut tersimpan saat nilai dikonfirmasi.
2. **Siapkan akun dosen** di Manajemen User: buat akun dengan status `staff`, centang peran Penilai pada Tipe User, isi NIP dan unggah scan tanda tangan.
3. **Seleksi calon** di Manajemen Calon Peserta: periksa kelengkapan dan dokumen tiap calon, centang beberapa calon, pilih `Diterima`, `Ditolak` atau `Pindah ke Regular`, lalu klik Ubah Status.
4. **Tetapkan dosen** di Manajemen Peserta: centang mahasiswa, pilih dosen dari dropdown, klik Atur Pembimbing; ulangi untuk Atur Penilai RPL. Tombol Ganti mengubah dosen yang sudah ada.
5. **Ajukan FAIR**: centang mahasiswa yang FAIR-nya siap, pilih Ya, klik Ajukan FAIR.
6. **Pantau penilaian**: buka Lihat Nilai RPL per mahasiswa. Kolom "Penilai 1" adalah Dosen Pembimbing dan "Penilai 2" adalah Dosen Penilai.
7. **Evaluasi selisih**: sel Selisih berwarna merah bila selisih rata-rata kedua dosen ≥ 2. Admin menghubungi dosen di luar sistem bila perlu revisi.
8. **Konfirmasi**: klik Konfirmasi Nilai RPL. Rata-rata total 5 MK tersimpan ke `tbl_nilairplsiak`.
9. **Rekap**: buka Rekap Nilai RPL dan ekspor ke Excel atau PDF.
10. **Kirim FAIP** (opsional): kirim data FAIP peserta ke API PII.

### 6.3 Contoh layar Lihat Nilai RPL (data lokal, nama disamarkan)

Contoh ini memperlihatkan rumus di bagian 9 bekerja apa adanya: bobot = Σ(Q × R), rata-rata = bobot ÷ jumlah butir.

| MK | Bobot Pembimbing | Rata-rata Pembimbing | Bobot Penilai | Rata-rata Penilai | Rata-rata total | Selisih |
| --- | --- | --- | --- | --- | --- | --- |
| Kode Etik | 56 | 14,00 (A) | 62 | 12,40 (A) | 13,20 (A) | 1,6 |
| Profesionalisme | 60 | 12,00 (A) | 84 | 12,00 (A) | 12,00 (A) | 0 |
| K3LH | 64 | 12,80 (A) | 64 | 12,80 (A) | 12,80 (A) | 0 |
| Studi Kasus | 109 | 12,11 (A) | 109 | 12,11 (A) | 12,11 (A) | 0 |
| Seminar | 56 | 14,00 (A) | 56 | 14,00 (A) | 14,00 (A) | 0 |

Pada Kode Etik, Pembimbing menilai 4 butir (56 ÷ 4 = 14,00) dan Penilai 5 butir (62 ÷ 5 = 12,40). Jumlah butir yang berbeda ini sesuai temuan R1: kedua dosen tidak selalu melihat dokumen yang sama.

Pada kode saat ini Admin **tidak bisa** memasukkan nilai akhir sendiri ketika selisih melewati ambang. Penanda merah hanya peringatan visual; yang tersimpan selalu rata-rata kedua dosen. Keputusan Admin harus dilakukan di luar sistem, atau dengan meminta dosen mengubah nilainya.

Admin PII Jabar (`/adminpii`) memiliki tampilan baca FAIR (`Piifair*`) dan dapat mengirim FAIP ke API PII (`Apifaip::sendfaip`).

## 7. Delapan belas form FAIR

Enam belas form berisi data portofolio, ditambah Rekapitulasi dan Lampiran. Penomoran aplikasi mengikuti formulir FAIP PII terbaru, sehingga berbeda dengan penomoran Bakuan PII mulai form III.

| No | Form di aplikasi | Controller / tabel | Field yang menentukan skor | Padanan di Bakuan PII |
| --- | --- | --- | --- | --- |
| 1 | I.1 Data Pribadi | `Userfair11` / `tbl_profile` | Tidak dinilai | Tidak ada |
| 2 | I.2 Pendidikan Formal (W2) | `Userfair12` / `tbl_pendidikan` | `Rank` (D3–S3, Ir.), `GradYear`, `Mark` (IPK) | I.2 |
| 3 | I.3 Organisasi Profesi dan Lainnya (W1) | `Userfair13` / `tbl_organisasi` | `Type` (PII/Ins/Non), `Period`, `Position`, `OrgLevel` | I.3 |
| 4 | I.4 Tanda Penghargaan (W1) | `Userfair14` / `tbl_penghargaan` | `Level` (Muda/Madya/Utama), `InstituteType` | I.4 |
| 5 | I.5 Pendidikan/Pelatihan Teknik/Manajemen (W2, W4, P10) | `Userfair15` / `tbl_sertifikat` (`Jenis = pelatihan`) | `Length` (jam), `Level` (Dasar/Lanjut) | I.5 dan I.6 |
| 6 | I.6 Sertifikat Kompetensi (W1, W4) | `Userfair16` / `tbl_sertifikat` (`Jenis = sertifikat`) | `Length`, `Level` | Tidak ada form khusus; mirip I.5 |
| 7 | II.1 Referensi Kode Etik (W1) | `Userfair21` / `tbl_ethicref` | Jumlah pemberi referensi | II.1 |
| 8 | II.2 Pengertian dan Pendapat tentang Kode Etik (W1) | `Userfair22` / `tbl_pendapat` | Uraian bebas | II.2 |
| 9 | III Kualifikasi Profesional (W2–W4, P6–P11) | `Userfair3` / `tbl_kualifikasi` | `Duration`, `Jabatan`, `ProjValue`, `RspnValue`, `Hresource`, `Diff`, `Scale` | III.1, III.3, III.4, III.5 digabung |
| 10 | IV Pengalaman Mengajar (W2–W4, P5) | `Userfair4` / `tbl_pengalaman` | `Period`, `Position`, `Skshour` | III.2 |
| 11 | V.1 Karya Tulis Dipublikasikan (W4) | `Userfair51` / `tbl_karyatulis` | `Mediatype`, `Diffbenefit` | IV.1 |
| 12 | V.2 Makalah di Seminar (W4) | `Userfair52` / `tbl_makalahseminar` (`Type = Mak`) | `Level` (Lok/Nas/Int/Inv), `DiffBenefit` | IV.2 |
| 13 | V.3 Seminar yang Diikuti (W2) | `Userfair53` / `tbl_makalahseminar` (`Type = Sem`) | `Level`, `DiffBenefit` | IV.3 |
| 14 | V.4 Karya Temuan/Inovasi/Paten (P6) | `Userfair54` / `tbl_inovasi` | `PubLevel`, `DiffBenefit` | IV.4 |
| 15 | VI Bahasa yang Dikuasai (W4) | `Userfair6` / `tbl_bahasa` | `LangType`, `VerbSkill`, jumlah bahasa | V |
| 16 | VII Pernyataan | `Userfair7` / `tbl_user` | Persetujuan pernyataan | Tidak ada |
| 17 | Rekapitulasi | `Userfairrekap` | Penjumlahan `nilai_w1`–`nilai_w4`, `nilai_pil` semua tabel | Tidak ada |
| 18 | Lampiran | `Userfairlamp` | Daftar semua berkas bukti | Tidak ada |

Setiap entri form 2 sampai 15 menyimpan kolom `kompetensi`, berisi daftar kode unit kompetensi yang dicentang mahasiswa (misalnya `W.1.2.3, W.2.2.1`). Daftar kode ada di `tbl_kompetensi`: W.1 (etika dan tanggung jawab profesi), W.2 (pekerjaan keinsinyuran), W.3 (perencanaan dan perancangan), W.4 (manajemen dan komunikasi), serta P.5 sampai P.11 (kompetensi pilihan). Kolom inilah yang menentukan entri masuk ke mata kuliah mana.

### 7.1 Isian dan pilihan pada form tambah data

Tabel ini mencatat apa yang dilihat mahasiswa di form tambah data, beserta kode yang dikirim ke server. Ketidakcocokan dengan database ditandai tebal.

| Form | Field isian | Pilihan dropdown (kode tersimpan) | Klaim kompetensi |
| --- | --- | --- | --- |
| I.2 Pendidikan | Jenjang, perguruan tinggi, fakultas, jurusan, kota, negara, tahun lulus, gelar, judul dan uraian tugas akhir, IPK, yudisium, scan ijazah | Jenjang: Diploma 4 (D4), Sarjana (S1), Master (S2), Doktor (S3) | Tidak ada |
| I.3 Organisasi | Nama, kota, negara, bulan dan tahun mulai/berakhir, uraian aktivitas, bukti | Jenis: PII, Keinsinyuran Non PII (Ins), Non Keinsinyuran (Non). Lama: 1–5 th (sd5), 6–10 (smp10), 11–15 (smp15), > 15 (lbih15). Jabatan: Anggota Biasa (Bias), Pengurus (Peng), Pimpinan (Pimp). Tingkat: **Lokal (`Loc`)**, Nasional (Nas), Regional (Reg), Internasional (Int). Lingkup: Aso, Pem, Pen, Neg, Swa, Mas, Lai | Ya |
| I.4 Penghargaan | Tahun, bulan, nama penghargaan, lembaga, kota, provinsi, negara, uraian, bukti | Tingkat: Muda/Pemula (Mud), Madya (Mad), Utama (Uta). Lembaga: Lokal, Nasional, Regional, Internasional | Ya |
| I.5 Pelatihan | Nama, penyelenggara, kota, negara, bulan, tahun, uraian, bukti | Tingkat: Dasar, Lanjut. Jam: s/d 36 (sd36), 36–100 (smp100), 100–240 (smp240), > 240 (lbh240) | Ya |
| I.6 Sertifikat | Sama dengan I.5 | Sama dengan I.5 | Ya |
| II.1 Referensi | Nama, alamat, kota, provinsi, negara, telepon, email, hubungan | Tidak ada | Tidak ada |
| II.2 Pendapat | Satu kotak uraian tentang Kode Etik Insinyur dan pengalaman etika profesi | Tidak ada | Tidak ada |
| III Kualifikasi | Tanggal mulai/berakhir (atau "masih bekerja"), instansi, jabatan, nama proyek, pemberi tugas, lokasi, nilai tanggung jawab, nilai proyek (rupiah), uraian sesuai NSPK, bukti | Durasi: 1–3 th (smp3), 4–7 (smp7), 8–10 (smp10), > 10 (lbh10). Jabatan: Anggota/Staff/Dosen, Supervisor/Site Engineer/KaLab, Direktur/Ketua Tim/Dekan, Pengarah/Adviser. SDM: Sedikit–Sangat Banyak. Kesulitan dan Skala: Rendah–Sangat Tinggi | Ya |
| IV Mengajar | Tahun mulai/selesai, lembaga, mata ajaran, lokasi, uraian, bukti | Perioda: 1–9, 10–14, 15–19, > 20 th. Jabatan: Staf Pengajar, Pimpinan. SKS: 1 SKS, 2–3 SKS, 4 SKS | Ya |
| V.1 Karya Tulis | Judul, media, kota, negara, bulan, tahun, uraian, bukti | Tingkat media: Lokal, Nasional, Regional, Internasional. Kesulitan dan manfaat: Rendah–Sangat Tinggi (ren/sed/tin/stin) | Ya |
| V.2 Makalah | Judul makalah, nama seminar, penyelenggara, lokasi, waktu, uraian, bukti | Tingkat: Lokal, Nasional, Internasional, Invited/Keynote (Inv). Kesulitan: ren/sed/tin/stin | Ya |
| V.3 Seminar diikuti | Nama seminar, penyelenggara, lokasi, waktu, uraian, bukti | Sama dengan V.2 | Ya |
| V.4 Inovasi | Judul, uraian, bulan, tahun, media publikasi, bukti | Tingkat: Lokal, Nasional, Internasional (tidak ada Regional). Kesulitan: ren/sed/tin/stin | Ya |
| VI Bahasa | Nama bahasa, jenis tulisan, nilai TOEFL atau sejenis, bukti | Jenis: Daerah (Da), Nasional (Na), Asing (In). Verbal: Pasif tertulis, Aktif tertulis/lisan | Ya |

Form I.3 mengirim `Loc` untuk organisasi lokal, sedangkan kolom database hanya menerima `Lok`. Nilai yang tidak dikenal disimpan kosong oleh MySQL: di dump terbaru ada 218 baris organisasi dengan tingkat kosong dan tidak satu pun bernilai `Lok`.

## 8. Model data inti

Penilaian RPL bertumpu pada empat tabel; tabel portofolio (bagian 7) menjadi sumber dokumen yang dinilai.

| Tabel | Kunci | Isi penting | Ditulis oleh |
| --- | --- | --- | --- |
| `tbl_user` | `user_id` | `username`, `password` (bcrypt), `tipe_user`, `status`, `tipe_peserta` (RPL/Reguler), `confirmcapes`, `ajukanfair`, `thnajaran`, `semester` | Register, Admin |
| `tbl_bimbing` | `bimbing_id` | `mhs_id`, `dosen_id` (Pembimbing) | Admin |
| `tbl_pengujirpl` | `ujirpl_id` | `mhsrpl_id`, `dosenrpl_id` (Penilai) | Admin |
| `tbl_nilaimkrpl` | `nilairpl_id` | `mhs_id`, `dosen_id`, `tipedosen` (Pembimbing/Penilai), `namamk` (kodeetik, profesi, k3lh, studikasus, seminar), `namatbl` (kode form: 12, 13, 14, 15, 16, 21, 22, 3, 4, 51, 52, 53, 6), `id_tbl` (baris di tabel form), `nilaip`, `nilaiq`, `nilair`, status `save`/`submit`/`confirm` | Dosen |
| `tbl_nilairplsiak` | `nilaisiak_id` | `mhs_id`, `tahun`, `semester`, nilai desimal per MK: `kodeetik`, `profesi`, `k3lh`, `studikasus`, `seminar`, `proyekkeinsinyuran` | Admin (konfirmasi) |
| `tbl_config` | `config_id` | Pasangan nama dan nilai (`tahun_aktif`, `sem_aktif`, ...) | Admin |
| `tbl_kompetensi` | `komp_id` | `komp_code`, `komp_desc`, `komp_parent` | Admin |

Satu baris `tbl_nilaimkrpl` = satu dokumen FAIR, dinilai satu dosen, untuk satu MK. Dokumen yang sama bisa muncul di beberapa MK dan dinilai ulang di tiap MK.

Kolom `proyekkeinsinyuran` ada di `tbl_nilairplsiak` tetapi tidak pernah diisi oleh kode penilaian RPL.

## 9. Cara dan rumus penilaian dibandingkan Bakuan PII

Skala P, Q, R (1 sampai 4) di aplikasi sebagian besar sudah mengikuti Bakuan, tetapi rumus nilai berbeda dan beberapa skor bawaan rusak karena kode enum tidak cocok.

### 9.1 Rumus di Bakuan dan di kode

Bakuan PII menilai setiap butir sebagai perkalian tiga faktor, dengan nilai maksimal 64:

```latex
T = P \times Q \times R, \qquad 1 \le P, Q, R \le 4, \qquad T_{maks} = 64
```

Kode memakai dua perhitungan yang terpisah:

| Lapisan | Di mana | Rumus di kode | Selisih dengan Bakuan |
| --- | --- | --- | --- |
| Skor mandiri FAIP (Rekapitulasi) | `Userfair*` saat mahasiswa menyimpan entri | I.3 dan I.6: W1 = P × R. I.4: W1 = Q × R. I.5: W2 = P × R. III: W2 = P × Q. IV, V.1–V.4, VI: P × Q × R | Hanya sebagian form yang memakai P × Q × R. P, Q, R juga dijumlahkan sekali per kompetensi yang dicentang, sehingga mencentang 3 kompetensi membuat P, Q, R tiga kali lipat |
| Nilai mata kuliah (dosen) | `Nilairpl::docs`, `Manpeserta::lihatnilairpl` | Rata-rata per dosen = Σ(Q × R) ÷ jumlah butir, rentang 1–16 | **P diisi dan disimpan, tetapi tidak dipakai.** Skala 1–16, bukan 1–64 |

Nilai mata kuliah di kode:

```latex
\bar{N}_{dosen} = \frac{1}{n} \sum_{i=1}^{n} Q_i \times R_i \qquad N_{akhir} = \frac{\bar{N}_{Pembimbing} + \bar{N}_{Penilai}}{2}
```

Huruf mutu dari `nilai_huruf_rpl()`: ≤ 2,74 = C; ≤ 4,40 = C+; ≤ 6,24 = B−; ≤ 7,90 = B; ≤ 9,74 = B+; ≤ 11,40 = A−; ≤ 16 = A. Rata-rata 0 (belum dinilai) juga tercetak sebagai C.

### 9.2 Skor bawaan per form dibandingkan Bakuan

Tabel ini membandingkan nilai yang dipilihkan otomatis di layar dosen dengan Bakuan. Dosen tetap bisa mengubah setiap dropdown.

| Form (aplikasi → Bakuan) | P | Q | R |
| --- | --- | --- | --- |
| I.2 Pendidikan → I.2 | Sesuai Bakuan. Lulusan S1 21–25 tahun tidak mendapat nilai (celah juga ada di Bakuan) | **Berbeda.** Bakuan: IPK < 3,0 = 2, > 3,0 = 3. Kode menambah nilai 4 (S1 > 3,5; S2 > 3,75; S3 > 3,76). Dropdown memakai `== 4` di semua opsi, sehingga yang tampil selalu 4 | **Berbeda.** Aturan sama dengan Q. Nama field `nilaipend_r` tanpa `[]`, sehingga hanya satu nilai terkirim; butir pendidikan kedua dan seterusnya tersimpan R = 0 |
| I.3 Organisasi → I.3 | Mengikuti anotasi Bakuan (jumlah organisasi: 1–5 = 1, 6–15 = 2, 16–20 = 3, > 20 = 4; PII = 4). Pengecekan PII tidak memfilter `user_id`, sehingga satu anggota PII di database membuat semua mahasiswa mendapat P = 4. Skor mandiri masih memakai lama keanggotaan (aturan yang dicoret) | Sesuai (2/3/4) | Aturan di layar dosen sesuai, tetapi form mengirim `Loc` sedangkan database hanya menerima `Lok`. Tingkat organisasi lokal tersimpan kosong, sehingga R tidak terisi otomatis |
| I.4 Penghargaan → I.4 | Sesuai (1 per penghargaan) | Sesuai (2/3/4) | Sesuai (1–4) |
| I.5 Pelatihan → I.5 | Sesuai, kecuali view Kode Etik dan K3LH mencari `lbih240`, padahal enum `lbh240`, sehingga pelatihan > 240 jam tidak mendapat 4 | Sesuai (Peserta = 2) | Sesuai (Dasar 2, Lanjut 3) |
| I.6 Sertifikat → (tidak ada) | Memakai aturan I.5 | Bawaan 2 | Dasar 2, Lanjut 3 |
| II.1 Referensi Kode Etik → II.1 | **Berbeda.** Bakuan memberi T langsung: Sangat baik 64, Baik 50–63, Sedang 35–49, Kurang < 35. Kode: P dari jumlah referensi, Q dan R dipilih manual 1–4 | Manual | Manual |
| II.2 Pendapat Kode Etik → II.2 | **Berbeda**, sama seperti II.1 | Manual | Manual |
| III Kualifikasi → III.1, III.3–III.5 | **Rusak sebagian.** Enum DB `smp3, smp7, smp10, lbh10`. Layar dosen mencari `lbih10`; skor mandiri mencari `smpe10` dan `lbih10`. Pengalaman 8–10 dan > 10 tahun tidak mendapat P | Sesuai (1–4 dari jabatan) | **Tidak ada bawaan.** Bakuan memakai nilai proyek (≤ US$1 juta sampai > US$10 juta), nilai tanggung jawab dan SDM. Data `ProjValue`, `RspnValue`, `Hresource`, `Diff`, `Scale` tersimpan tetapi tidak dipakai |
| IV Mengajar → III.2 | Sesuai (1–9, 10–14, 15–19, > 19 tahun) | Bawaan Staf pengajar = 2 | Sesuai (1 SKS = 1, 2–3 SKS = 2, 4 SKS = 3) |
| V.1 Karya Tulis → IV.1 | Sesuai (1 per tulisan) | Lokal 1, Nasional 2, lainnya 3 | **Rusak.** View mencari `Rendah/Sedang/Tinggi/Sangat Tinggi`, padahal enum `ren/sed/tin/stin`, sehingga tidak pernah terisi otomatis |
| V.2 Makalah Seminar → IV.2 | Sesuai | **Berbeda.** Invited/Keynote (`Inv`) mendapat 3; anotasi Bakuan memberi 4 | **Rusak**, sama dengan V.1 |
| V.3 Seminar Diikuti → IV.3 | Manual | Manual | Manual |
| V.4 Inovasi/Paten → IV.4 | **Tidak dinilai dosen.** Form ini tidak masuk filter MK mana pun | Tidak dinilai | Tidak dinilai |
| VI Bahasa → V | Sesuai (1–2 = 2, 3 = 3, ≥ 4 = 4) | Sesuai (1/2/3) | Sesuai (Pasif 2, Aktif 3) |

## 10. Rekap nilai dan pemetaan ke mata kuliah

Sebuah dokumen FAIR masuk ke mata kuliah bila kolom `kompetensi`-nya memuat salah satu kode filter MK tersebut. Filter ini ditulis langsung di controller (`$where = "... kompetensi LIKE '%W.1.2.%' ..."`), bukan di tabel konfigurasi.

### 10.1 Pemetaan form dan kompetensi ke lima mata kuliah

| Mata kuliah (`namamk`) | Kode kompetensi yang memicu (Dosen Pembimbing) | Form yang ikut dinilai | Ambang submit Σ(Q × R) |
| --- | --- | --- | --- |
| Kode Etik dan Etika Profesi Insinyur (`kodeetik`) | W.1.2.\* | II.1 dan II.2 (semua entri), I.3, I.4, I.6 | ≥ 50 |
| Profesionalisme (`profesi`) | W.1.1.*, W.2.2.* | I.2, I.3, I.4, I.5, I.6 (sertifikat juga wajib W.1.1), III, IV, V.3 | ≥ 50 |
| Keselamatan, Kesehatan, Keamanan Kerja dan Lingkungan Hidup (`k3lh`) | W.1.3.*, W.1.4.*, W.2.*, W.3.1.5, W.4.5.*, P.8.3.6, P.9.1.*, P.9.4.*, P.10.2.1, P.11.1.2, P.11.3.\* | I.3, I.4, I.6, III | ≥ 50 |
| Studi Kasus (`studikasus`) | W.2.1, W.2.3–W.2.6, W.3.1–W.3.6, W.4.1–W.4.3 | I.2, I.5, I.6, III, IV, V.1, V.2, V.3, VI | ≥ 100 |
| Seminar (`seminar`) | W.4.4.*, W.4.5.* | V.3 (semua entri, tanpa filter kompetensi); V.1, V.2, I.5, I.6, III, IV, VI (hanya yang cocok filter) | ≥ 50 |
| Proyek Keinsinyuran (`proyekkeinsinyuran`) | Tidak ada | Tidak ada; kolom ada di `tbl_nilairplsiak` tetapi tidak diisi | Tidak ada |

Filter Dosen Penilai (`Mannilairpl`) **tidak sama** dengan Dosen Pembimbing. Pada K3LH, Penilai hanya memakai `W.4.5.8`, `W.4.5.9`, `P.9.1.4`, `P.9.1.5`, `P.9.4.1`, `P.9.4.2`, `P.9.4.6` (bukan `W.4.5.*` dan `P.9.*`). Pada Seminar, Penilai memakai `W.4.4.*`, `*.4.3.*` dan `*.4.5.*`. Akibatnya kedua dosen bisa melihat jumlah butir berbeda untuk MK yang sama, sehingga rata-rata mereka berbeda walau menilai dengan cara yang sama.

### 10.2 Alur rekap dan threshold selisih

&#91;embedded content: alur rekap nilai RPL · 6 tahap, 2 dosen paralel\]

Kedua dosen menilai terpisah; hanya di tahap gabungan sistem membandingkan selisih mereka, dan Admin menyimpan rata-ratanya apa adanya.

1. Tiap dosen menyimpan skor per butir di `tbl_nilaimkrpl`.
2. Layar rekap Admin menghitung per MK: total Σ(Q × R), rata-rata Pembimbing, rata-rata Penilai, dan huruf mutu masing-masing.
3. Rata-rata total = (rata-rata Pembimbing + rata-rata Penilai) ÷ 2. Bila salah satu dosen belum menilai (rata-rata 0), rata-rata total ditulis 0.
4. Selisih = |rata-rata Pembimbing − rata-rata Penilai|. **Threshold = 2 poin pada skala 1–16**, ditulis langsung di view `nilairplpeserta.php` (`abs($kurang) >= 2`). Sel yang melewati ambang berwarna merah.
5. Admin menekan **Konfirmasi Nilai RPL**. Rata-rata total kelima MK dikirim dari input tersembunyi di form, lalu disimpan ke `tbl_nilairplsiak` dengan `tahun_aktif` dan `sem_aktif`.
6. `/rekapnilairpl` menampilkan daftar nilai final semua mahasiswa.

Ambang 2 poin setara satu sampai dua tingkat huruf mutu. Contohnya, rata-rata 7,5 (B) dan 9,6 (B+) berselisih 2,1 dan ditandai merah.

### 10.3 Kesesuaian dengan panduan Penyetaraan Portofolio RPL dengan Mata Kuliah

Panduan prodi (gambar "Penyetaraan Portofolio RPL dengan Mata Kuliah") memetakan 7 dokumen jalur RPL ke 6 mata kuliah jalur reguler: dokumen 1–3 (CV, Biografi, Portofolio Studi Kasus Profesionalisme) ke Profesionalisme 2 sks; dokumen 4 ke Kode Etik 2 sks; dokumen 5 ke K3LL 2 sks; dokumen 6 ke "Pemateri pada seminar, workshop, dan diskusi" 2 sks; gabungan dokumen 1–6 ke Studi Kasus 4 sks; dokumen 7 (Laporan/Karya Tulis Praktik Keinsinyuran, dibimbing di kampus) ke Praktik Keinsinyuran 12 sks.

Kesimpulan: **kode baru sebagian konsisten.** Lima MK pertama sudah ada dan dinilai, tetapi pemetaannya memakai kode kompetensi FAIR, bukan dokumen portofolio seperti di panduan. Studi Kasus tidak dibangun dari gabungan dokumen 1–6, MK Seminar ikut menghitung seminar yang hanya dihadiri, bobot sks tidak dipakai, dan Praktik Keinsinyuran tidak masuk rekap nilai RPL.

| Panduan (dokumen → MK, sks) | Implementasi di kode | Status |
| --- | --- | --- |
| 1. CV, 2. Biografi, 3. Portofolio Studi Kasus Profesionalisme → Profesionalisme (2) | `profesi`: entri FAIR dengan kompetensi W.1.1 atau W.2.2 dari I.2 Pendidikan, I.3 Organisasi, I.4 Penghargaan, I.5 Pelatihan, I.6 Sertifikat, III Pengalaman kerja, IV Mengajar, V.3 Seminar. Tidak ada dokumen "Studi Kasus Profesionalisme" tersendiri; I.1 Data pribadi tidak dinilai. | Sebagian sesuai |
| 4. Portofolio Studi Kasus Kode Etik → Kode Etik (2) | `kodeetik`: II.1 Referensi kode etik dan II.2 Pendapat tentang etika (semua entri), ditambah I.3, I.4, I.6 yang berkompetensi W.1.2. | Sesuai |
| 5. Portofolio Studi K3L → K3LL (2) | `k3lh`: entri I.3, I.4, I.6, III dengan kompetensi W.1.3, W.1.4, W.2, W.3.1.5, W.4.5, P.8.3.6, P.9.1, P.9.4, P.10.2.1, P.11. Nama MK di kode "K3LH", di panduan "K3LL". Filter Penilai berbeda dari Pembimbing (lihat di atas). | Sebagian sesuai |
| 6. Portofolio Seminar → Pemateri pada seminar, workshop, diskusi (2) | `seminar`: V.1 Karya tulis dan V.2 Makalah yang disajikan (W.4.4/W.4.5), ditambah **semua** entri V.3 "Seminar/Lokakarya yang diikuti" tanpa filter, serta I.5, I.6, III, IV, VI. Panduan menekankan peran sebagai pemateri, sedangkan V.3 berisi seminar yang hanya dihadiri. | Tidak sesuai sebagian |
| Gabungan 1–6 → Studi Kasus (4) | `studikasus`: filter sendiri (W.2.1, W.2.3–W.2.6, W.3.1–W.3.6, W.4.1–W.4.3) atas I.2, I.5, I.6, III, IV, V.1–V.3, VI. Tidak diturunkan dari nilai atau dokumen kelima MK lain, dan ambang submit-nya ≥ 100 (dua kali MK lain). | Tidak sesuai |
| 7. Laporan/Karya Tulis Praktik Keinsinyuran → Praktik Keinsinyuran (12) | Dinilai di modul terpisah (Tugas Akhir/Pengujian PK, `tbl_nilaita`). Kolom `proyekkeinsinyuran` di `tbl_nilairplsiak` ada, tetapi tidak pernah diisi oleh controller mana pun, sehingga nilai PK tidak masuk rekap RPL. | Tidak terhubung |
| Bobot sks (2, 2, 2, 2, 4, 12) | Tidak dipakai. Tiap MK disimpan sebagai rata-rata terpisah; tidak ada perhitungan IP berbobot sks. | Tidak ada |

Rekomendasi: (a) pindahkan pemetaan dokumen/kompetensi → MK ke tabel konfigurasi agar bisa disesuaikan prodi tanpa mengubah kode, dan samakan untuk Pembimbing dan Penilai; (b) tetapkan dengan prodi apakah Studi Kasus dinilai dari gabungan dokumen 1–6 (mis. rata-rata berbobot kelima MK atau rubrik khusus) dan ubah kode sesuai keputusan itu; (c) batasi MK Seminar ke entri sebagai pemateri (V.2, dan V.3 hanya bila peran pemateri); (d) tambahkan sks per MK dan sambungkan nilai PK ke kolom `proyekkeinsinyuran`.

## 11. Temuan, risiko dan rekomendasi

Tiga temuan keamanan perlu ditutup sebelum semester berikutnya karena memungkinkan mahasiswa mengubah nilainya sendiri. Sisanya membuat nilai menyimpang dari Bakuan PII.

### 11.1 Keamanan

| No | Temuan | Lokasi | Dampak | Rekomendasi |
| --- | --- | --- | --- | --- |
| K1 | Cek hak akses memakai `&&`, sehingga hanya menolak pengguna yang belum login | Hampir semua controller (`Nilairpl`, `Mannilairpl`, `Manpeserta::confirmnilairpl`, `Mancapes::prosescapes`, `Userfair*`, `Bimbingfair*`) | Akun mahasiswa bisa membuka URL penilaian, menyimpan nilai, atau menjalankan konfirmasi Admin | Ganti dengan Filter CI4 per peran (`role:admin`, `role:penilai`) di `Config/Filters.php`, dan cek bahwa dosen memang terdaftar untuk mahasiswa tersebut |
| K2 | SQL injection: `$mhs_id` dari URL disisipkan langsung ke string `$where` | `Nilairpl`, `Mannilairpl` (`profesi`, `k3lh`, `seminar`, `studikasus`) | Pembacaan atau perubahan seluruh database | Pakai Query Builder (`where('user_id', $id)->groupStart()->like(...)`) atau binding |
| K3 | Nilai akhir dikirim dari `<input type=hidden>` | `nilairplpeserta.php` → `confirmnilairpl` | Nilai final bisa diubah lewat browser | Hitung ulang di server saat konfirmasi |
| K4 | Filter CSRF nonaktif | `Config/Filters.php` | Form bisa dikirim dari situs lain atas nama pengguna yang login | Aktifkan `csrf` global |
| K5 | Akses dokumen orang lain lewat ID di URL | `Bimbingfair*/docs/{id}`, `Mancapes/*/{id}` | Data pribadi dan ijazah terbuka bagi pengguna login mana pun | Cek kepemilikan atau relasi bimbingan |
| K6 | Kredensial API PII ditulis di kode dan dikirim lewat HTTP biasa | `Libraries/Sendfaip.php` | Kredensial bocor bila repo tersebar | Pindahkan ke `.env`, minta endpoint HTTPS |
| K7 | Lebih dari 40 dump SQL berisi data pribadi ada di folder aplikasi | Akar `webppi/` | Bisa diunduh bila server melayani folder itu | Pindahkan ke luar web root dan batasi aksesnya |
| K8 | `CI_ENVIRONMENT = development`, CodeIgniter 4.1.4 (2021) | `.env`, `system/` | Pesan galat rinci terbuka; celah keamanan versi lama | Set `production`; tingkatkan ke CodeIgniter 4.7.x yang butuh PHP ≥ 8.2 ([syarat server](https://codeigniter4.github.io/userguide/intro/requirements.html), [rilis](https://github.com/codeigniter4/framework/releases)) |

### 11.2 Kesesuaian dengan Bakuan PII

| No | Temuan | Rekomendasi |
| --- | --- | --- |
| B1 | Nilai MK memakai Q × R (1–16); P diabaikan | Diputuskan prodi: pakai T = P × Q × R (1–64), lalu susun ulang tabel huruf mutu dan ambang submit (lihat 11.7) |
| B2 | II.1 dan II.2 dinilai dengan P, Q, R, bukan rubrik T langsung (64 / 50–63 / 35–49 / < 35) | Ganti dengan satu pilihan rubrik empat tingkat |
| B3 | Ketidakcocokan enum: III (`smp10`, `lbh10`), I.5 (`lbh240`), V.1 dan V.2 (`ren/sed/tin/stin`), I.3 form mengirim `Loc` ke kolom enum `Lok` | Satukan kode enum di satu file konstanta atau di tabel bakuan |
| B4 | I.2: dropdown Q selalu menampilkan 4; R butir kedua tersimpan 0; Q dan R punya tingkat 4 yang tidak ada di Bakuan | Perbaiki atribut `selected`, ganti nama field menjadi `nilaipend_r[]`, sesuaikan dengan Bakuan |
| B5 | P organisasi bernilai 4 untuk semua mahasiswa bila ada satu anggota PII di database | Tambahkan filter `user_id` |
| B6 | V.2 Invited/Keynote mendapat Q = 3, anotasi Bakuan memberi 4 | Petakan `Inv` ke 4 |
| B7 | III: R tidak punya bawaan walau nilai proyek tersimpan | Hitung R dari `ProjValue`, `RspnValue`, `Hresource`, `Diff` sesuai tabel Bakuan |
| B8 | V.4 Inovasi/Paten tidak masuk MK mana pun; Proyek Keinsinyuran tidak terisi | Diputuskan prodi: V.4 dan Proyek Keinsinyuran masuk ke penilaian Studi Kasus (lihat 11.7) |
| B9 | Skor mandiri menjumlahkan P, Q, R per kompetensi yang dicentang, dan rumus W tidak seragam | Hitung sekali per entri dengan T = P × Q × R |

### 11.3 Alur rekap

| No | Temuan | Rekomendasi |
| --- | --- | --- |
| R1 | Filter kompetensi Pembimbing dan Penilai berbeda untuk K3LH dan Seminar | Simpan pemetaan MK–kompetensi di satu tabel dan pakai untuk kedua dosen |
| R2 | Selisih ≥ 2 hanya diwarnai; Admin tidak bisa menetapkan nilai akhir sendiri | Tambah kolom nilai akhir Admin, alasan, dan jejak audit |
| R3 | Threshold 2 ditulis langsung di view | Pindahkan ke `tbl_config` |
| R4 | Konfirmasi ulang memanggil `update($mhs_id)` pada kunci `nilaisiak_id`, sehingga bisa memperbarui baris mahasiswa lain | `where('mhs_id', $mhs_id)->set(...)->update()` |
| R5 | Cek duplikat `>= 2` masih mengizinkan dua Pembimbing atau dua Penilai | Ganti menjadi `>= 1`, beri unique index |
| R6 | Rata-rata 0 tetap tercetak sebagai huruf C | Tampilkan "belum dinilai" |

### 11.4 Temuan dari uji sisi mahasiswa (3 Desember 2026)

| No | Temuan | Bukti | Rekomendasi |
| --- | --- | --- | --- |
| M1 | Akun mahasiswa bisa membuka halaman Admin "Daftar Peserta PPI RPL" (`/index.php/manpeserta`), lengkap dengan nama, dosen dan tombol penetapan | Diuji langsung dengan `testmhsrpl`; ini membuktikan K1 | Prioritas tertinggi, lihat K1 |
| M2 | Menu "Lihat Nilai RPL" mengarah ke `/nilairpl` dan galat 404 | `Nilairpl` tidak punya method `index` | Buat halaman nilai mahasiswa yang membaca `tbl_nilairplsiak` miliknya sendiri |
| M3 | Tombol Submit di VII Pernyataan tidak menyimpan apa pun; tanggal dan jam di kalimat pernyataan kosong | `Userfair7::pernyataanproses` hanya redirect | Simpan `confirmfair = Ya` beserta waktunya, lalu kunci isian |
| M4 | Form I.2 Pendidikan tidak punya klaim kompetensi, sehingga pendidikan jarang masuk MK Profesionalisme dan Studi Kasus | Sekitar 8 dari 408 baris pendidikan memuat kode kompetensi | Tambahkan klaim kompetensi atau ambil semua entri I.2 seperti II.1 dan II.2 |
| M5 | Tingkat organisasi lokal tersimpan kosong (`Loc` vs `Lok`) | 218 baris `tbl_organisasi` bertingkat kosong | Ubah value di form menjadi `Lok`, perbaiki data lama |
| M6 | Entri FAIR tetap bisa diubah dan dihapus setelah diajukan atau dinilai | Tidak ada pengecekan `ajukanfair` atau `nilairpl_submit` di `Userfair*` | Kunci entri setelah diajukan, atau tandai entri yang berubah setelah dinilai |
| M7 | Estimasi IPP/IPM/IPU hanya memakai jumlah total; batas per unit tidak dicek dan I.2 tidak ikut dihitung | `Userfairrekap::docs` | Cek setiap unit terhadap batasnya |
| M8 | Login lewat `/webppi/public/` kembali ke halaman login tanpa pesan galat, sedangkan lewat `/webppi/public/index.php/home` berhasil | Diuji di localhost | Periksa `mod_rewrite` dan `.htaccess` di WAMP, dan tampilkan pesan galat login |

### 11.5 Temuan dari uji sisi Admin (3 Desember 2026)

| No | Temuan | Bukti | Rekomendasi |
| --- | --- | --- | --- |
| A1 | Tombol Tambah Penilai dan Ubah Data Penilai di Manajemen Penilai galat 404 | `Manpenilai` hanya punya method `index`; diuji di localhost | Arahkan ke `/manuser/tambahanggota`, atau buat method-nya |
| A2 | Menu Laporan di menu Admin biasa mengarah ke `/laporan`, padahal tidak ada controller `Laporan` | `menuadmin.php` | Hapus menu atau buat halaman laporan |
| A3 | Pilihan "Pindah ke Regular" di Calon Peserta mengirim status `regular`, padahal enum `tbl_user.status` tidak punya nilai itu; `tipe_peserta` juga tidak diubah | `capes.php`, `Mancapes::prosescapes` | Tambahkan nilai ke enum dan ubah `tipe_peserta = Reguler` |
| A4 | Satu mahasiswa bisa muncul beberapa kali di Manajemen Peserta dengan kombinasi dosen berbeda | Terlihat di localhost: satu nama muncul di 5 baris; akibat cek duplikat `>= 2` (R5) | Bersihkan data ganda, beri unique index pada `mhs_id` |
| A5 | Tombol Hapus akun, kompetensi, konfigurasi dan pengumuman memakai tautan GET (`/manuser/hapusanggota/{id}`) tanpa konfirmasi server dan tanpa CSRF | Kode `anggota.php`, `kompetensi.php`, `konfigurasi.php`, `pengumuman.php` | Ubah menjadi POST dengan token CSRF |
| A6 | Kirim FAIP memakai periode tetap 2023–2025 dan sertifikat IPP untuk semua peserta | `Apifaip::sendfaip` | Ambil periode dan jenis sertifikat dari data peserta |
| A7 | Kolom Tahun dan Semester di Rekap Nilai diisi saat konfirmasi pertama dan tidak berubah pada konfirmasi ulang | `Manpeserta::confirmnilairpl` | Simpan riwayat per konfirmasi, atau perbarui bersama nilai |
| A8 | Rekap Nilai tidak punya kolom Proyek Keinsinyuran dan tidak bisa difilter per tahun atau semester | `daftarnilaifinal.php` | Tambahkan filter dan kolom MK keenam |

### 11.6 Temuan uji peran dosen

- **D1. Akun dosen uji belum punya mahasiswa.** Setelah diaktifkan, test123 bisa login dan langsung masuk ke Dashboard Penilai, tetapi daftar bimbingan dan daftar Penilaian RPL kosong karena belum ada baris di `tbl_bimbing`/`tbl_pengujirpl`. Admin perlu menugaskan mahasiswa dulu sebelum alur Simpan/Submit bisa diuji dengan akun ini.
- **D2. `dosen_id` diambil dari URL/form, bukan dari sesi.** `/nilairpl/docs/{mhs}/{dosen}`, halaman per MK, `*simpan`, dan `submitnilairpl` memakai `dosen_id` kiriman browser dan tidak memeriksa relasi di `tbl_bimbing`/`tbl_pengujirpl`. User mana pun yang login dapat melihat, mengubah, atau men-submit nilai atas nama dosen lain untuk mahasiswa mana pun. **Terbukti langsung:** login sebagai test123 (tanpa mahasiswa bimbingan), membuka `/nilairpl/docs/448/1` menampilkan nilai Pembimbing milik dosen lain lengkap dengan tombol Submit.
- **D3. Simpan menghapus nilai peran lain.** Query hapus di `*simpan` (Nilairpl dan Mannilairpl) hanya memfilter `mhs_id`, `dosen_id`, `namamk`, tanpa `tipedosen`. Bila satu dosen menjadi Pembimbing sekaligus Penilai (terjadi di data, lihat 5.1 butir 5), menyimpan nilai sebagai Penilai menghapus nilai Pembimbing untuk MK yang sama, dan sebaliknya.
- **D4. Tidak ada validasi peran ganda.** Admin dapat menunjuk dosen yang sama sebagai Pembimbing dan Penilai, sehingga prinsip dua penilai independen gugur.
- **D5. Nilai tidak terkunci setelah submit atau confirm.** Tombol Simpan tetap ada. Simpan menghapus lalu menulis ulang baris dengan `nilairpl_submit = Tidak` dan `nilairpl_confirm = Tidak`, sehingga status confirm hilang diam-diam, sementara nilai akhir di `tbl_nilairplsiak` tidak ikut diperbarui.
- **D6. Ambang submit dihitung dari input tersembunyi.** Bobot per MK dikirim sebagai hidden input di form ringkasan, lalu dibandingkan dengan ambang. Nilainya bisa diubah dari browser. Bila gagal, submit juga mengubah status menjadi Tidak dan menampilkan "Ada data bobot yang masih kurang".
- **D7. Status di daftar mahasiswa salah sumber.** `Manbimbing` dan `Mannilairpl` mengambil status dari baris pertama `tipedosen` yang sama tanpa filter `dosen_id`, sehingga dosen bisa melihat "Sudah submit" padahal dirinya belum menilai (mahasiswa 407).
- **D8. Halaman indeks FAIR bimbingan tanpa cek login.** `Bimbingfair::docs` memakai kondisi `(!$logged_in) && ($issadmin || $isadmin || $ispenilai)` yang tidak pernah benar untuk pengunjung anonim, sehingga daftar form beserta nama mahasiswa terbuka tanpa login. Sub-halaman form tetap dicek (dengan pola `&&` yang lemah, lihat K1).
- **D9. Kode mati di Bimbingfair.** `Bimbingfair3`, `Bimbingfairrekap`, dll. masih memuat fungsi tambah/ubah/hapus hasil salinan dari `Userfair*` yang menulis ke `user_id` sesi. View bimbingan tidak menautkannya, tetapi rutenya tetap terbuka lewat autoroute.
- **D10. Tautan tanpa `index.php`.** Semua tautan di menu dosen dibentuk dari `base_url()` tanpa `index.php`, sehingga di localhost tanpa mod\_rewrite setiap klik kembali ke login. Di server produksi ini tidak terjadi bila `.htaccess` aktif.
- **D11. Indikator organisasi PII tidak per mahasiswa (konfirmasi B5 di layar).** Di `Nilairpl::profesi` dan `Nilairpl::k3lh`, `org_pii` diambil dengan `where('Type', 'PII')` tanpa filter `user_id`, sehingga tulisan "Terdapat organisasi PII: Ya" muncul untuk semua mahasiswa selama ada satu pengguna mana pun yang punya organisasi PII. Ini memengaruhi nilai P yang dipilihkan untuk dosen.

### 11.7 Keputusan prodi atas pertanyaan terbuka (3 Desember 2026)

- **Rumus nilai MK: mengikuti T = P × Q × R secara penuh.** Kode saat ini memakai Q × R (P diabaikan, skala 1–16), jadi perlu diubah. Dampaknya: (a) skala per butir menjadi 1–64; (b) batas huruf mutu di `nilai_huruf_rpl` (≤ 16 = A) harus disusun ulang untuk skala 64; (c) ambang submit Σ (≥ 50, ≥ 100) harus dihitung ulang karena ikut membesar sekitar 4 kali; (d) form yang memberi P sekali untuk beberapa baris (mis. I.3 Organisasi) harus memakai P itu untuk setiap butir; (e) nilai lama di `tbl_nilaimkrpl` sudah menyimpan P, sehingga bisa dihitung ulang tanpa input ulang dosen.
- **Threshold selisih: dalam poin, dengan selisih seperti di kode (2 poin).** Aturan ini sudah sesuai, tetapi saat ini nilainya hard-coded di `Views/maintemp/nilairplpeserta.php` dan hanya mewarnai sel merah tanpa menahan konfirmasi. Catatan penting: setelah rumus diubah ke P × Q × R, rentang nilai 4 kali lebih lebar, sehingga selisih 2 poin menjadi jauh lebih ketat dibanding sekarang. Prodi perlu menegaskan apakah tetap 2 poin pada skala 64 atau disetarakan (mis. 8 poin). Sebaiknya nilai ini dipindah ke `tbl_config` agar bisa diatur admin.
- **Proyek Keinsinyuran dan form V.4: masuk ke rekap untuk menilai Studi Kasus.** Kode saat ini tidak melakukannya: V.4 tidak termasuk filter MK mana pun, nilai PK di modul Tugas Akhir (`tbl_nilaita`) tidak disambungkan, dan kolom `proyekkeinsinyuran` tidak pernah diisi. Perubahan yang diperlukan: tambahkan entri V.4 ke halaman penilaian Studi Kasus (untuk kedua dosen), dan masukkan nilai Proyek/Praktik Keinsinyuran sebagai komponen nilai Studi Kasus di rekap. Bobot komponen PK terhadap Studi Kasus perlu ditetapkan prodi. Ini sejalan dengan panduan penyetaraan (bagian 10.3) bahwa Studi Kasus merupakan gabungan portofolio.
