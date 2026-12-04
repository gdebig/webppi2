# PRD — Web PPI FT UI (engine baru)

Versi 1.0 · 3 Desember 2026 · Sumber: SDD Pembaruan Engine Web PPI FT UI

## 1. Ringkasan produk

Web PPI FT UI mengelola portofolio FAIR calon insinyur di Program Profesi Insinyur (PPI) FT UI, jalur RPL. Aplikasi ini mengubah portofolio itu menjadi nilai mata kuliah. Engine baru menggantikan aplikasi lama (CodeIgniter 4.1.4) dengan tiga tujuan:

1. Menutup celah keamanan dan memperbaiki semua bug yang tercatat.
2. Membuat penilaian dua dosen konsisten dan sesuai Bakuan Penilaian Insinyur Profesional PII, yaitu T = P × Q × R.
3. Menambah administrasi akademik: tahun ajaran aktif, periode registrasi, import mahasiswa, filter per angkatan dan semester, dan laporan nilai.

Pengguna: kurang dari 100 mahasiswa per angkatan. Beban puncak terjadi di sekitar tenggat semester.

## 2. Peran pengguna

| Peran | Tujuan utama |
| --- | --- |
| Calon peserta | Mendaftar saat periode registrasi dibuka dan melengkapi data awal |
| Mahasiswa | Mengisi 18 form FAIR, mengajukan, lalu melihat nilai akhirnya |
| Dosen Pembimbing | Membimbing pengisian FAIR (catatan revisi) dan menilai P, Q, R per mata kuliah |
| Dosen Penilai | Menilai P, Q, R per mata kuliah secara independen |
| Admin prodi | Mengatur periode, mengimport mahasiswa, menugaskan dosen, memutuskan selisih nilai, mengonfirmasi nilai, membuat laporan |
| Super Admin | Semua fungsi Admin, ditambah kelola akun, peran, rubrik, dan buka-kunci nilai |
| Admin PII | Membaca FAIR peserta yang diizinkan dan mengirim FAIP ke API PII |

Satu akun boleh punya beberapa peran dan berpindah peran lewat menu Ubah Peran. Untuk satu mahasiswa pada satu periode, Pembimbing dan Penilai harus orang yang berbeda.

**Aturan perpindahan peran.** Peran disusun bertingkat: Super Admin > Admin > Dosen > Mahasiswa. Perpindahan hanya boleh ke peran yang setingkat atau lebih rendah dari peran tertinggi akun, dan akun selalu bisa kembali ke peran tertingginya.

| Peran tertinggi akun | Boleh pindah ke |
| --- | --- |
| Super Admin / Admin | Admin, Dosen, Mahasiswa |
| Dosen | Dosen, Mahasiswa |
| Mahasiswa | Tidak bisa pindah peran |

Admin PII adalah peran terpisah di luar tingkatan ini dan hanya diberikan oleh Super Admin.

## 3. Kebutuhan fungsional

Setiap kebutuhan punya ID. Kriteria penerimaan ada di bagian 7.

### 3.1 Autentikasi dan registrasi

- **FR-AUTH-01** Registrasi calon peserta hanya terbuka di dalam periode registrasi aktif. Di luar periode itu, halaman registrasi menampilkan jadwal berikutnya.
- **FR-AUTH-02** Form registrasi, login, dan lupa password memakai captcha (Cloudflare Turnstile). Captcha juga muncul setelah 3 kali gagal login.
- **FR-AUTH-03** Akun yang belum terkonfirmasi, ditolak, atau berada di luar periode tidak bisa login, dan pesan alasannya ditampilkan dengan jelas.
- **FR-AUTH-04** Aktivasi akun dan reset password memakai email bertoken sekali pakai.
- **FR-AUTH-05** Dosen dan staf dapat login lewat SSO UI. Akun SSO dipetakan ke akun lokal berdasarkan email atau NIP.
- **FR-AUTH-06** Menu Ubah Peran tersedia untuk akun yang punya lebih dari satu peran, mengikuti aturan perpindahan peran di bagian 2. Admin dapat pindah ke peran Dosen atau Mahasiswa. Dosen dapat pindah ke peran Mahasiswa. Mahasiswa tidak dapat pindah ke peran lain. Server menolak perpindahan yang tidak sesuai aturan (HTTP 403), walaupun request dibuat manual.
- **FR-AUTH-07** Peran baru hanya bisa diberikan oleh Admin/Super Admin lewat menu Pengguna & Peran. Akun berperan Mahasiswa tidak pernah bisa menaikkan perannya sendiri. Admin tidak dapat memberi peran Admin atau Super Admin; hanya Super Admin yang bisa.
- **FR-AUTH-08** Saat akun Dosen juga berperan Mahasiswa, sistem menolak menugaskan dosen itu sebagai Pembimbing atau Penilai untuk data mahasiswanya sendiri.
- **FR-AUTH-09** *Login sebagai pengguna lain (impersonate).* Admin dan Super Admin dapat masuk sebagai pengguna berperan Mahasiswa atau Dosen untuk membantu dan memeriksa tampilan mereka:
  - tombol "Masuk sebagai" ada di daftar mahasiswa dan daftar dosen, dan membuka modal konfirmasi dengan alasan wajib;
  - tidak bisa masuk sebagai Admin, Super Admin, Admin PII, atau akun yang nonaktif;
  - selama sesi impersonate, banner merah tetap tampil di atas halaman ("Anda masuk sebagai <nama> (<peran>) — Kembali ke akun Admin");
  - impersonate tidak bisa bertingkat, dan sesi kembali otomatis ke akun Admin setelah 30 menit atau saat Admin menekan Kembali;
  - aksi yang mengikat secara akademik diblokir selama impersonate: Ajukan FAIR, Submit nilai, mengubah password/email/2FA, dan Kirim FAIP. Menyimpan draf diizinkan dan tercatat atas nama Admin sebagai pelaku;
  - mulai, selesai, dan setiap aksi tulis selama impersonate tercatat di audit log dengan dua identitas (Admin pelaku dan pengguna yang ditiru).

### 3.2 Administrasi akademik (Admin)

- **FR-ACAD-01** Admin dapat membuat periode akademik (tahun ajaran, semester Gasal/Genap, tanggal mulai dan selesai). Hanya satu periode yang boleh aktif pada satu waktu, dan Admin harus mengonfirmasi saat mengaktifkannya.
- **FR-ACAD-02** Periode yang sudah ditutup bersifat baca-saja. Hanya Super Admin yang dapat membukanya kembali, dengan alasan yang wajib diisi.
- **FR-ACAD-03** Admin dapat membuat jendela registrasi berisi: periode, jalur (RPL/Reguler), waktu buka dan tutup, kuota opsional, dan pesan. Jendela bisa diperpanjang atau ditutup lebih awal, dan perubahannya tercatat.
- **FR-ACAD-04** Import mahasiswa yang diterima dari berkas XLSX/CSV:
  - unduh template;
  - unggah berkas;
  - pratinjau baris baru, baris yang memperbarui data, dan baris galat beserta alasannya;
  - proses lewat antrean;
  - kirim email aktivasi;
  - simpan riwayat import dan berkas galat yang bisa diunduh.
- **FR-ACAD-05** Kolom wajib import: nama lengkap, email, NPM, nomor pendaftaran, jalur, tahun ajaran, dan semester diterima. Kolom opsional: NIP/NIK, nomor HP, dan ID FAIP.
- **FR-ACAD-06** Semua daftar mahasiswa punya filter yang sama: angkatan/tahun masuk, tahun ajaran dan semester diterima, jalur, status FAIR, Pembimbing, dan Penilai. Filter terakhir disimpan per pengguna. Hasil filter bisa diekspor ke XLSX/PDF.
- **FR-ACAD-07** Penugasan dosen per mahasiswa per periode: satu Pembimbing dan satu Penilai, dan bisa dilakukan massal. Sistem menolak dosen yang sama untuk kedua peran dan menolak penugasan ganda.
- **FR-ACAD-08** Mengganti dosen yang sudah memberi nilai membutuhkan konfirmasi. Nilai lamanya dipindah ke riwayat dan tidak dihapus.
- **FR-ACAD-09** Seleksi calon peserta menghasilkan status Diterima, Ditolak, atau Pindah ke Reguler. Jalur disimpan sebagai kolom tersendiri.

### 3.3 FAIR (Mahasiswa)

- **FR-FAIR-01** Mahasiswa mengisi 18 form sesuai tabel di bagian 4. Form 2–15 berbentuk daftar entri dengan aksi Tambah, Ubah, dan Hapus, ditambah indikator kelengkapan.
- **FR-FAIR-02** Semua pilihan dropdown diambil dari tabel referensi, sehingga kode yang tersimpan selalu cocok dengan rubrik.
- **FR-FAIR-03** Klaim kompetensi dipilih dengan komponen pencarian multi-pilih. Form I.2 Pendidikan kini juga punya klaim kompetensi.
- **FR-FAIR-04** Semua textarea diganti Summernote dengan toolbar terbatas. Isinya disanitasi di server (lihat SECURITY.md).
- **FR-FAIR-05** Bukti diunggah dalam format PDF/JPG/PNG dengan ukuran maksimal yang diatur Admin (default 2 MB), lalu disimpan di disk privat.
- **FR-FAIR-06** Form VII Pernyataan menyimpan persetujuan dan waktunya, mengubah status FAIR menjadi Diajukan, lalu mengunci semua entri.
- **FR-FAIR-07** Pembimbing dapat mengembalikan FAIR ke status Draf dengan catatan. Entri terbuka kembali sampai mahasiswa mengajukan ulang.
- **FR-FAIR-08** Rekapitulasi menghitung T = P × Q × R sekali per entri. Estimasi IPP/IPM/IPU memeriksa batas tiap unit (W1–W4 dan Pilihan), tidak hanya total.
- **FR-FAIR-09** Lampiran menampilkan semua bukti, dan setiap berkas dibuka lewat controller yang memeriksa izin.
- **FR-FAIR-10** Menu Nilai Saya menampilkan nilai akhir per mata kuliah setelah Admin mengonfirmasi.
- **FR-FAIR-11** Form V.3 punya isian peran (peserta atau pemateri). *Perlu persetujuan prodi.*

### 3.4 Penilaian (Dosen)

- **FR-SCORE-01** Dosen hanya melihat mahasiswa yang ditugaskan kepadanya pada periode yang dipilih. Identitas dosen selalu diambil dari sesi, tidak pernah dari URL atau form.
- **FR-SCORE-02** Halaman ringkasan menampilkan 6 mata kuliah: jumlah butir, rata-rata T, huruf mutu, dan status.
- **FR-SCORE-03** Di halaman mata kuliah, butir dikelompokkan per form, dengan nomor dan nama yang sama seperti di layar mahasiswa. Setiap butir menampilkan isian mahasiswa, bukti, klaim kompetensi, dan pilihan P, Q, R yang sudah terisi skor usulan dari rubrik.
- **FR-SCORE-04** Form II.1 dan II.2 memakai rubrik T langsung: Sangat baik 64, Baik 50–63, Sedang 35–49, Kurang di bawah 35.
- **FR-SCORE-05** Selama dosen mengisi, JavaScript menampilkan T per butir dan rata-rata mata kuliah secara langsung. Server tetap menghitung ulang semua angka.
- **FR-SCORE-06** Jika skor berbeda 2 tingkat atau lebih dari skor usulan, dosen wajib mengisi alasan singkat.
- **FR-SCORE-07** Draf tersimpan otomatis setiap 30 detik dan saat dosen berpindah halaman.
- **FR-SCORE-08** Submit hanya bisa dilakukan bila semua butir sudah dinilai dan syarat minimum setiap mata kuliah terpenuhi. Setelah submit, nilai terkunci. Buka kunci hanya oleh Admin, dengan alasan.
- **FR-SCORE-09** Penilai tidak dapat melihat skor Pembimbing, dan sebaliknya, sampai keduanya submit.
- **FR-SCORE-10** Pembimbing dan Penilai menilai daftar butir yang persis sama. Daftar ini dihasilkan dari satu tabel pemetaan mata kuliah.

### 3.5 Rekap, konfirmasi, dan laporan (Admin)

- **FR-RECAP-01** Layar rekap menampilkan, per mata kuliah: rata-rata Pembimbing, rata-rata Penilai, rata-rata gabungan, huruf mutu, selisih, dan daftar butir dengan selisih terbesar.
- **FR-RECAP-02** Selisih di atas threshold (diatur di konfigurasi, default 2 poin) memblokir konfirmasi. Admin harus memilih salah satu: minta dosen meninjau ulang, atau menetapkan nilai akhir dengan alasan wajib.
- **FR-RECAP-03** Konfirmasi menghitung ulang semua nilai di server, lalu menyimpan nilai akhir per mata kuliah beserta periode, versi rubrik, dan pengonfirmasi.
- **FR-RECAP-04** Nilai Studi Kasus dihitung dari komponennya: gabungan dokumen 1–6, V.4 Inovasi, dan nilai Praktik Keinsinyuran, dengan bobot dari konfigurasi.
- **FR-RECAP-05** Nilai Praktik Keinsinyuran dari modul Tugas Akhir/Pengujian PK ikut masuk rekap.
- **FR-REPORT-01** Laporan rekap nilai per mata kuliah, dengan filter dan ringkasan sebaran huruf mutu. Bisa diekspor ke XLSX/PDF.
- **FR-REPORT-02** Laporan nilai akhir per mahasiswa: identitas, periode, dosen, 6 mata kuliah dengan sks, dan rincian butir. Bisa dicetak ke PDF dengan tanda tangan digital Kaprodi.
- **FR-REPORT-03** Laporan nilai akhir semua mahasiswa: satu baris per mahasiswa, 6 kolom mata kuliah, dan total sks.
- **FR-REPORT-04** Laporan progres penilaian per dosen dan per status.
- **FR-REPORT-05** Laporan kalibrasi dosen: rata-rata T per mata kuliah dan rata-rata selisih dengan pasangan penilainya.
- **FR-REPORT-06** Setiap ekspor laporan tercatat di audit log.

### 3.6 Tabel, pagination, dan pencarian

- **FR-LIST-01** Setiap tabel daftar di aplikasi punya pagination dan kotak pencarian. Ini termasuk daftar mahasiswa, daftar dosen, daftar pengguna, daftar entri FAIR, penugasan, rekap, riwayat import, laporan, master data (mata kuliah, pemetaan, rubrik, referensi, huruf mutu), dan audit log.
- **FR-LIST-02** Pagination dan pencarian diproses di server. Ukuran halaman bisa dipilih 10, 25, 50, atau 100 (default 25). Tabel menampilkan "Menampilkan 1–25 dari 312 data".
- **FR-LIST-03** Pencarian tidak membedakan huruf besar/kecil, memakai input dengan jeda ketik 300 ms, dan mencari pada kolom yang ditentukan per tabel (misalnya nama, NPM, email untuk mahasiswa; nama, NIP, email untuk dosen).
- **FR-LIST-04** Kolom yang relevan bisa diurutkan. Pencarian, filter, urutan, dan halaman tersimpan di query string sehingga bisa dibagikan dan tetap sama setelah kembali dari halaman detail.
- **FR-LIST-05** Admin punya halaman **Daftar Dosen**: nama, NIP, email, unit, jumlah mahasiswa sebagai Pembimbing dan sebagai Penilai pada periode terpilih, progres penilaian, dan aksi Lihat/Masuk sebagai. Filter: periode, peran penugasan, status penilaian.
- **FR-LIST-06** Hasil pencarian dan filter yang sama dipakai saat ekspor XLSX/PDF.

### 3.7 Integrasi FAIP PII

- **FR-FAIP-01** Admin PII atau Admin mengirim data FAIP peserta ke API PII lewat HTTPS. Periode dan jenis sertifikat diambil dari data peserta, tidak dibuat tetap di kode.

## 4. Acuan 18 form

Kolom "Masuk MK" adalah pemetaan awal. Aturan finalnya disimpan di tabel `course_mappings` dan bisa diubah Admin.

| No | Form | Diisi mahasiswa | Padanan Bakuan PII | Dasar skor usulan (P / Q / R) | Masuk MK |
| --- | --- | --- | --- | --- | --- |
| 1 | I.1 Data Pribadi | Identitas, kontak, foto, alamat | — | Tidak dinilai | — |
| 2 | I.2 Pendidikan Formal | Jenjang, PT, jurusan, tahun lulus, IPK, yudisium, judul TA, ijazah, klaim kompetensi | I.2 | P: jenjang dan usia lulus / Q, R: IPK | Profesionalisme, Studi Kasus |
| 3 | I.3 Organisasi Profesi dan Lainnya | Nama, jenis (PII/keinsinyuran/non), periode, jabatan, tingkat, lingkup, aktivitas, bukti, kompetensi | I.3 | P: jumlah organisasi (anggota PII = 4) / Q: jabatan / R: tingkat | Profesionalisme, Kode Etik, K3LL, Studi Kasus |
| 4 | I.4 Tanda Penghargaan | Tahun, nama, lembaga, tingkat, uraian, bukti, kompetensi | I.4 | P: 1 per penghargaan / Q: tingkat (Muda/Madya/Utama) / R: lembaga | Profesionalisme, Kode Etik, K3LL |
| 5 | I.5 Pendidikan/Pelatihan Teknik dan Manajemen | Nama, penyelenggara, waktu, jam, tingkat, bukti, kompetensi | I.5 | P: jumlah jam / Q: peserta = 2 / R: Dasar 2, Lanjut 3 | Profesionalisme, Studi Kasus |
| 6 | I.6 Sertifikat Kompetensi | Sama dengan I.5 | I.5 | Sama dengan I.5 | Profesionalisme, Kode Etik, K3LL, Studi Kasus |
| 7 | II.1 Referensi Kode Etik | Pemberi referensi: nama, alamat, kontak, hubungan | II.1 | Rubrik T langsung | Kode Etik |
| 8 | II.2 Pengertian dan Pendapat tentang Kode Etik | Uraian (Summernote) | II.2 | Rubrik T langsung | Kode Etik |
| 9 | III Kualifikasi Profesional | Masa kerja, instansi, jabatan, proyek, pemberi tugas, lokasi, nilai proyek, nilai tanggung jawab, SDM, kesulitan, skala, uraian, bukti, kompetensi | III.1, III.3–III.5 | P: lama pengalaman / Q: jabatan / R: nilai proyek, tanggung jawab, SDM | Profesionalisme, K3LL, Studi Kasus |
| 10 | IV Pengalaman Mengajar | Periode, lembaga, mata ajaran, jabatan, SKS, uraian, bukti, kompetensi | III.2 | P: lama mengajar / Q: jabatan / R: SKS | Profesionalisme, Studi Kasus |
| 11 | V.1 Karya Tulis yang Dipublikasikan | Judul, media, tingkat media, waktu, kesulitan, uraian, bukti, kompetensi | IV.1 | P: 1 per tulisan / Q: tingkat media / R: kesulitan dan manfaat | Pemateri seminar, Studi Kasus |
| 12 | V.2 Makalah yang Disajikan | Judul, seminar, penyelenggara, tingkat (termasuk keynote), kesulitan, bukti, kompetensi | IV.2 | P / Q: tingkat (keynote = 4) / R: kesulitan | Pemateri seminar, Studi Kasus |
| 13 | V.3 Seminar/Lokakarya yang Diikuti | Nama, penyelenggara, peran (peserta/pemateri), tingkat, kesulitan, bukti, kompetensi | IV.3 | P / Q: tingkat / R: kesulitan | Pemateri seminar (hanya pemateri), Studi Kasus |
| 14 | V.4 Karya Temuan/Inovasi/Paten | Judul, uraian, waktu, tingkat publikasi, kesulitan, bukti, kompetensi | IV.4 | P / Q: tingkat publikasi / R: kesulitan | Studi Kasus |
| 15 | VI Bahasa yang Dikuasai | Bahasa, jenis (daerah/nasional/asing), kemampuan verbal, skor uji, bukti, kompetensi | V | P: jumlah bahasa / Q: jenis / R: kemampuan | Studi Kasus |
| 16 | VII Pernyataan | Centang pernyataan, tombol Ajukan | — | Tidak dinilai; mengunci FAIR | — |
| 17 | Rekapitulasi | Otomatis | — | Jumlah T per unit W1–W4 dan Pilihan, estimasi IPP/IPM/IPU | — |
| 18 | Lampiran | Otomatis | — | Daftar semua bukti | — |

**Hak akses per form:**

| Peran | Form 1–15 | Form 16 (Pernyataan) | Form 17–18 |
| --- | --- | --- | --- |
| Mahasiswa | Tambah, ubah, hapus entri miliknya selama FAIR berstatus Draf; baca-saja setelah Diajukan | Mengajukan FAIR | Baca |
| Dosen Pembimbing | Baca entri mahasiswa bimbingannya, memberi catatan revisi per entri, menilai P/Q/R setelah FAIR diajukan | Mengembalikan FAIR ke Draf dengan catatan | Baca |
| Dosen Penilai | Baca dan menilai P/Q/R setelah FAIR diajukan | Baca | Baca |
| Admin | Baca semua | Mengubah status pengajuan dengan alasan | Baca, ekspor |

## 5. Mata kuliah

| Kode | Mata kuliah | sks | Sumber butir |
| --- | --- | --- | --- |
| PROF | Profesionalisme | 2 | Dokumen panduan 1–3: CV, biografi (I.2–I.6), portofolio profesionalisme (III, IV) dengan kompetensi W.1.1 atau W.2.2 |
| ETIK | Kode Etik dan Etika Profesi Insinyur | 2 | II.1, II.2 (semua entri), entri lain dengan kompetensi W.1.2 |
| K3LL | Keselamatan, Kesehatan Kerja dan Lingkungan | 2 | Entri dengan kompetensi K3LL (W.1.3, W.1.4, P.8.3.6, P.9.1, P.9.4, P.10.2.1, P.11.x; daftar final dari prodi) |
| SEM | Pemateri pada seminar, workshop, dan diskusi | 2 | V.1, V.2, dan V.3 dengan peran pemateri |
| SK | Studi Kasus | 4 | Gabungan dokumen 1–6, V.4, dan nilai Praktik Keinsinyuran |
| PK | Praktik Keinsinyuran | 12 | Nilai dari modul Tugas Akhir/Pengujian PK |

## 6. Rumus nilai

- Nilai satu butir: T = P × Q × R, dengan P, Q, R ∈ {1, 2, 3, 4}. Rentangnya 1–64.
- Nilai mata kuliah per dosen: rata-rata T dari semua butir mata kuliah itu.
- Nilai mata kuliah akhir: rata-rata nilai Pembimbing dan Penilai. Jika selisihnya di atas threshold, nilai akhir menunggu keputusan Admin.
- Huruf mutu diambil dari tabel `grade_scales` per periode. Usulan awal adalah batas lama dikali 4: C ≤ 10,96; C+ ≤ 17,6; B− ≤ 24,96; B ≤ 31,6; B+ ≤ 38,96; A− ≤ 45,6; A ≤ 64. *Menunggu keputusan prodi.*
- Butir yang belum dinilai tampil sebagai "belum dinilai", tidak dihitung sebagai 0 atau C.

## 7. Kriteria penerimaan (ringkas)

- Mahasiswa tidak bisa pindah ke peran lain, Dosen tidak bisa pindah ke peran Admin, dan request perpindahan peran yang dibuat manual ditolak (403).
- Admin bisa masuk sebagai Mahasiswa atau Dosen, tidak bisa masuk sebagai Admin lain, dan tidak bisa Ajukan FAIR atau Submit nilai selama impersonate. Semua langkahnya tercatat di audit log.
- Setiap tabel daftar punya pagination dan pencarian di server, dan pencarian dengan payload SQLi tidak menimbulkan galat atau mengubah hasil di luar kata kunci.
- Setiap route menolak peran yang tidak berhak (HTTP 403). Dosen yang tidak ditugaskan ke seorang mahasiswa tidak bisa membuka data mahasiswa itu.
- Payload SQL injection dan XSS standar di semua field tidak mengubah query dan tidak tereksekusi saat ditampilkan.
- Satu mahasiswa yang dinilai dua dosen menghasilkan daftar butir yang identik untuk kedua dosen.
- Menyimpan nilai sebagai Penilai tidak mengubah satu pun baris milik Pembimbing.
- Setelah submit, nilai tidak bisa diubah tanpa buka-kunci yang tercatat di audit log.
- Konfirmasi gagal selama masih ada selisih di atas threshold yang belum diputuskan.
- Nilai yang dikirim dari browser selalu diabaikan. Hasil di database sama dengan perhitungan server.
- Import 100 baris dengan 5 baris galat menghasilkan 95 akun dan satu laporan galat berisi 5 baris.
- Laporan per mata kuliah dan per mahasiswa cocok dengan isi `final_grades` untuk filter yang sama.

## 8. Di luar ruang lingkup versi ini

- Modul Seminar Reguler dan Tugas Akhir Reguler, selain nilai PK yang masuk rekap.
- Aplikasi mobile.
- Konversi otomatis nilai angkatan lama ke skala baru, kecuali prodi memutuskan lain.

## 9. Keputusan terbuka (jangan ditebak di kode; buat sebagai konfigurasi)

1. Threshold selisih pada skala 1–64: tetap 2 poin, atau disetarakan (misalnya 8)?
2. Tabel huruf mutu untuk skala 1–64.
3. Bobot komponen Studi Kasus.
4. Syarat minimum per mata kuliah sebelum dosen boleh submit.
5. Apakah nilai angkatan lama dikonversi ke skala baru.
6. Penyedia captcha (Turnstile disarankan), dan apakah diperlukan opsi tanpa pihak ketiga.
7. Daftar akhir kode kompetensi untuk K3LL dan Profesionalisme.
8. Persetujuan isian peran di form V.3.
