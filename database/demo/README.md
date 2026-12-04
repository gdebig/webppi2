# Seeder data percobaan webppi2

Berkas: `seed_data_percobaan_webppi2.sql` (MySQL 8.4, semua data fiktif).

## Cara pakai
1. Pastikan `php bin/console install` sudah dijalankan (tabel + data referensi: roles, ref_options, competencies, courses, course_mappings, rubric, settings).
2. Import ke database `fair2` lewat phpMyAdmin, atau `mysql -u root -p fair2 < seed_data_percobaan_webppi2.sql`.
3. Boleh di-import ulang: akun berdomain `@demo.fair-ppi.test` dan seluruh datanya dihapus lalu dibuat ulang.

## Akun (password semua: `DemoPPI2026!`)
| Username | Peran | Catatan |
| --- | --- | --- |
| demo.admin | admin | Admin Prodi |
| demo.dosen1 | dosen | Pembimbing mhs1, mhs2, mhs3; Penilai mhs4 |
| demo.dosen2 | dosen | Penilai mhs1, mhs2, mhs5 |
| demo.dosen3 | dosen | Pembimbing mhs4, mhs5; Penilai mhs3 |
| demo.mhs1 | mahasiswa | Teknik Sipil, FAIR diajukan |
| demo.mhs2 | mahasiswa | Teknik Elektro, FAIR diajukan |
| demo.mhs3 | mahasiswa | Teknik Kimia, FAIR diajukan |
| demo.mhs4 | mahasiswa | Teknik Mesin, FAIR dikembalikan untuk revisi |
| demo.mhs5 | mahasiswa | Teknik Industri, FAIR masih draf |

## Isi
- Setiap mahasiswa mengisi semua form: I.1 profil, I.2–I.6, II.1 (3 referensi), II.2, III (2 proyek), IV, V.1–V.4, VI. VII tercatat lewat `students.fair_status/submitted_at`.
- Klaim kompetensi (`fair_competencies`) diisi sehingga setiap mata kuliah PROF, ETIK, K3LL, SEM, SK punya butir untuk dinilai.
- Penugasan dosen pada periode aktif (bila belum ada, dibuat 2026/2027 Gasal dan diaktifkan).

## Asumsi / yang tidak diisi
- Skema mengikuti migrasi 0001–0004 di `C:\wamp64\www\webppi2\database\migrations`.
- Password di-hash Argon2id (`password_hash(..., PASSWORD_ARGON2ID)`), sama dengan `Core\Security\Hasher`; `must_change_password = 0`.
- Tidak ada berkas bukti (`files`) karena butuh berkas fisik di `storage/private`.
- Belum ada nilai dosen (`item_scores`, `assessment_submissions`, `final_grades`) supaya alur penilaian bisa diuji dari awal.
- Diuji: import bersih dan import ulang di MySQL 8.4.13, semua kode dropdown cocok dengan `ref_options`, login hash terverifikasi.
