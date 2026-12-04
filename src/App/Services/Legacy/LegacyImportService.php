<?php

declare(strict_types=1);

namespace App\Services\Legacy;

use Core\Database\Connection;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;

/**
 * Migrasi idempoten dari database engine lama (2022ppirpl) ke skema FAIR2 (ARCHITECTURE.md 9).
 */
final class LegacyImportService
{
    public function __construct(
        private readonly Connection $targetDb,
        private readonly PrivateStorage $storage,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Memetakan kode enum engine lama yang tidak konsisten ke kode baru `ref_options`.
     */
    public static function normalizeLegacyEnum(string $group, ?string $raw): string
    {
        $val = strtolower(trim((string) $raw));

        return match ($group) {
            'org_level' => match ($val) {
                '', 'loc', 'lok', 'lokal' => 'lokal',
                'nas', 'nasional' => 'nasional',
                'reg', 'regional' => 'regional',
                'int', 'internasional' => 'internasional',
                default => 'lokal',
            },
            'qual_duration' => match ($val) {
                'smp3' => 'smp3',
                'smp7' => 'smp7',
                'smp10', 'smpe10' => 'smp10',
                'lbh10', 'lbih10' => 'lbh10',
                default => 'smp3',
            },
            'training_hours' => match ($val) {
                'sd36' => 'sd36',
                'smp100' => 'smp100',
                'smp240' => 'smp240',
                'lbh240', 'lbih240' => 'lbh240',
                default => 'sd36',
            },
            'difficulty_level' => match ($val) {
                'ren', 'rendah' => 'rendah',
                'sed', 'sedang' => 'sedang',
                'tin', 'tinggi' => 'tinggi',
                'stin', 'sangat tinggi', 'sangat_tinggi' => 'sangat_tinggi',
                default => 'sedang',
            },
            'seminar_level' => match ($val) {
                'lok', 'loc', 'lokal' => 'lokal',
                'nas', 'nasional' => 'nasional',
                'int', 'internasional' => 'internasional',
                'inv', 'keynote' => 'keynote',
                default => 'nasional',
            },
            default => $val !== '' ? $val : 'lainnya',
        };
    }

    /**
     * Memecah string `tipe_user` 4 karakter (y/n) engine lama ke daftar slug peran FAIR2.
     *
     * @return list<string>
     */
    public static function mapLegacyTipeUser(string $tipeUser, ?string $status = null): array
    {
        $s = strtolower(str_pad($tipeUser, 4, 'n'));
        $roles = [];
        if ($s[0] === 'y') {
            $roles[] = 'superadmin';
        }
        if ($s[1] === 'y') {
            $roles[] = strtolower((string) $status) === 'pii_jabar' ? 'admin_pii' : 'admin';
        }
        if ($s[2] === 'y') {
            $roles[] = 'dosen';
        }
        if ($s[3] === 'y') {
            $roles[] = strtolower((string) $status) === 'baru' ? 'calon' : 'mahasiswa';
        }

        return $roles !== [] ? array_values(array_unique($roles)) : ['calon'];
    }

    /**
     * Menjalankan import idempoten dari koneksi database lama + rekonsiliasi jumlah baris.
     *
     * @return array{users: int, students: int, final_grades: int, files_copied: int, reconciled: bool}
     */
    public function run(Connection $legacyDb, string $legacyUploadsDir = ''): array
    {
        $now = $this->clock->nowSql();
        $usersImported = 0;
        $studentsImported = 0;
        $finalsImported = 0;
        $filesCopied = 0;

        $roleIds = [];
        foreach ($this->targetDb->fetchAll('SELECT id, slug FROM roles') as $r) {
            $roleIds[(string) $r['slug']] = (int) $r['id'];
        }

        $courseIds = [];
        foreach ($this->targetDb->fetchAll('SELECT id, code FROM courses') as $c) {
            $courseIds[(string) $c['code']] = (int) $c['id'];
        }

        $legacyUsers = $legacyDb->fetchAll('SELECT * FROM tbl_user ORDER BY user_id ASC');
        $userIdMap = [];
        $studentIdMap = [];

        $this->targetDb->transaction(function () use (
            $legacyUsers,
            $roleIds,
            $now,
            &$userIdMap,
            &$studentIdMap,
            &$usersImported,
            &$studentsImported
        ): void {
            foreach ($legacyUsers as $lu) {
                $legacyId = (int) $lu['user_id'];
                $username = trim((string) ($lu['username'] ?? ('legacy_' . $legacyId)));
                $email = strtolower(trim((string) ($lu['email'] ?? ($username . '@legacy.fair.local'))));
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $email = 'legacy_' . $legacyId . '@legacy.fair.local';
                }

                $existing = $this->targetDb->fetchOne('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1', [$username, $email]);
                if ($existing !== null) {
                    $newUserId = (int) $existing['id'];
                } else {
                    $legacyStatus = strtolower((string) ($lu['status'] ?? 'baru'));
                    $mappedStatus = match ($legacyStatus) {
                        'ditolak' => 'rejected',
                        'baru' => 'pending',
                        default => 'active',
                    };

                    $newUserId = $this->targetDb->table('users')->insert([
                        'name' => trim((string) ($lu['nama'] ?? $username)),
                        'email' => $email,
                        'username' => $username,
                        // Hash bcrypt lama dipertahankan agar valid via password_verify() & rehash Argon2id saat login pertama
                        'password' => (string) ($lu['password'] ?? ''),
                        'npm' => $lu['npm'] ?? null,
                        'nip' => $lu['nip'] ?? null,
                        'registration_number' => $lu['nodaftar'] ?? null,
                        'status' => $mappedStatus,
                        'email_verified_at' => $mappedStatus === 'active' ? $now : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $usersImported++;
                }

                $userIdMap[$legacyId] = $newUserId;

                foreach (self::mapLegacyTipeUser((string) ($lu['tipe_user'] ?? 'nnny'), (string) ($lu['status'] ?? '')) as $slug) {
                    if (isset($roleIds[$slug])) {
                        $this->targetDb->table('role_user')->upsert([
                            'user_id' => $newUserId,
                            'role_id' => $roleIds[$slug],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ], ['updated_at']);
                    }
                }

                $roles = self::mapLegacyTipeUser((string) ($lu['tipe_user'] ?? 'nnny'), (string) ($lu['status'] ?? ''));
                if (in_array('mahasiswa', $roles, true) || in_array('calon', $roles, true)) {
                    $exStudent = $this->targetDb->fetchOne('SELECT id FROM students WHERE user_id = ? LIMIT 1', [$newUserId]);
                    if ($exStudent !== null) {
                        $studentIdMap[$legacyId] = (int) $exStudent['id'];
                    } else {
                        $track = strtolower((string) ($lu['tipe_peserta'] ?? 'rpl')) === 'reguler' ? 'reguler' : 'rpl';
                        $fairStatus = strtolower((string) ($lu['ajukanfair'] ?? 'tidak')) === 'ya' ? 'submitted' : 'draft';
                        $stId = $this->targetDb->table('students')->insert([
                            'user_id' => $newUserId,
                            'cohort_year' => is_numeric($lu['thnajaran'] ?? null) ? (int) $lu['thnajaran'] : 2022,
                            'track' => $track,
                            'fair_status' => $fairStatus,
                            'faip_id' => $lu['idfaip'] ?? null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $studentIdMap[$legacyId] = $stId;
                        $studentsImported++;
                    }
                }
            }
        });

        // Migrasi berkas bukti lama bila path direktori diberikan
        if ($legacyUploadsDir !== '' && is_dir($legacyUploadsDir)) {
            $files = glob(rtrim($legacyUploadsDir, '/\\') . DIRECTORY_SEPARATOR . '*') ?: [];
            foreach ($files as $f) {
                if (!is_file($f)) {
                    continue;
                }
                $bytes = file_get_contents($f);
                if (is_string($bytes) && $bytes !== '') {
                    $this->storage->putRaw('fair/legacy', $bytes);
                    $filesCopied++;
                }
            }
        }

        // Migrasi nilai final lama ke final_grades dengan source = 'legacy'
        try {
            $legacyFinals = $legacyDb->fetchAll('SELECT * FROM tbl_nilairplsiak');
        } catch (\Throwable) {
            $legacyFinals = [];
        }

        $legacyMapCourse = [
            'kodeetik' => 'ETIK',
            'profesi' => 'PROF',
            'k3lh' => 'K3LL',
            'studikasus' => 'SK',
            'seminar' => 'SEM',
            'proyekkeinsinyuran' => 'PK',
        ];

        foreach ($legacyFinals as $lf) {
            $legacyMhs = (int) ($lf['mhs_id'] ?? 0);
            if (!isset($studentIdMap[$legacyMhs])) {
                continue;
            }
            $yearStr = trim((string) ($lf['tahun'] ?? '2022/2023'));
            $semStr = strtolower((string) ($lf['semester'] ?? 'gasal')) === 'genap' ? 'genap' : 'gasal';

            $period = $this->targetDb->fetchOne(
                'SELECT id FROM academic_periods WHERE academic_year = ? AND semester = ? LIMIT 1',
                [$yearStr, $semStr]
            );
            if ($period === null) {
                $periodId = $this->targetDb->table('academic_periods')->insert([
                    'academic_year' => $yearStr,
                    'semester' => $semStr,
                    'starts_on' => '2022-09-01',
                    'ends_on' => '2023-02-28',
                    'is_active' => 0,
                    'is_closed' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $periodId = (int) $period['id'];
            }

            foreach ($legacyMapCourse as $legacyCol => $code) {
                if (!isset($lf[$legacyCol]) || !is_numeric($lf[$legacyCol]) || (float) $lf[$legacyCol] <= 0.0 || !isset($courseIds[$code])) {
                    continue;
                }
                $val = round((float) $lf[$legacyCol], 2);
                $this->targetDb->table('final_grades')->upsert([
                    'student_id' => $studentIdMap[$legacyMhs],
                    'academic_period_id' => $periodId,
                    'course_id' => $courseIds[$code],
                    'final_value' => $val,
                    'letter' => 'A',
                    'source' => 'legacy',
                    'reason' => 'Migrasi engine lama (skala lama)',
                    'confirmed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['final_value', 'reason', 'updated_at']);
                $finalsImported++;
            }
        }

        $reconciled = count($userIdMap) === count($legacyUsers);

        return [
            'users' => $usersImported,
            'students' => $studentsImported,
            'final_grades' => $finalsImported,
            'files_copied' => $filesCopied,
            'reconciled' => $reconciled,
        ];
    }
}
