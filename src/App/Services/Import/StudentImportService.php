<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\Role;
use App\Jobs\ImportStudentsJob;
use App\Repositories\AcademicPeriodRepository;
use App\Repositories\StudentImportRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Database\Connection;
use Core\Http\UploadedFile;
use Core\Mail\MailerInterface;
use Core\Queue\JobRepository;
use Core\Security\Hasher;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;
use Core\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class StudentImportService
{
    public const REQUIRED_HEADERS = [
        'nama_lengkap',
        'email',
        'npm',
        'nomor_pendaftaran',
        'jalur',
        'tahun_ajaran',
        'semester_diterima',
    ];

    public const OPTIONAL_HEADERS = [
        'nip_nik',
        'nomor_hp',
        'id_faip',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly StudentImportRepository $imports,
        private readonly UserRepository $users,
        private readonly StudentRepository $students,
        private readonly AcademicPeriodRepository $periods,
        private readonly PrivateStorage $storage,
        private readonly JobRepository $jobs,
        private readonly Hasher $hasher,
        private readonly MailerInterface $mailer,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
        private readonly string $appUrl,
    ) {
    }

    /**
     * Menghasilkan template XLSX dengan baris contoh dan sheet Petunjuk (DESIGN.md 7.1).
     */
    public function generateTemplateXlsx(): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Mahasiswa');

        $headers = array_merge(self::REQUIRED_HEADERS, self::OPTIONAL_HEADERS);
        $col = 1;
        foreach ($headers as $h) {
            $sheet->setCellValue([$col++, 1], $h);
        }

        $example = [
            'Budi Santoso',
            'budi.santoso@ui.ac.id',
            '2606123456',
            'REG-2026-001',
            'RPL',
            '2026/2027',
            'Gasal',
            '3171010101900001',
            '081234567890',
            'FAIP-0001',
        ];
        $col = 1;
        foreach ($example as $v) {
            $sheet->setCellValue([$col++, 2], $v);
        }

        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Petunjuk');
        $guide->setCellValue('A1', 'Kolom Wajib');
        $guide->setCellValue('B1', 'Keterangan');
        $notes = [
            ['nama_lengkap', 'Nama lengkap mahasiswa (wajib)'],
            ['email', 'Email aktif dan valid (wajib, unik)'],
            ['npm', 'Nomor Pokok Mahasiswa (wajib, unik)'],
            ['nomor_pendaftaran', 'Nomor pendaftaran calon peserta (wajib)'],
            ['jalur', 'RPL atau Reguler (wajib)'],
            ['tahun_ajaran', 'Format YYYY/YYYY yang sudah terdaftar di Periode Akademik, mis. 2026/2027 (wajib)'],
            ['semester_diterima', 'Gasal atau Genap (wajib)'],
            ['nip_nik', 'NIP atau NIK (opsional)'],
            ['nomor_hp', 'Nomor telepon seluler (opsional)'],
            ['id_faip', 'ID FAIP PII bila sudah ada (opsional)'],
        ];
        $r = 2;
        foreach ($notes as [$k, $v]) {
            $guide->setCellValue('A' . $r, $k);
            $guide->setCellValue('B' . $r, $v);
            $r++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $bytes = ob_get_clean();

        return is_string($bytes) ? $bytes : '';
    }

    /**
     * Langkah 2–3: Unggah berkas & buat pratinjau tanpa menulis ke tabel users/students (FR-ACAD-04).
     */
    public function preview(UploadedFile $file, int $importedBy, string $ip = '127.0.0.1', string $ua = ''): int
    {
        $stored = $this->storage->storeImport($file, 5120);
        $fullPath = $this->storage->resolveSafePath($stored['stored_path']);
        if ($fullPath === null) {
            throw new \RuntimeException('Berkas import tidak dapat dibaca.');
        }

        $rows = $this->parseSpreadsheetOrCsv($fullPath, $stored['original_name']);
        $importId = $this->imports->createImport([
            'stored_path' => $stored['stored_path'],
            'original_name' => $stored['original_name'],
            'imported_by' => $importedBy,
            'total_rows' => count($rows),
            'status' => 'preview',
        ]);

        $newCount = 0;
        $updateCount = 0;
        $errorCount = 0;
        $seenEmails = [];
        $seenNpms = [];

        foreach ($rows as $index => $raw) {
            $rowNumber = $index + 2; // baris 1 header
            $errors = [];

            $name = trim((string) ($raw['nama_lengkap'] ?? ''));
            $email = strtolower(trim((string) ($raw['email'] ?? '')));
            $npm = trim((string) ($raw['npm'] ?? ''));
            $regNo = trim((string) ($raw['nomor_pendaftaran'] ?? ''));
            $jalur = strtolower(trim((string) ($raw['jalur'] ?? '')));
            $tahun = trim((string) ($raw['tahun_ajaran'] ?? ''));
            $semester = strtolower(trim((string) ($raw['semester_diterima'] ?? '')));

            if ($name === '') {
                $errors[] = 'Nama lengkap wajib diisi.';
            }
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Format email tidak valid.';
            } elseif (isset($seenEmails[$email])) {
                $errors[] = 'Email duplikat di dalam berkas (baris ' . $seenEmails[$email] . ').';
            }
            if ($npm === '') {
                $errors[] = 'NPM wajib diisi.';
            } elseif (isset($seenNpms[$npm])) {
                $errors[] = 'NPM duplikat di dalam berkas (baris ' . $seenNpms[$npm] . ').';
            }
            if ($regNo === '') {
                $errors[] = 'Nomor pendaftaran wajib diisi.';
            }
            if (!in_array($jalur, ['rpl', 'reguler'], true)) {
                $errors[] = 'Jalur harus RPL atau Reguler.';
            }
            if (!in_array($semester, ['gasal', 'genap'], true)) {
                $errors[] = 'Semester diterima harus Gasal atau Genap.';
            }

            $period = ($tahun !== '' && in_array($semester, ['gasal', 'genap'], true))
                ? $this->periods->findByYearAndSemester($tahun, $semester)
                : null;
            if ($period === null) {
                $errors[] = 'Periode akademik (' . $tahun . ' ' . $semester . ') belum terdaftar.';
            }

            if ($email !== '') {
                $seenEmails[$email] = $rowNumber;
            }
            if ($npm !== '') {
                $seenNpms[$npm] = $rowNumber;
            }

            $existingByEmail = $email !== '' ? $this->users->findByUsernameOrEmail($email) : null;
            $existingByNpm = $npm !== '' ? $this->users->findByNpm($npm) : null;

            if ($existingByEmail !== null && $existingByNpm !== null && (int) $existingByEmail['id'] !== (int) $existingByNpm['id']) {
                $errors[] = 'Email dan NPM merujuk ke dua akun berbeda.';
            }

            $payload = [
                'nama_lengkap' => $name,
                'email' => $email,
                'npm' => $npm,
                'nomor_pendaftaran' => $regNo,
                'jalur' => $jalur,
                'tahun_ajaran' => $tahun,
                'semester_diterima' => $semester,
                'period_id' => $period !== null ? (int) $period['id'] : null,
                'nip_nik' => trim((string) ($raw['nip_nik'] ?? '')),
                'nomor_hp' => trim((string) ($raw['nomor_hp'] ?? '')),
                'id_faip' => trim((string) ($raw['id_faip'] ?? '')),
            ];

            if ($errors !== []) {
                $errorCount++;
                $this->imports->addRow($importId, $rowNumber, 'error', $payload, $errors);
            } elseif ($existingByEmail !== null || $existingByNpm !== null) {
                $updateCount++;
                $this->imports->addRow($importId, $rowNumber, 'update', $payload);
            } else {
                $newCount++;
                $this->imports->addRow($importId, $rowNumber, 'new', $payload);
            }
        }

        $this->imports->updateImport($importId, [
            'new_rows' => $newCount,
            'updated_rows' => $updateCount,
            'failed_rows' => $errorCount,
        ]);

        $this->audit->log('student_import.previewed', 'student_imports', $importId, null, [
            'total' => count($rows),
            'new' => $newCount,
            'update' => $updateCount,
            'error' => $errorCount,
        ], $ip, $ua);

        return $importId;
    }

    /**
     * Langkah 4: Antrekan commit import ke tabel `jobs`.
     */
    public function enqueueCommit(int $importId, string $ip = '127.0.0.1', string $ua = ''): void
    {
        $import = $this->imports->findImport($importId);
        if ($import === null) {
            throw new \RuntimeException('Data import tidak ditemukan.');
        }

        $this->imports->updateImport($importId, ['status' => 'queued']);
        $this->jobs->push(ImportStudentsJob::class, ['import_id' => $importId]);
        $this->audit->log('student_import.queued', 'student_imports', $importId, null, null, $ip, $ua);
    }

    /**
     * Eksekusi batch per 50 baris dalam transaksi (dipanggil oleh ImportStudentsJob atau langsung di uji).
     *
     * @return array{succeeded: int, failed: int, error_report_path: ?string}
     */
    public function processCommit(int $importId): array
    {
        $import = $this->imports->findImport($importId);
        if ($import === null) {
            throw new \RuntimeException('Data import tidak ditemukan.');
        }

        $this->imports->updateImport($importId, ['status' => 'processing']);

        $validRows = array_merge(
            $this->imports->rowsByImport($importId, 'new'),
            $this->imports->rowsByImport($importId, 'update')
        );
        $errorRows = $this->imports->rowsByImport($importId, 'error');

        $succeeded = 0;
        $failed = count($errorRows);
        $runtimeErrors = [];

        foreach (array_chunk($validRows, 50) as $batch) {
            $this->db->transaction(function () use ($batch, &$succeeded, &$failed, &$runtimeErrors): void {
                foreach ($batch as $row) {
                    $payload = is_array($row['payload'] ?? null) ? $row['payload'] : [];
                    try {
                        $this->upsertImportedStudent($payload);
                        $this->imports->markRowProcessed((int) $row['id']);
                        $succeeded++;
                    } catch (\Throwable $e) {
                        $failed++;
                        $runtimeErrors[] = [
                            'line_number' => $row['line_number'],
                            'payload' => $payload,
                            'errors' => [$e->getMessage()],
                        ];
                    }
                }
            });
        }

        $errorReportPath = null;
        $allErrors = array_merge($errorRows, $runtimeErrors);
        if ($allErrors !== []) {
            $csvLines = ['baris,nama_lengkap,email,npm,alasan_galat'];
            foreach ($allErrors as $er) {
                $p = is_array($er['payload'] ?? null) ? $er['payload'] : [];
                $errs = is_array($er['errors'] ?? null) ? implode('; ', $er['errors']) : '';
                $csvLines[] = sprintf(
                    '%d,"%s","%s","%s","%s"',
                    (int) ($er['line_number'] ?? 0),
                    str_replace('"', '""', (string) ($p['nama_lengkap'] ?? '')),
                    str_replace('"', '""', (string) ($p['email'] ?? '')),
                    str_replace('"', '""', (string) ($p['npm'] ?? '')),
                    str_replace('"', '""', $errs)
                );
            }
            $errorReportPath = $this->storage->putRaw('imports/errors', implode("\n", $csvLines));
        }

        $this->imports->updateImport($importId, [
            'succeeded_rows' => $succeeded,
            'failed_rows' => $failed,
            'error_report_path' => $errorReportPath,
            'status' => 'completed',
        ]);

        return [
            'succeeded' => $succeeded,
            'failed' => $failed,
            'error_report_path' => $errorReportPath,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function upsertImportedStudent(array $payload): void
    {
        $email = strtolower((string) $payload['email']);
        $npm = (string) $payload['npm'];
        $name = (string) $payload['nama_lengkap'];
        $periodId = (int) $payload['period_id'];
        $cohortYear = (int) substr((string) $payload['tahun_ajaran'], 0, 4);

        $existing = $this->users->findByUsernameOrEmail($email) ?? $this->users->findByNpm($npm);
        if ($existing !== null) {
            $userId = (int) $existing['id'];
            $this->users->update($userId, [
                'name' => $name,
                'npm' => $npm,
                'registration_number' => (string) $payload['nomor_pendaftaran'],
                'phone' => ($payload['nomor_hp'] ?? '') !== '' ? (string) $payload['nomor_hp'] : $existing['phone'],
                'status' => 'active',
            ]);
            $this->users->attachRole($userId, Role::Mahasiswa->value);

            $student = $this->students->findByUserId($userId);
            if ($student === null) {
                $this->students->create([
                    'user_id' => $userId,
                    'cohort_year' => $cohortYear > 2000 ? $cohortYear : (int) $this->clock->now()->format('Y'),
                    'track' => (string) $payload['jalur'],
                    'admitted_period_id' => $periodId,
                    'fair_status' => 'draft',
                    'faip_id' => ($payload['id_faip'] ?? '') !== '' ? (string) $payload['id_faip'] : null,
                ]);
            } else {
                $this->students->update((int) $student['id'], [
                    'track' => (string) $payload['jalur'],
                    'admitted_period_id' => $periodId,
                    'faip_id' => ($payload['id_faip'] ?? '') !== '' ? (string) $payload['id_faip'] : $student['faip_id'],
                ]);
            }

            return;
        }

        // Akun baru: buat password acak sementara & kirim tautan aktivasi agar mahasiswa membuat password sendiri
        $tempHash = $this->hasher->hash(Str::randomPassword(24));
        $userId = $this->users->create([
            'name' => $name,
            'email' => $email,
            'username' => $npm,
            'password' => $tempHash,
            'must_change_password' => 1,
            'npm' => $npm,
            'nip' => ($payload['nip_nik'] ?? '') !== '' ? (string) $payload['nip_nik'] : null,
            'registration_number' => (string) $payload['nomor_pendaftaran'],
            'phone' => ($payload['nomor_hp'] ?? '') !== '' ? (string) $payload['nomor_hp'] : null,
            'status' => 'active',
        ]);
        $this->users->attachRole($userId, Role::Mahasiswa->value);

        $this->students->create([
            'user_id' => $userId,
            'cohort_year' => $cohortYear > 2000 ? $cohortYear : (int) $this->clock->now()->format('Y'),
            'track' => (string) $payload['jalur'],
            'admitted_period_id' => $periodId,
            'fair_status' => 'draft',
            'faip_id' => ($payload['id_faip'] ?? '') !== '' ? (string) $payload['id_faip'] : null,
        ]);

        $token = Str::randomHex(32);
        $this->users->createToken($userId, 'activation', $token, 1440); // 24 jam untuk email import
        $link = rtrim($this->appUrl, '/') . '/activate?token=' . urlencode($token);
        $this->mailer->send(
            $email,
            $name,
            'Aktivasi Akun Mahasiswa FAIR2 PPI FT UI',
            '<p>Selamat datang ' . e($name) . ',</p><p>Akun mahasiswa PPI FT UI Anda telah dibuat. Atur password Anda melalui tautan berikut:</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>',
            "Aktivasi akun FAIR2: {$link}"
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseSpreadsheetOrCsv(string $fullPath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $reader = IOFactory::createReader('Csv');
        } else {
            $reader = IOFactory::identify($fullPath);
            $reader = IOFactory::createReader($reader);
        }
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($fullPath);
        $sheet = $spreadsheet->getSheet(0);
        $matrix = $sheet->toArray(null, true, true, false);

        if (count($matrix) < 2) {
            return [];
        }

        $headerRow = array_map(static fn ($h): string => strtolower(trim((string) $h)), $matrix[0]);
        $records = [];
        for ($i = 1, $len = count($matrix); $i < $len; $i++) {
            $row = $matrix[$i];
            $allEmpty = true;
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    $allEmpty = false;
                    break;
                }
            }
            if ($allEmpty) {
                continue;
            }
            $assoc = [];
            foreach ($headerRow as $idx => $key) {
                if ($key !== '') {
                    $assoc[$key] = $row[$idx] ?? '';
                }
            }
            $records[] = $assoc;
        }

        return $records;
    }
}
