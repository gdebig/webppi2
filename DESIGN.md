# DESIGN — Web PPI FT UI (engine baru)

Versi 1.0 · 3 Desember 2026. Dokumen ini mengatur tampilan dan perilaku antarmuka. Kebutuhan ada di PRD.md, struktur kode di ARCHITECTURE.md, dan aturan keamanan di SECURITY.md. Jika dokumen ini bertentangan dengan SECURITY.md, SECURITY.md yang berlaku.

## 1. Prinsip tampilan

1. **Sederhana dan konsisten.** Pakai komponen Bootstrap 5.3.9 bawaan. Jangan membuat komponen sendiri kalau Bootstrap sudah punya.
2. **Bahasa Indonesia** untuk semua teks antarmuka, pesan validasi, dan email. Identifier kode tetap bahasa Inggris. Simpan teks di `lang/id/*.php`, jangan ditulis langsung di Blade.
3. **Nama dan nomor form sama di semua layar.** Mahasiswa, dosen, dan Admin melihat label yang sama, misalnya "I.3 Organisasi Profesi dan Lainnya" (lihat PRD.md bagian 4).
4. **Angka di layar hanya pratinjau.** JavaScript boleh menghitung untuk ditampilkan, tetapi angka yang disimpan dan dilaporkan selalu hasil hitungan server.
5. **Status selalu terlihat.** Setiap halaman yang bisa dikunci menampilkan badge status dan alasan kenapa tombol tidak aktif.

## 2. Tata letak

```
┌──────────────────────────────────────────────────────────────┐
│ Navbar: logo FT UI · nama aplikasi · periode aktif · peran ▾ │
│         · nama pengguna ▾ (Profil, Ubah Peran, Keluar)        │
├──────────────┬───────────────────────────────────────────────┤
│ Sidebar      │ Breadcrumb                                     │
│ (menu per    │ Judul halaman + badge status                   │
│  peran)      │ Alert (flash message)                          │
│              │ Konten                                         │
├──────────────┴───────────────────────────────────────────────┤
│ Footer: © Program Profesi Insinyur FT UI · versi aplikasi     │
└──────────────────────────────────────────────────────────────┘
```

- Layout utama: `resources/views/layouts/app.blade.php`. Layout tamu (login, registrasi, lupa password): `layouts/guest.blade.php`.
- Sidebar memakai `offcanvas-lg`: tampil tetap di layar lebar, menjadi offcanvas di ponsel.
- Lebar konten maksimal `container-xxl`. Form panjang memakai `col-lg-8`.
- Navbar menampilkan periode aktif, misalnya "TA 2026/2027 Gasal". Jika tidak ada periode aktif, tampilkan badge kuning "Belum ada periode aktif" (khusus Admin).
- Menu Ubah Peran hanya muncul jika pengguna punya lebih dari satu peran, dan hanya menampilkan peran yang boleh dituju (Admin → Dosen/Mahasiswa, Dosen → Mahasiswa; Mahasiswa tidak punya menu ini). Peran aktif ditampilkan sebagai badge di navbar. Setelah pindah, pengguna diarahkan ke dashboard peran itu.
- Saat Admin masuk sebagai pengguna lain, banner merah `alert-danger` tetap di atas navbar: "Anda masuk sebagai <nama> (<peran>) sejak <jam>. [Kembali ke akun Admin]". Tombol yang diblokir selama impersonate tampil nonaktif dengan tooltip "Tidak tersedia saat masuk sebagai pengguna lain".

## 3. Tema dan gaya

- Warna utama mengikuti identitas UI: `--bs-primary: #1A3E72` (biru tua). Warna sekunder `#F2B705` (kuning) hanya untuk aksen. Atur lewat variabel Sass di `resources/scss/app.scss`, bukan CSS inline.
- Mode gelap tidak diwajibkan di versi ini.
- Font: system font stack Bootstrap. Tidak memuat font dari CDN (CSP hanya mengizinkan `'self'`).
- Ikon: Bootstrap Icons, dibundel lewat Vite.
- Angka nilai memakai `font-variant-numeric: tabular-nums` dan rata kanan di tabel.
- Format angka Indonesia: koma untuk desimal, dua digit (contoh 38,50). Tanggal: `3 Des 2026`, waktu `14.30 WIB`.

### Badge status

| Status | Teks | Kelas |
| --- | --- | --- |
| FAIR draft | Draf | `text-bg-secondary` |
| FAIR submitted | Diajukan | `text-bg-primary` |
| FAIR dikembalikan | Perlu revisi | `text-bg-warning` |
| Assessment draft | Sedang dinilai | `text-bg-info` |
| Assessment submitted | Terkunci | `text-bg-success` |
| Assessment reopened | Dibuka kembali | `text-bg-warning` |
| Selisih di atas threshold | Perlu keputusan | `text-bg-danger` |
| Final grade confirmed | Terkonfirmasi | `text-bg-success` |
| Periode closed | Ditutup | `text-bg-dark` |

Badge dibuat sebagai komponen Blade `<x-status-badge :status="$status" />` yang membaca enum, supaya teks dan warna tidak tersebar.

## 4. Menu dan halaman per peran

### 4.1 Tamu

| Halaman | Isi |
| --- | --- |
| Login | Username/email, password, Turnstile, tautan Lupa Password, tombol "Masuk dengan SSO UI" |
| Registrasi | Hanya saat jendela registrasi terbuka. Di luar jendela, tampilkan jadwal berikutnya. Field: nama, email, NPM/nomor pendaftaran, jalur, password, konfirmasi password, Turnstile |
| Lupa password / Reset | Email + Turnstile; halaman reset dengan token |
| Aktivasi | Atur password dari tautan email import |

Pesan login gagal selalu "Username atau password salah." Alasan status akun (belum dikonfirmasi, ditolak, di luar periode) baru ditampilkan setelah kredensial benar.

### 4.2 Mahasiswa

Sidebar: Dashboard · FAIR (I.1 sampai VII, dikelompokkan per bagian) · Rekapitulasi · Lampiran · Nilai Saya.

- **Dashboard:** status FAIR, progres kelengkapan per form (progress bar), nama Pembimbing dan Penilai, catatan revisi terbaru, dan tenggat periode.
- **Form daftar entri (2–15):** tabel entri + tombol Tambah. Setiap baris punya aksi Ubah dan Hapus (hapus lewat modal konfirmasi dan form DELETE). Di atas tabel ada panduan singkat form itu dan indikator "n entri, n bukti".
- **Form entri:** satu halaman form, bukan modal, karena form panjang dan memakai Summernote. Field dropdown dari `ref_options`, klaim kompetensi dengan Tom Select, unggah bukti, lalu tombol Simpan dan Batal.
- **VII Pernyataan:** teks pernyataan, checkbox wajib, ringkasan kelengkapan, dan tombol Ajukan. Tombol nonaktif sampai checkbox dicentang dan form wajib lengkap. Ajukan membuka modal konfirmasi: "Setelah diajukan, FAIR tidak bisa diubah kecuali dikembalikan Pembimbing."
- **Rekapitulasi:** tabel T per unit W1–W4 dan Pilihan, plus estimasi IPP/IPM/IPU. Diberi keterangan "Estimasi dari skor mandiri, bukan nilai resmi."
- **Lampiran:** daftar semua bukti per form, tiap tautan lewat `FileController`.
- **Nilai Saya:** kosong dengan pesan "Nilai belum dikonfirmasi" sampai Admin mengonfirmasi. Setelah itu tabel 6 mata kuliah: kode, nama, sks, nilai, huruf mutu.

Setelah FAIR diajukan, semua form tampil baca-saja dengan banner info di atas halaman. Entri yang diberi catatan revisi oleh Pembimbing ditandai ikon dan teks catatan.

### 4.3 Dosen

Sidebar: Dashboard · Mahasiswa Saya · (per mahasiswa) Ringkasan Penilaian.

- **Dashboard:** jumlah mahasiswa per peran (Pembimbing/Penilai), progres penilaian, dan daftar yang belum disubmit.
- **Mahasiswa Saya:** DataTables dengan filter bar standar (bagian 5.3), kolom: nama, NPM, angkatan, jalur, peran saya, status FAIR, status penilaian, aksi Nilai.
- **Profil FAIR mahasiswa:** tab per bagian (I–VII), baca-saja. Pembimbing melihat tombol "Beri catatan" per entri dan "Kembalikan ke Draf" (modal dengan catatan wajib).
- **Ringkasan penilaian:** 6 kartu mata kuliah, masing-masing berisi jumlah butir, butir yang sudah dinilai, rata-rata T (pratinjau), huruf mutu (pratinjau), dan status. Tombol Submit di bawah, aktif hanya jika semua syarat terpenuhi. Jika belum, tampilkan daftar yang kurang.
- **Layar penilaian mata kuliah:** lihat bagian 6.

Dosen tidak pernah melihat skor dosen pasangannya sebelum keduanya submit. Tidak ada kolom, tooltip, atau atribut `data-*` yang membawa skor itu ke browser.

### 4.4 Admin dan Super Admin

Sidebar:
- **Akademik:** Periode · Jendela Registrasi · Import Mahasiswa · Seleksi Calon
- **Mahasiswa dan Dosen:** Daftar Mahasiswa · Daftar Dosen · Penugasan Dosen
- **Penilaian:** Rekap & Konfirmasi · Buka Kunci
- **Laporan:** Per Mata Kuliah · Per Mahasiswa · Semua Mahasiswa · Progres · Kalibrasi Dosen
- **Master:** Mata Kuliah · Pemetaan MK · Rubrik · Referensi Dropdown · Huruf Mutu
- **Sistem:** Pengguna & Peran · Pengaturan · Audit Log

Super Admin melihat menu yang sama, ditambah aksi buka kembali periode dan nilai akhir.

- **Daftar Mahasiswa** dan **Daftar Dosen** memakai `<x-data-table>` dengan pencarian dan pagination. Kolom aksi: Lihat, Ubah, dan "Masuk sebagai" (ikon `bi-person-badge`, membuka modal dengan alasan wajib). Daftar Dosen menampilkan nama, NIP, email, unit, jumlah bimbingan, jumlah dinilai, dan progres.
- **Pengguna & Peran:** checkbox peran per akun. Admin hanya bisa memberi peran Dosen dan Mahasiswa; pilihan Admin/Super Admin/Admin PII hanya tampil untuk Super Admin.

### 4.5 Admin PII

Sidebar: Daftar Peserta · Kirim FAIP. Tombol Kirim FAIP membuka modal ringkasan data yang akan dikirim dan meminta konfirmasi. Jika integrasi dimatikan di pengaturan, tombol nonaktif dengan keterangan.

## 5. Komponen bersama

Buat sebagai komponen Blade di `resources/views/components/`.

### 5.1 Form

- `<x-form.input>`, `<x-form.select>`, `<x-form.textarea-rich>`, `<x-form.file>`, `<x-form.competencies>`.
- Label di atas field. Field wajib diberi tanda `*` dan `aria-required="true"`.
- Galat validasi server ditampilkan dengan `is-invalid` + `invalid-feedback` di bawah field, dan ringkasan galat di atas form (`alert-danger` dengan daftar tautan ke field).
- Validasi browser hanya untuk kenyamanan. Validasi yang berlaku ada di FormRequest.
- Tombol utama di kanan bawah: Simpan (`btn-primary`), Batal (`btn-outline-secondary`). Tombol berbahaya memakai `btn-danger` dan selalu lewat modal konfirmasi.
- Setelah simpan, redirect kembali dengan flash message ("Data tersimpan.") sesuai pola Post/Redirect/Get.

### 5.2 Summernote

- Dimuat hanya di halaman yang memakai `<x-form.textarea-rich>`, lewat entri Vite `summernote-init.js`.
- Toolbar:

```js
toolbar: [
  ['style', ['bold', 'italic', 'underline', 'clear']],
  ['para', ['ul', 'ol']],
  ['insert', ['link', 'table']],
  ['view', ['undo', 'redo']]
]
```

- Tidak ada tombol gambar, video, kode, warna, atau font. Tempel (paste) dibersihkan ke teks berformat sederhana lewat callback `onPaste`.
- Penghitung karakter teks polos tampil di bawah editor ("1.240 / 5.000"). Saat melewati batas, penghitung merah dan tombol Simpan nonaktif. Server tetap memeriksa batas yang sama.
- Isi lama dimuat ke editor dari kolom `*_html` yang sudah disanitasi, lewat `@json()` atau isi `<textarea>` yang di-escape. Jangan pernah menyisipkan HTML ke skrip inline.
- Tampilan baca-saja menampilkan `*_html` dengan `{!! !!}` dan komentar `{{-- SANITIZED: <kolom> --}}`, sesuai SECURITY.md bagian 5.

### 5.3 Filter bar mahasiswa

Satu komponen `<x-student-filter>` dipakai di semua daftar mahasiswa (Admin dan Dosen).

| Filter | Jenis |
| --- | --- |
| Angkatan/tahun masuk | select |
| Tahun ajaran diterima | select |
| Semester diterima | select (Gasal/Genap) |
| Jalur | select (RPL/Reguler) |
| Status FAIR | select |
| Pembimbing | Tom Select (khusus Admin) |
| Penilai | Tom Select (khusus Admin) |
| Cari | teks (nama/NPM) |

- Filter dikirim sebagai query string GET dan divalidasi dengan allowlist di FormRequest.
- Filter terakhir disimpan per pengguna di server, di kolom JSON `users.preferences`, bukan di localStorage.
- Tombol Reset dan Ekspor (XLSX/PDF) di kanan filter bar. Ekspor memakai filter yang sama.

### 5.4 Tabel data

- **Semua tabel daftar** memakai komponen `<x-data-table>` (DataTables Bootstrap 5, server-side processing) dengan pagination dan kotak pencarian, tanpa pengecualian untuk tabel kecil.
- Susunan: kotak Cari di kiri atas, pilihan "Tampilkan 10/25/50/100" di kanan atas, tabel, lalu keterangan "Menampilkan 1–25 dari 312 data" dan navigasi halaman di bawah.
- Pencarian dengan jeda ketik 300 ms. Status pencarian, filter, urutan, dan halaman disimpan di query string.
- Tabel kosong menampilkan "Tidak ada data" atau "Tidak ada hasil untuk '<kata kunci>'" beserta tombol Reset.
- Kolom sort hanya yang ada di allowlist server.
- Bahasa DataTables diatur ke Indonesia lewat berkas lokal, bukan CDN.

### 5.5 Kartu butir (layar penilaian)

```
┌───────────────────────────────────────────────────────────────┐
│ I.3 #2 · Ketua · Persatuan Insinyur Indonesia · Nasional       │
│ Kompetensi: W.1.2.1, W.2.2.3     Bukti: [sertifikat.pdf]       │
│ ▸ Lihat uraian (collapse)                                      │
├───────────────────────────────────────────────────────────────┤
│ P [ 4 ▾ ] (usulan 4)   Q [ 3 ▾ ] (usulan 3)   R [ 2 ▾ ] (usulan 3)│
│ T = 24                              ⚠ Berbeda dari usulan      │
│ Alasan: [__________________________________] (wajib jika ≥2)   │
└───────────────────────────────────────────────────────────────┘
```

- Setiap pilihan P/Q/R adalah `<select>` 1–4 dengan label rubrik, misalnya "3 — Ketua/Wakil".
- Teks kecil "(usulan n)" di samping setiap select. Usulan berasal dari `ScoringService::suggest()` yang dirender server.
- Untuk II.1 dan II.2, kartu menampilkan satu pilihan tingkat (Sangat baik / Baik / Sedang / Kurang) dan input T sesuai rentang rubrik T langsung.

### 5.6 Modal konfirmasi

Satu komponen `<x-confirm-modal>` untuk semua aksi berbahaya: hapus entri, ajukan FAIR, submit nilai, buka kunci, konfirmasi nilai akhir, aktifkan periode, kirim FAIP. Modal menyebut objeknya secara jelas ("Hapus entri I.3 #2 Persatuan Insinyur Indonesia?"). Aksi yang membutuhkan alasan menampilkan textarea alasan wajib di dalam modal.

## 6. Layar penilaian dan `scoring.js`

URL: `/dosen/students/{student}/courses/{course}`. Server menentukan assignment dari sesi.

### 6.1 Susunan

1. Header: nama mahasiswa, NPM, mata kuliah (kode, nama, sks), peran saya, badge status.
2. Ringkasan langsung (sticky di atas): butir dinilai `n/m`, rata-rata T (pratinjau), huruf mutu (pratinjau), dan status autosave ("Tersimpan 14.32").
3. Butir dikelompokkan per form dengan heading form (accordion). Urutan form mengikuti nomor 1–15.
4. Tombol bawah: Simpan Draf, Kembali ke Ringkasan. Submit hanya ada di halaman Ringkasan Penilaian, karena submit berlaku untuk seluruh assignment.

### 6.2 Perilaku `scoring.js`

| Kejadian | Perilaku |
| --- | --- |
| Halaman dimuat | Baca nilai awal dari `<select>` yang sudah dirender server (draft tersimpan, atau usulan bila belum ada). Hitung T dan ringkasan |
| P, Q, atau R berubah | Hitung T = P × Q × R untuk kartu itu, perbarui rata-rata dan huruf mutu pratinjau. Tandai kartu "belum tersimpan" |
| Selisih ≥ 2 tingkat dari usulan di salah satu faktor | Tampilkan ikon peringatan dan jadikan field Alasan wajib (`required`) |
| Setiap 30 detik bila ada perubahan, dan saat `visibilitychange`/`beforeunload` | Kirim autosave: `fetch` POST JSON ke route draft dengan header `X-CSRF-TOKEN`. Isi payload hanya `{entry_type, entry_id, p, q, r, reason}` per butir yang berubah. **Tidak pernah mengirim T, rata-rata, atau huruf mutu** |
| Respons autosave sukses | Server mengembalikan T yang dihitungnya per butir. Tampilkan T dari server dan status "Tersimpan HH.MM" |
| Respons 422 | Tandai kartu yang galat dengan pesan dari server |
| Respons 419 (sesi kedaluwarsa) | Tampilkan alert "Sesi berakhir, muat ulang halaman. Perubahan terakhir belum tersimpan." |
| Respons 403/409 (terkunci) | Ubah halaman ke mode terkunci |
| Mode terkunci (submitted) | Semua select dan alasan `disabled`, autosave mati, banner "Nilai sudah disubmit pada ... Hubungi Admin untuk membuka kunci." |

- Tabel huruf mutu untuk pratinjau dikirim server lewat `@json($gradeScale)` ke atribut `data-grade-scale`. Jangan ditulis tetap di JavaScript.
- Butir yang belum dinilai tidak dihitung sebagai 0. Rata-rata pratinjau hanya dari butir yang sudah ada nilainya, dan ringkasan menulis "n butir belum dinilai".
- `scoring.js` adalah modul ES tanpa jQuery, tanpa variabel global, dan tanpa skrip inline (CSP).

## 7. Layar Admin utama

### 7.1 Import mahasiswa

Langkah 1 Unduh template → Langkah 2 Unggah → Langkah 3 Pratinjau → Langkah 4 Proses.

- Template XLSX berisi header kolom wajib dan opsional sesuai PRD FR-ACAD-05, satu baris contoh, dan sheet "Petunjuk".
- Pratinjau memakai tiga tab dengan jumlah di judul: Baru (n), Diperbarui (n), Galat (n). Baris galat menampilkan nomor baris di berkas dan alasannya.
- Tombol Proses nonaktif bila semua baris galat. Saat diproses, tampilkan progress yang diperbarui berkala (polling halaman status, bukan websocket).
- Riwayat import: tanggal, pengunggah, total, sukses, galat, tombol unduh laporan galat.

### 7.2 Penugasan dosen

- Tabel mahasiswa dengan filter bar, checkbox per baris, dan kolom Pembimbing serta Penilai saat ini.
- Aksi massal: pilih Pembimbing dan/atau Penilai lewat Tom Select, lalu Terapkan. Validasi server menolak dosen yang sama untuk dua peran dan menampilkan baris yang ditolak.
- Mengganti dosen yang sudah memberi nilai membuka modal konfirmasi dengan keterangan bahwa nilai lama dipindah ke riwayat.

### 7.3 Rekap dan konfirmasi

Per mahasiswa, satu tabel:

| Kode | Mata kuliah | sks | Pembimbing | Penilai | Selisih | Gabungan | Huruf | Status | Aksi |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |

- Baris dengan selisih di atas threshold diberi kelas `table-danger` dan badge "Perlu keputusan". Aksi: "Minta tinjau ulang" atau "Tetapkan nilai" (modal dengan input nilai dan alasan wajib).
- Baris bisa dibuka untuk melihat 5 butir dengan selisih T terbesar, berdampingan untuk kedua dosen.
- Tombol "Konfirmasi Nilai Akhir" di bawah tabel, nonaktif sampai tidak ada baris "Perlu keputusan", dengan keterangan alasannya.
- Threshold yang dipakai ditampilkan di atas tabel ("Threshold selisih: 2 poin, dari Pengaturan").

### 7.4 Pengaturan

Satu halaman berkelompok (Penilaian, Unggahan, Studi Kasus, Integrasi). Setiap pengaturan punya label, nilai saat ini, keterangan, dan tanggal terakhir diubah. Perubahan tercatat di audit log. Nilai yang masih "keputusan terbuka" di PRD bagian 9 diberi badge "Menunggu keputusan prodi".

## 8. Laporan

- Halaman laporan memakai filter bar yang sama, tabel pratinjau di layar, lalu tombol Ekspor XLSX dan Ekspor PDF.
- **Per mata kuliah:** tabel mahasiswa × nilai dan huruf, plus ringkasan sebaran huruf mutu (tabel jumlah per huruf; grafik batang opsional dengan Chart.js yang dibundel lokal).
- **Per mahasiswa (PDF):** kop FT UI, identitas mahasiswa, periode, nama Pembimbing dan Penilai, tabel 6 mata kuliah (kode, nama, sks, nilai, huruf), total sks, lampiran rincian butir, tempat tanda tangan Kaprodi, dan tanggal cetak. Ukuran A4 potret.
- **Semua mahasiswa:** satu baris per mahasiswa, kolom PROF, ETIK, K3LL, SEM, SK, PK, total sks. A4 lanskap.
- Footer PDF: "Dicetak dari Web PPI FT UI oleh <nama> pada <tanggal>" dan nomor halaman.

## 9. Aksesibilitas dan responsif

- Target WCAG 2.2 AA: kontras teks minimal 4,5:1, semua kontrol bisa dioperasikan dengan keyboard, fokus terlihat.
- Setiap input punya `<label for>`. Status autosave memakai `aria-live="polite"`.
- Ikon peringatan selalu disertai teks, tidak hanya warna.
- Responsif sampai lebar 360 px. Tabel lebar memakai `table-responsive`. Kartu butir menumpuk P, Q, R secara vertikal di ponsel.

## 10. Teks baku

| Situasi | Teks |
| --- | --- |
| Login gagal | Username atau password salah. |
| Akun belum dikonfirmasi | Akun Anda belum dikonfirmasi oleh Admin. |
| Di luar periode registrasi | Registrasi belum dibuka. Registrasi berikutnya: <tanggal>. |
| Simpan berhasil | Data tersimpan. |
| FAIR diajukan | FAIR berhasil diajukan. Data tidak dapat diubah kecuali dikembalikan Pembimbing. |
| Nilai disubmit | Penilaian berhasil disubmit dan dikunci. |
| Akses ditolak (403) | Anda tidak memiliki akses ke halaman ini. |
| Sesi berakhir (419) | Sesi Anda berakhir. Muat ulang halaman lalu coba lagi. |
| Galat server (500) | Terjadi kesalahan. Silakan coba lagi atau hubungi Admin. (tanpa detail teknis) |

Halaman galat 403, 404, 419, 429, 500, dan 503 dibuat khusus di `resources/views/errors/` dengan tata letak tamu.
