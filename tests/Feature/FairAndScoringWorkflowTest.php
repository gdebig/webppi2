<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CourseRepository;
use App\Repositories\RecapRepository;
use App\Repositories\ReferenceRepository;
use App\Repositories\RubricRepository;
use App\Repositories\ScoringRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Academic\AcademicService;
use App\Services\Courses\CourseMappingService;
use App\Services\Faip\FaipService;
use App\Services\Fair\FairService;
use App\Services\Import\StudentImportService;
use App\Services\Recap\RecapService;
use App\Services\Scoring\ScoringService;
use Core\Http\Client\HttpResponse;
use Core\Http\HttpException;
use Core\Http\UploadedFile;
use Core\Security\Captcha;
use Core\Validation\ValidationException;
use Tests\Support\TestCase;

final class FairAndScoringWorkflowTest extends TestCase
{
    public function test_FR_AUTH_01_registrasi_hanya_dalam_jendela_aktif(): void
    {
        $period = $this->createActivePeriod();
        $captcha = $this->app->make(Captcha::class);

        // Di luar jendela registrasi -> ditolak
        $code1 = $captcha->generate();
        $respClosed = $this->postWithCsrf('/register', [
            'name' => 'Calon Tutup',
            'email' => 'calon.tutup@ui.ac.id',
            'username' => 'calontutup',
            'registration_number' => 'REG-001',
            'track' => 'rpl',
            'password' => 'PasswordKuat123!',
            'password_confirmation' => 'PasswordKuat123!',
            'captcha' => $code1,
        ], ['Accept' => 'application/json']);
        self::assertSame(403, $respClosed->status());

        // Buat jendela registrasi aktif
        $this->app->make(AcademicPeriodRepository::class)->createWindow([
            'academic_period_id' => (int) $period['id'],
            'track' => 'rpl',
            'opens_at' => date('Y-m-d H:i:s', time() - 3600),
            'closes_at' => date('Y-m-d H:i:s', time() + 3600),
            'quota' => 50,
            'message' => 'Terbuka',
        ]);

        $code2 = $captcha->generate();
        $respOpen = $this->postWithCsrf('/register', [
            'name' => 'Calon Buka',
            'email' => 'calon.buka@ui.ac.id',
            'username' => 'calonbuka',
            'registration_number' => 'REG-002',
            'track' => 'rpl',
            'password' => 'PasswordKuat123!',
            'password_confirmation' => 'PasswordKuat123!',
            'captcha' => $code2,
        ]);
        self::assertSame(302, $respOpen->status());
        self::assertSame('/login', $respOpen->header('Location'));
    }

    public function test_FR_AUTH_06_matriks_perpindahan_peran(): void
    {
        $adminDosen = $this->createUser('Admin Dosen', 'admdosen', 'admdosen@ui.ac.id', ['admin', 'dosen', 'mahasiswa']);
        $this->actingAs((int) $adminDosen['id'], 'admin');

        // Admin -> Dosen diperbolehkan
        $r1 = $this->postWithCsrf('/role/switch', ['role' => 'dosen']);
        self::assertSame(302, $r1->status());
        self::assertSame('/dosen/dashboard', $r1->header('Location'));

        // Kembali ke peran tertingginya (Admin) diperbolehkan
        $r2 = $this->postWithCsrf('/role/switch', ['role' => 'admin']);
        self::assertSame(302, $r2->status());
        self::assertSame('/admin/dashboard', $r2->header('Location'));

        // Dosen murni (punya dosen & mahasiswa) tidak boleh pindah ke admin -> 403
        $dosenMhs = $this->createUser('Dosen Mhs', 'dosenmhs', 'dosenmhs@ui.ac.id', ['dosen', 'mahasiswa']);
        $this->actingAs((int) $dosenMhs['id'], 'dosen');
        $r3 = $this->postWithCsrf('/role/switch', ['role' => 'admin']);
        self::assertSame(403, $r3->status());

        // Mahasiswa tidak boleh pindah ke peran lain -> 403
        $mhs = $this->createUser('Mhs Biasa', 'mhsbiasa', 'mhsbiasa@ui.ac.id', ['mahasiswa']);
        $this->actingAs((int) $mhs['id'], 'mahasiswa');
        $r4 = $this->postWithCsrf('/role/switch', ['role' => 'dosen']);
        self::assertSame(403, $r4->status());
    }

    public function test_FR_AUTH_08_dan_FR_ACAD_07_validasi_penugasan_dosen(): void
    {
        $period = $this->createActivePeriod();
        $academic = $this->app->make(AcademicService::class);

        $st = $this->createStudent('Mhs Satu', 'mhssatu', 'mhssatu@ui.ac.id', (int) $period['id']);
        $dosen1 = $this->createUser('Dosen Satu', 'dosen1', 'dosen1@ui.ac.id', ['dosen']);
        $dosen2 = $this->createUser('Dosen Dua', 'dosen2', 'dosen2@ui.ac.id', ['dosen']);

        // Pembimbing == Penilai wajib ditolak
        $sameRes = $academic->assignLecturer((int) $st['student']['id'], (int) $period['id'], (int) $dosen1['id'], (int) $dosen1['id']);
        self::assertFalse($sameRes['ok']);

        // Dosen yang juga mahasiswa tidak boleh menilai dirinya sendiri (FR-AUTH-08)
        $dualUser = $this->createUser('Dosen Sekaligus Mhs', 'dualmhs', 'dualmhs@ui.ac.id', ['dosen', 'mahasiswa']);
        $dualSid = $this->app->make(StudentRepository::class)->create([
            'user_id' => (int) $dualUser['id'],
            'cohort_year' => 2026,
            'track' => 'rpl',
            'admitted_period_id' => (int) $period['id'],
            'fair_status' => 'draft',
        ]);
        $selfRes = $academic->assignLecturer($dualSid, (int) $period['id'], (int) $dualUser['id'], (int) $dosen2['id']);
        self::assertFalse($selfRes['ok']);

        // Dua dosen berbeda sukses
        $okRes = $academic->assignLecturer((int) $st['student']['id'], (int) $period['id'], (int) $dosen1['id'], (int) $dosen2['id']);
        self::assertTrue($okRes['ok']);
    }

    public function test_FR_AUTH_09_impersonate_kemampuan_penuh_sesuai_pengguna_dengan_audit(): void
    {
        $period = $this->createActivePeriod();
        $admin = $this->createUser('Admin Prodi', 'admprodi', 'admprodi@ui.ac.id', ['admin']);
        $otherAdmin = $this->createUser('Admin Lain', 'admlain', 'admlain@ui.ac.id', ['admin']);
        $dosen = $this->createUser('Dosen Imp', 'dosenimp', 'dosenimp@ui.ac.id', ['dosen']);
        $st = $this->createStudent('Mhs Imp', 'mhsimp', 'mhsimp@ui.ac.id', (int) $period['id']);
        $studentId = (int) $st['student']['id'];

        $this->app->make(AcademicService::class)->assignLecturer($studentId, (int) $period['id'], (int) $dosen['id'], null);

        $this->actingAs((int) $admin['id'], 'admin');

        // Tidak boleh impersonate Admin lain
        $badImp = $this->postWithCsrf('/admin/impersonate/' . $otherAdmin['id'], ['reason' => 'Uji coba ilegal']);
        self::assertSame(403, $badImp->status());

        // Boleh impersonate Mahasiswa dengan alasan wajib
        $okImp = $this->postWithCsrf('/admin/impersonate/' . $st['user']['id'], [
            'reason' => 'Membantu pengisian dan pengajuan FAIR mahasiswa',
            'as_role' => 'mahasiswa',
        ]);
        self::assertSame(302, $okImp->status());
        self::assertSame('/mahasiswa/dashboard', $okImp->header('Location'));

        // Selama impersonate, /admin/* tetap diblokir (403) sampai kembali ke akun Admin
        self::assertSame(403, $this->getRequest('/admin/dashboard')->status());

        // Selama impersonate sebagai Mahasiswa: bisa isi profil, tambah/ubah/hapus entri FAIR, dan Ajukan FAIR
        $saveProf = $this->postWithCsrf('/mahasiswa/fair/1.1', [
            'birth_place' => 'Depok',
            'bio_html' => '<p>Diisi melalui sesi login as.</p>',
        ]);
        self::assertSame(302, $saveProf->status());

        $addEdu = $this->postWithCsrf('/mahasiswa/fair/1.2', [
            'degree_code' => 's1',
            'institution' => 'Universitas Indonesia',
            'major' => 'Teknik Elektro',
            'graduation_year' => '2020',
            'gpa' => '3.75',
        ]);
        self::assertSame(302, $addEdu->status());

        $eduRows = $this->db->fetchAll('SELECT id FROM fair_educations WHERE student_id = ? AND deleted_at IS NULL', [$studentId]);
        self::assertCount(1, $eduRows);
        $eduId = (int) $eduRows[0]['id'];

        $updEdu = $this->postWithCsrf('/mahasiswa/fair/1.2/' . $eduId, [
            '_method' => 'PUT',
            'degree_code' => 's1',
            'institution' => 'Universitas Indonesia FT',
            'major' => 'Teknik Elektro',
            'graduation_year' => '2020',
            'gpa' => '3.80',
        ]);
        self::assertSame(302, $updEdu->status());

        // Tambah lalu hapus entri sementara
        self::assertSame(302, $this->postWithCsrf('/mahasiswa/fair/1.2', [
            'degree_code' => 's2',
            'institution' => 'Sementara',
            'major' => 'Teknik',
            'graduation_year' => '2022',
            'gpa' => '3.90',
        ])->status());
        $tempEdu = $this->db->fetchOne('SELECT id FROM fair_educations WHERE student_id = ? AND institution = ? AND deleted_at IS NULL', [$studentId, 'Sementara']);
        self::assertNotNull($tempEdu);
        self::assertSame(302, $this->postWithCsrf('/mahasiswa/fair/1.2/' . $tempEdu['id'], ['_method' => 'DELETE'])->status());

        // Ajukan FAIR diizinkan saat impersonate dan tercatat dual-identity di audit log
        $submitFair = $this->postWithCsrf('/mahasiswa/fair/7', ['agreed' => '1']);
        self::assertSame(302, $submitFair->status());

        $reloadedSt = $this->app->make(StudentRepository::class)->findById($studentId);
        self::assertSame('submitted', $reloadedSt['fair_status'] ?? null);

        $fairAudit = $this->db->fetchOne(
            'SELECT user_id, actor_id FROM audit_logs WHERE action = ? AND subject_id = ? ORDER BY id DESC LIMIT 1',
            ['fair.submitted', $studentId]
        );
        self::assertNotNull($fairAudit);
        self::assertSame((int) $st['user']['id'], (int) $fairAudit['user_id']);
        self::assertSame((int) $admin['id'], (int) $fairAudit['actor_id']);

        // Kembali ke akun Admin
        $leave = $this->postWithCsrf('/impersonate/leave');
        self::assertSame(302, $leave->status());
        self::assertSame('/admin/dashboard', $leave->header('Location'));

        // Sekarang Admin impersonate Dosen Pembimbing dan memberi nilai + Submit & Kunci Penilaian
        $impDosen = $this->postWithCsrf('/admin/impersonate/' . $dosen['id'], [
            'reason' => 'Membantu pengisian dan submit nilai dosen',
            'as_role' => 'dosen',
        ]);
        self::assertSame(302, $impDosen->status());
        self::assertSame('/dosen/dashboard', $impDosen->header('Location'));
        self::assertSame(403, $this->getRequest('/admin/dashboard')->status());

        $assignment = $this->app->make(AssignmentRepository::class)->findActiveByRole($studentId, (int) $period['id'], 'pembimbing');
        self::assertNotNull($assignment);
        $scoringService = $this->app->make(ScoringService::class);
        foreach ($this->app->make(CourseRepository::class)->allCourses() as $course) {
            if ((string) $course['code'] === 'PK') {
                continue;
            }
            $data = $scoringService->loadCourseScoringData($assignment, $course);
            $itemsPayload = [];
            foreach ($data['grouped'] as $group) {
                foreach ($group['items'] as $it) {
                    $itemsPayload[] = [
                        'entry_type' => $it['entry_type'],
                        'entry_id' => $it['id'],
                        'p' => $it['suggested']['p'],
                        'q' => $it['suggested']['q'],
                        'r' => $it['suggested']['r'],
                    ];
                }
            }
            if ($itemsPayload !== []) {
                $draftResp = $this->postWithCsrf(
                    '/dosen/students/' . $studentId . '/courses/' . $course['code'] . '/draft',
                    ['items' => $itemsPayload],
                    ['Accept' => 'application/json']
                );
                self::assertSame(200, $draftResp->status());
            }
        }

        // Submit & Kunci Penilaian diizinkan saat impersonate dan tercatat dual-identity di audit log
        $submitScore = $this->postWithCsrf('/dosen/students/' . $studentId . '/assessment/submit');
        self::assertSame(302, $submitScore->status());

        $reloadedAssign = $this->app->make(AssignmentRepository::class)->findById((int) $assignment['id']);
        self::assertSame('submitted', $reloadedAssign['submission_status'] ?? null);

        $scoreAudit = $this->db->fetchOne(
            'SELECT user_id, actor_id FROM audit_logs WHERE action = ? AND subject_id = ? ORDER BY id DESC LIMIT 1',
            ['assessment.submitted', (int) $assignment['id']]
        );
        self::assertNotNull($scoreAudit);
        self::assertSame((int) $dosen['id'], (int) $scoreAudit['user_id']);
        self::assertSame((int) $admin['id'], (int) $scoreAudit['actor_id']);

        // Kembali ke akun Admin
        $leaveDosen = $this->postWithCsrf('/impersonate/leave');
        self::assertSame(302, $leaveDosen->status());
        self::assertSame('/admin/dashboard', $leaveDosen->header('Location'));
    }

    public function test_FR_ACAD_04_import_100_baris_dengan_5_galat(): void
    {
        $this->createActivePeriod('2026/2027', 'gasal');
        $admin = $this->createUser('Admin Importer', 'admimp', 'admimp@ui.ac.id', ['admin']);
        $this->actingAs((int) $admin['id'], 'admin');

        $csvLines = ['nama_lengkap,email,npm,nomor_pendaftaran,jalur,tahun_ajaran,semester_diterima'];
        for ($i = 1; $i <= 95; $i++) {
            $csvLines[] = sprintf('Mahasiswa %d,mhs%d@ui.ac.id,260600%04d,REG-%04d,RPL,2026/2027,Gasal', $i, $i, $i, $i);
        }
        // 5 baris galat (email tidak valid / jalur salah / periode tidak ada)
        for ($j = 1; $j <= 5; $j++) {
            $csvLines[] = sprintf('Salah %d,email-tidak-valid-%d,260699%04d,REG-ERR-%d,RPL,2026/2027,Gasal', $j, $j, $j, $j);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'imp100');
        \assert($tmp !== false);
        file_put_contents($tmp, implode("\n", $csvLines));

        $service = $this->app->make(StudentImportService::class);
        $importId = $service->preview(new UploadedFile($tmp, 'batch100.csv', filesize($tmp) ?: 0, UPLOAD_ERR_OK, true), (int) $admin['id']);
        @unlink($tmp);

        $result = $service->processCommit($importId);
        self::assertSame(95, $result['succeeded']);
        self::assertSame(5, $result['failed']);
        self::assertNotNull($result['error_report_path']);
    }

    public function test_FR_FAIR_06_FR_SCORE_06_07_08_10_dan_FR_RECAP_02_03_alur_penilaian_lengkap(): void
    {
        $period = $this->createActivePeriod('2026/2027', 'gasal');
        $admin = $this->createUser('Admin Rekap', 'admrekap', 'admrekap@ui.ac.id', ['admin']);
        $pembimbing = $this->createUser('Dr Pembimbing', 'pemb1', 'pemb1@ui.ac.id', ['dosen']);
        $penilai = $this->createUser('Dr Penilai', 'pen1', 'pen1@ui.ac.id', ['dosen']);
        $st = $this->createStudent('Insinyur Calon', 'mhsfair', 'mhsfair@ui.ac.id', (int) $period['id']);
        $student = $st['student'];
        $studentId = (int) $student['id'];

        $fairService = $this->app->make(FairService::class);
        $refs = $this->app->make(ReferenceRepository::class);
        $compByCode = [];
        foreach ($refs->allCompetencies() as $c) {
            $compByCode[(string) $c['code']] = (int) $c['id'];
        }

        // Mahasiswa mengisi I.1, I.2 (PROF & SK), I.3 (PROF/ETIK/K3LL), II.2 (ETIK), V.3 pemateri & peserta (hanya pemateri masuk SEM!), V.4 (SK)
        $this->actingAs((int) $st['user']['id'], 'mahasiswa');
        $fairService->saveProfile($student, ['birth_place' => 'Jakarta', 'bio_html' => '<p>Insinyur sipil</p>'], '127.0.0.1', 'PHPUnit');

        $fairService->saveEntry('1.2', $student, [
            'degree_code' => 's1', 'institution' => 'UI', 'major' => 'Teknik Sipil', 'graduation_year' => 2018, 'gpa' => 3.50,
        ], [$compByCode['W.1.1.1'], $compByCode['W.2.1.1']]);

        $orgId = $fairService->saveEntry('1.3', $student, [
            'name' => 'PII', 'org_type_code' => 'pii', 'start_year' => 2020, 'duration_code' => 'sd5',
            'position_code' => 'pimpinan', 'org_level_code' => 'nasional', 'scope_code' => 'aso',
        ], [$compByCode['W.1.1.3'], $compByCode['W.1.2.1'], $compByCode['W.1.3.1']]);

        $ethOpId = $fairService->saveEntry('2.2', $student, [
            'opinion_html' => '<p>Kode etik adalah landasan utama profesi insinyur.</p>',
        ]);

        // V.3 pemateri masuk SEM, V.3 peserta TIDAK masuk SEM
        $semPemateriId = $fairService->saveEntry('5.3', $student, [
            'seminar_name' => 'Seminar Nasional Infrastruktur', 'organizer' => 'PII', 'seminar_year' => 2024,
            'role_code' => 'pemateri', 'level_code' => 'nasional', 'difficulty_code' => 'tinggi',
        ], [$compByCode['W.4.4.2']]);
        $semPesertaId = $fairService->saveEntry('5.3', $student, [
            'seminar_name' => 'Seminar Hanya Dihadiri', 'organizer' => 'FT UI', 'seminar_year' => 2024,
            'role_code' => 'peserta', 'level_code' => 'lokal', 'difficulty_code' => 'rendah',
        ], [$compByCode['W.4.4.2']]);

        $innovId = $fairService->saveEntry('5.4', $student, [
            'title' => 'Paten Beton Ramah Lingkungan', 'pub_year' => 2025, 'pub_level_code' => 'nasional', 'difficulty_code' => 'tinggi',
        ], [$compByCode['P.6.1']]);

        // Cek FR-FAIR-08 Rekapitulasi skor mandiri
        $selfRecap = $fairService->calculateSelfRecap($studentId);
        self::assertGreaterThan(0, $selfRecap['total']);

        // FR-FAIR-06: Ajukan FAIR mengunci entri
        $fairService->submitFair($student, true, '127.0.0.1', 'PHPUnit');
        $reloadedSt = $this->app->make(StudentRepository::class)->findById($studentId);
        self::assertSame('submitted', $reloadedSt['fair_status']);

        // Mahasiswa tidak bisa ubah entri setelah Diajukan (403)
        $editLocked = $this->getRequest('/mahasiswa/fair/1.3/' . $orgId . '/edit');
        self::assertSame(403, $editLocked->status());

        // Penugasan Pembimbing & Penilai
        $academic = $this->app->make(AcademicService::class);
        $academic->assignLecturer($studentId, (int) $period['id'], (int) $pembimbing['id'], (int) $penilai['id']);

        $assignments = $this->app->make(AssignmentRepository::class);
        $asPemb = $assignments->findActiveByRole($studentId, (int) $period['id'], 'pembimbing');
        $asPen = $assignments->findActiveByRole($studentId, (int) $period['id'], 'penilai');
        \assert($asPemb !== null && $asPen !== null);

        // FR-SCORE-10: Daftar butir SEM hanya berisi pemateri (bukan peserta) dan identik untuk kedua dosen
        $courses = $this->app->make(CourseRepository::class);
        $mapper = $this->app->make(CourseMappingService::class);
        $semCourse = $courses->findByCode('SEM');
        \assert($semCourse !== null);
        $semItems = $mapper->itemsFor($studentId, (int) $semCourse['id']);
        $semIds = array_map(static fn (array $i): int => (int) $i['id'], $semItems);
        self::assertContains($semPemateriId, $semIds);
        self::assertNotContains($semPesertaId, $semIds);

        // SK berisi V.4 Inovasi
        $skCourse = $courses->findByCode('SK');
        \assert($skCourse !== null);
        $skItems = $mapper->itemsFor($studentId, (int) $skCourse['id']);
        self::assertTrue(in_array('fair_innovations', array_column($skItems, 'entry_type'), true));

        $scoring = $this->app->make(ScoringService::class);

        // FR-SCORE-06: deviasi >= 2 tingkat tanpa alasan ditolak (ValidationException)
        $this->actingAs((int) $pembimbing['id'], 'dosen');
        $profCourse = $courses->findByCode('PROF');
        \assert($profCourse !== null);
        try {
            // I.3 PII usulan P=4, Q=4, R=2 -> ubah P=1 (deviasi 3) tanpa alasan
            $scoring->saveDraft($asPemb, $profCourse, [
                ['entry_type' => 'fair_organizations', 'entry_id' => $orgId, 'p' => 1, 'q' => 4, 'r' => 2, 'reason' => ''],
            ]);
            self::fail('Deviasi >= 2 tingkat tanpa alasan harus ditolak.');
        } catch (ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }

        // Pembimbing menilai semua MK
        foreach (['PROF', 'ETIK', 'K3LL', 'SEM', 'SK'] as $code) {
            $c = $courses->findByCode($code);
            \assert($c !== null);
            $items = $mapper->itemsFor($studentId, (int) $c['id']);
            $payload = [];
            foreach ($items as $it) {
                if (in_array((string) $it['form_code'], ScoringService::DIRECT_FORMS, true)) {
                    $payload[] = ['entry_type' => $it['entry_type'], 'entry_id' => $it['id'], 'level' => 'baik', 't' => 60];
                } else {
                    // Pembimbing beri skor tinggi (4*4*3 = 48)
                    $payload[] = ['entry_type' => $it['entry_type'], 'entry_id' => $it['id'], 'p' => 4, 'q' => 4, 'r' => 3, 'reason' => 'Sesuai bukti kuat'];
                }
            }
            $scoring->saveDraft($asPemb, $c, $payload);
        }
        $scoring->submit($asPemb);

        // FR-SCORE-08: Setelah submit, nilai Pembimbing terkunci (409)
        $asPembLocked = $assignments->findActiveByRole($studentId, (int) $period['id'], 'pembimbing');
        \assert($asPembLocked !== null);
        try {
            $scoring->saveDraft($asPembLocked, $profCourse, [
                ['entry_type' => 'fair_organizations', 'entry_id' => $orgId, 'p' => 4, 'q' => 4, 'r' => 2],
            ]);
            self::fail('Simpan setelah submit harus ditolak 409.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->statusCode());
        }

        // Penilai menilai semua MK — skor lebih rendah pada PROF (2*2*2 = 8 -> selisih 40 > threshold 2)
        // FR-SCORE-07: Simpan Penilai TIDAK menyentuh baris item_scores milik Pembimbing!
        $this->actingAs((int) $penilai['id'], 'dosen');
        foreach (['PROF', 'ETIK', 'K3LL', 'SEM', 'SK'] as $code) {
            $c = $courses->findByCode($code);
            \assert($c !== null);
            $items = $mapper->itemsFor($studentId, (int) $c['id']);
            $payload = [];
            foreach ($items as $it) {
                if (in_array((string) $it['form_code'], ScoringService::DIRECT_FORMS, true)) {
                    $payload[] = ['entry_type' => $it['entry_type'], 'entry_id' => $it['id'], 'level' => 'baik', 't' => 60];
                } elseif ($code === 'PROF') {
                    $payload[] = ['entry_type' => $it['entry_type'], 'entry_id' => $it['id'], 'p' => 2, 'q' => 2, 'r' => 2, 'reason' => 'Bukti masih parsial'];
                } else {
                    $payload[] = ['entry_type' => $it['entry_type'], 'entry_id' => $it['id'], 'p' => 4, 'q' => 4, 'r' => 3, 'reason' => 'Sesuai rubrik'];
                }
            }
            $scoring->saveDraft($asPen, $c, $payload);
        }
        $scoring->submit($asPen);

        // Pastikan nilai Pembimbing di PROF tetap utuh 48 (tidak terhapus oleh Penilai)
        $pembAfter = $scoring->computeCourseAverageForAssignment((int) $asPemb['id'], $studentId, (int) $profCourse['id']);
        self::assertSame(48.0, $pembAfter['avg']);

        // Input nilai Praktik Keinsinyuran (PK) agar masuk rekap & Studi Kasus
        $this->app->make(ScoringRepository::class)->savePkGrade($studentId, (int) $period['id'], 56.0, 'A', 'Lulus PK', (int) $admin['id']);

        // FR-RECAP-02: Konfirmasi gagal selama masih ada selisih di atas threshold (PROF selisih 40 > 2)
        $this->actingAs((int) $admin['id'], 'admin');
        $recapService = $this->app->make(RecapService::class);
        $recapBefore = $recapService->studentRecap($studentId, (int) $period['id']);
        self::assertTrue($recapBefore['has_unresolved_diff']);
        self::assertFalse($recapBefore['can_confirm']);

        try {
            $recapService->confirm($studentId, (int) $period['id'], (int) $admin['id']);
            self::fail('Konfirmasi harus ditolak bila ada selisih di atas threshold.');
        } catch (HttpException $e) {
            self::assertSame(422, $e->statusCode());
        }

        // Admin memutuskan nilai akhir PROF dengan alasan wajib
        $recapService->decide($studentId, (int) $period['id'], (int) $profCourse['id'], 'override', 40.0, 'Rapat moderasi prodi menetapkan nilai 40', (int) $admin['id']);

        // FR-RECAP-03: Konfirmasi sekarang berhasil dan menyimpan 6 MK di final_grades
        $recapService->confirm($studentId, (int) $period['id'], (int) $admin['id']);
        $finals = $this->app->make(RecapRepository::class)->finalGradesForStudent($studentId, (int) $period['id']);
        self::assertCount(6, $finals);

        $byCode = [];
        foreach ($finals as $fg) {
            $byCode[(string) $fg['course_code']] = $fg;
        }
        self::assertSame(40.0, (float) $byCode['PROF']['final_value']);
        self::assertSame('admin_decision', $byCode['PROF']['source']);
        self::assertSame(56.0, (float) $byCode['PK']['final_value']);

        // FR-REPORT-01: Laporan per MK cocok dengan isi final_grades
        $reportProf = $this->app->make(RecapRepository::class)->reportByCourse((int) $profCourse['id'], ['period_id' => (string) $period['id']]);
        self::assertCount(1, $reportProf);
        self::assertSame(40.0, (float) $reportProf[0]['final_value']);
    }

    public function test_FR_FAIP_01_kirim_faip_https_dengan_fake_http_client(): void
    {
        $period = $this->createActivePeriod('2026/2027', 'gasal');
        $st = $this->createStudent('Mhs FAIP', 'mhsfaip', 'mhsfaip@ui.ac.id', (int) $period['id']);
        $adminPii = $this->createUser('Admin PII', 'admpii', 'admpii@ui.ac.id', ['admin_pii']);
        $this->actingAs((int) $adminPii['id'], 'admin_pii');

        $this->app->make(SettingRepository::class)->set('faip.enabled', true, (int) $adminPii['id']);
        $this->fakeHttp()->fake('updmember.pii.or.id', new HttpResponse(200, '{"status":"accepted"}'));

        $res = $this->app->make(FaipService::class)->send((int) $st['student']['id']);
        self::assertTrue($res['ok']);
        self::assertNotEmpty($this->fakeHttp()->recorded());
        $sentPayload = $this->fakeHttp()->recorded()[0]['payload'];
        self::assertSame('IPP', $sentPayload['certificate_type']);
        self::assertSame('2026/2027 gasal', $sentPayload['academic_period']);
    }

    public function test_FR_ADMIN_crud_mahasiswa_dan_dosen_tambah_ubah_hapus(): void
    {
        $period = $this->createActivePeriod('2026/2027', 'gasal');
        $admin = $this->createUser('Admin CRUD', 'admcrud', 'admcrud@ui.ac.id', ['admin']);
        $this->actingAs((int) $admin['id'], 'admin');

        // 1. Tambah Mahasiswa
        $rCreateSt = $this->postWithCsrf('/admin/students', [
            'name' => 'Rina Insinyur',
            'username' => 'rinamhs',
            'email' => 'rina@ui.ac.id',
            'password' => 'PasswordKuat123!',
            'npm' => '2606777001',
            'cohort_year' => '2026',
            'track' => 'rpl',
            'admitted_period_id' => (string) $period['id'],
            'faip_cert_type' => 'IPP',
            'status' => 'active',
        ]);
        self::assertSame(302, $rCreateSt->status());
        self::assertSame('/admin/students', $rCreateSt->header('Location'));

        $users = $this->app->make(UserRepository::class);
        $students = $this->app->make(StudentRepository::class);
        $createdUser = $users->findByNpm('2606777001');
        self::assertNotNull($createdUser);
        $createdStudent = $students->findByUserId((int) $createdUser['id']);
        self::assertNotNull($createdStudent);

        // 2. Ubah Mahasiswa
        $rEditForm = $this->getRequest('/admin/students/' . $createdStudent['id'] . '/edit');
        self::assertSame(200, $rEditForm->status());

        $rUpdateSt = $this->postWithCsrf('/admin/students/' . $createdStudent['id'], [
            '_method' => 'PUT',
            'name' => 'Rina Insinyur M.T.',
            'username' => 'rinamhs',
            'email' => 'rina@ui.ac.id',
            'npm' => '2606777001',
            'cohort_year' => '2026',
            'track' => 'reguler',
            'admitted_period_id' => (string) $period['id'],
            'faip_cert_type' => 'IPM',
            'status' => 'active',
        ]);
        self::assertSame(302, $rUpdateSt->status());
        $updatedStudent = $students->findById((int) $createdStudent['id']);
        self::assertSame('Rina Insinyur M.T.', $updatedStudent['name']);
        self::assertSame('reguler', $updatedStudent['track']);

        // 3. Hapus Mahasiswa (soft delete via POST _method=DELETE)
        $rDeleteSt = $this->postWithCsrf('/admin/students/' . $createdStudent['id'], ['_method' => 'DELETE']);
        self::assertSame(302, $rDeleteSt->status());
        self::assertNull($students->findById((int) $createdStudent['id']));

        // 4. Tambah Dosen
        $rCreateLec = $this->postWithCsrf('/admin/lecturers', [
            'name' => 'Dr. Ir. Hendra',
            'username' => 'hendradosen',
            'email' => 'hendra@ui.ac.id',
            'password' => 'PasswordKuat123!',
            'nip' => '197501012000031001',
            'unit' => 'Teknik Elektro',
            'status' => 'active',
        ]);
        self::assertSame(302, $rCreateLec->status());
        $createdLec = $users->findByUsernameOrEmail('hendradosen');
        self::assertNotNull($createdLec);
        self::assertContains('dosen', (array) $createdLec['roles']);

        // 5. Ubah Dosen
        $rEditLec = $this->getRequest('/admin/lecturers/' . $createdLec['id'] . '/edit');
        self::assertSame(200, $rEditLec->status());

        $rUpdateLec = $this->postWithCsrf('/admin/lecturers/' . $createdLec['id'], [
            '_method' => 'PUT',
            'name' => 'Prof. Dr. Ir. Hendra',
            'username' => 'hendradosen',
            'email' => 'hendra@ui.ac.id',
            'nip' => '197501012000031001',
            'unit' => 'Teknik Komputer',
            'status' => 'active',
        ]);
        self::assertSame(302, $rUpdateLec->status());
        $reloadedLec = $users->findById((int) $createdLec['id']);
        self::assertSame('Prof. Dr. Ir. Hendra', $reloadedLec['name']);
        self::assertSame('Teknik Komputer', $reloadedLec['unit']);

        // 6. Hapus Dosen (soft delete via POST _method=DELETE)
        $rDeleteLec = $this->postWithCsrf('/admin/lecturers/' . $createdLec['id'], ['_method' => 'DELETE']);
        self::assertSame(302, $rDeleteLec->status());
        self::assertNull($users->findById((int) $createdLec['id']));
    }

    public function test_FR_SUPERADMIN_crud_master_dan_audit_log_paginasi(): void
    {
        $this->createActivePeriod();
        $super = $this->createUser('Super Master', 'supermaster', 'supermaster@ui.ac.id', ['superadmin']);
        $this->actingAs((int) $super['id'], 'superadmin');

        $courses = $this->app->make(CourseRepository::class);
        $rubrics = $this->app->make(RubricRepository::class);
        $refs = $this->app->make(ReferenceRepository::class);

        // 1. Mata Kuliah: Tambah, Ubah, Hapus
        self::assertSame(200, $this->getRequest('/admin/master/courses')->status());
        self::assertSame(302, $this->postWithCsrf('/admin/master/courses', [
            'code' => 'ELEKTIF1',
            'name' => 'Mata Kuliah Elektif Uji',
            'sks' => '2',
            'min_items' => '1',
            'sort_order' => '99',
        ])->status());
        $mk = $courses->findByCode('ELEKTIF1');
        self::assertNotNull($mk);
        self::assertSame(302, $this->postWithCsrf('/admin/master/courses/' . $mk['id'], [
            '_method' => 'PUT',
            'code' => 'ELEKTIF2',
            'name' => 'Mata Kuliah Elektif Diubah',
            'sks' => '3',
            'min_items' => '2',
            'sort_order' => '98',
        ])->status());
        $mkUpdated = $courses->findById((int) $mk['id']);
        self::assertSame('ELEKTIF2', $mkUpdated['code'] ?? null);
        self::assertSame(3, (int) ($mkUpdated['sks'] ?? 0));

        // 2. Pemetaan MK: Tambah, Ubah, Hapus
        self::assertSame(302, $this->postWithCsrf('/admin/master/mappings', [
            'course_id' => (string) $mk['id'],
            'form_code' => '5.3',
            'competency_patterns' => 'W.4.4%',
            'extra_role' => 'pemateri',
            'is_active' => '1',
        ])->status());
        $mapRow = $this->db->fetchOne('SELECT id FROM course_mappings WHERE course_id = ? ORDER BY id DESC LIMIT 1', [(int) $mk['id']]);
        self::assertNotNull($mapRow);
        self::assertSame(200, $this->getRequest('/admin/master/mappings', ['edit' => (string) $mapRow['id']])->status());
        self::assertSame(302, $this->postWithCsrf('/admin/master/mappings/' . $mapRow['id'], [
            '_method' => 'PUT',
            'course_id' => (string) $mk['id'],
            'form_code' => '5.4',
            'competency_patterns' => 'P.6%',
            'all_entries' => '1',
            'is_active' => '1',
        ])->status());
        $mapUpdated = $courses->findMappingById((int) $mapRow['id']);
        self::assertSame('5.4', $mapUpdated['form_code'] ?? null);
        self::assertSame(302, $this->postWithCsrf('/admin/master/mappings/' . $mapRow['id'], ['_method' => 'DELETE'])->status());
        self::assertNull($courses->findMappingById((int) $mapRow['id']));

        // Hapus Mata Kuliah setelah pemetaan dibersihkan
        self::assertSame(302, $this->postWithCsrf('/admin/master/courses/' . $mk['id'], ['_method' => 'DELETE'])->status());
        self::assertNull($courses->findById((int) $mk['id']));

        // 3. Rubrik Bakuan PII: Tambah, Ubah, Hapus
        self::assertSame(302, $this->postWithCsrf('/admin/master/rubrics', [
            'form_code' => '1.2',
            'factor' => 'P',
            'source_field' => 'degree_code',
            'match_value' => 'profesi_uji',
            'score' => '3',
            'explanation' => 'Aturan uji rubrik',
            'sort_order' => '999',
        ])->status());
        $ruleRow = $this->db->fetchOne('SELECT id FROM rubric_rules WHERE match_value = ? ORDER BY id DESC LIMIT 1', ['profesi_uji']);
        self::assertNotNull($ruleRow);
        self::assertSame(200, $this->getRequest('/admin/master/rubrics', ['edit' => (string) $ruleRow['id']])->status());
        self::assertSame(302, $this->postWithCsrf('/admin/master/rubrics/' . $ruleRow['id'], [
            '_method' => 'PUT',
            'form_code' => '1.2',
            'factor' => 'Q',
            'source_field' => 'degree_code',
            'match_value' => 'profesi_uji',
            'score' => '4',
            'explanation' => 'Aturan uji rubrik diperbarui',
            'sort_order' => '998',
        ])->status());
        $ruleUpdated = $rubrics->findRuleById((int) $ruleRow['id']);
        self::assertSame('Q', $ruleUpdated['factor'] ?? null);
        self::assertSame(4, (int) ($ruleUpdated['score'] ?? 0));
        self::assertSame(302, $this->postWithCsrf('/admin/master/rubrics/' . $ruleRow['id'], ['_method' => 'DELETE'])->status());
        self::assertNull($rubrics->findRuleById((int) $ruleRow['id']));

        // 4. Referensi Dropdown: Tambah, Ubah, Hapus
        self::assertSame(302, $this->postWithCsrf('/admin/master/references', [
            'option_group' => 'uji_dropdown',
            'code' => 'opsi_a',
            'label' => 'Opsi Uji A',
            'sort_order' => '1',
            'is_active' => '1',
        ])->status());
        $refRow = $this->db->fetchOne('SELECT id FROM ref_options WHERE option_group = ? AND code = ?', ['uji_dropdown', 'opsi_a']);
        self::assertNotNull($refRow);
        self::assertSame(200, $this->getRequest('/admin/master/references', ['edit' => (string) $refRow['id']])->status());
        self::assertSame(302, $this->postWithCsrf('/admin/master/references/' . $refRow['id'], [
            '_method' => 'PUT',
            'option_group' => 'uji_dropdown',
            'code' => 'opsi_a',
            'label' => 'Opsi Uji A Diubah',
            'sort_order' => '2',
            'is_active' => '1',
        ])->status());
        $refUpdated = $refs->findRefOptionById((int) $refRow['id']);
        self::assertSame('Opsi Uji A Diubah', $refUpdated['label'] ?? null);
        self::assertSame(302, $this->postWithCsrf('/admin/master/references/' . $refRow['id'], ['_method' => 'DELETE'])->status());
        self::assertNull($refs->findRefOptionById((int) $refRow['id']));

        // 5. Huruf Mutu: Tambah, Ubah, Hapus
        self::assertSame(200, $this->getRequest('/admin/master/grade-scales')->status());
        self::assertSame(302, $this->postWithCsrf('/admin/master/grade-scales/item', [
            'letter' => 'A+',
            'upper_bound' => '64',
            'sort_order' => '99',
        ])->status());
        $gsRow = $this->db->fetchOne('SELECT id FROM grade_scales WHERE academic_period_id IS NULL AND letter = ? ORDER BY id DESC LIMIT 1', ['A+']);
        self::assertNotNull($gsRow);
        self::assertSame(302, $this->postWithCsrf('/admin/master/grade-scales/' . $gsRow['id'], [
            '_method' => 'PUT',
            'letter' => 'A*',
            'upper_bound' => '63.5',
            'sort_order' => '98',
        ])->status());
        $gsUpdated = $courses->findGradeScaleById((int) $gsRow['id']);
        self::assertSame('A*', $gsUpdated['letter'] ?? null);
        self::assertSame(302, $this->postWithCsrf('/admin/master/grade-scales/' . $gsRow['id'], ['_method' => 'DELETE'])->status());
        self::assertNull($courses->findGradeScaleById((int) $gsRow['id']));

        // 6. Audit Log: Paginasi, ubah jumlah baris (per_page), dan pencarian tetap terjaga
        $auditRepo = $this->app->make(AuditLogRepository::class);
        for ($i = 1; $i <= 14; $i++) {
            $auditRepo->append((int) $super['id'], (int) $super['id'], 'uji.paginasi.marker_' . $i, 'audit_test', $i, null, null, '127.0.0.1', 'PHPUnit');
        }

        $p1 = $this->getRequest('/admin/audit-logs', ['search' => 'uji.paginasi.marker_', 'per_page' => '10', 'page' => '1']);
        self::assertSame(200, $p1->status());
        self::assertStringContainsString('1–10', $p1->content());
        self::assertStringContainsString('dari <strong>14</strong> data', $p1->content());
        self::assertStringContainsString('per_page=10', $p1->content());
        self::assertStringContainsString('search=uji.paginasi.marker_', $p1->content());
        self::assertStringContainsString('page=2', $p1->content());

        $p2 = $this->getRequest('/admin/audit-logs', ['search' => 'uji.paginasi.marker_', 'per_page' => '10', 'page' => '2']);
        self::assertSame(200, $p2->status());
        self::assertStringContainsString('11–14', $p2->content());

        $p25 = $this->getRequest('/admin/audit-logs', ['search' => 'uji.paginasi.marker_', 'per_page' => '25', 'page' => '1']);
        self::assertSame(200, $p25->status());
        self::assertStringContainsString('1–14', $p25->content());
    }

    public function test_FR_SCORE_02_dosen_dapat_membuka_penilaian_untuk_form_berkode_angka_3_4_6(): void
    {
        $period = $this->createActivePeriod();
        $dosen = $this->createUser('Dosen Numeric Form', 'dosennum', 'dosennum@ui.ac.id', ['dosen']);
        $st = $this->createStudent('Mhs Form 346', 'mhs346', 'mhs346@ui.ac.id', (int) $period['id']);
        $student = $st['student'];
        $studentId = (int) $student['id'];

        $fairService = $this->app->make(FairService::class);
        $refs = $this->app->make(ReferenceRepository::class);
        $compByCode = [];
        foreach ($refs->allCompetencies() as $c) {
            $compByCode[(string) $c['code']] = (int) $c['id'];
        }

        // Isi form berkode angka ('3', '4', '6') yang kuncinya di-cast int oleh PHP
        $this->actingAs((int) $st['user']['id'], 'mahasiswa');
        $fairService->saveEntry('3', $student, [
            'institution' => 'PT Rekayasa Nusantara',
            'project_name' => 'Jembatan Tol Trans Jawa',
            'position_title' => 'Lead Engineer',
            'start_date' => '2021-01-01',
            'duration_code' => '4sd7',
            'position_code' => 'pengelola',
            'project_value_code' => 'lbih10',
            'responsibility_value_code' => 'lbih10',
            'hr_code' => 'sedang',
            'difficulty_code' => 'tinggi',
            'scale_code' => 'tinggi',
        ], [$compByCode['W.2.1.1'], $compByCode['W.1.3.1']]);

        $fairService->saveEntry('4', $student, [
            'institution' => 'FT UI',
            'subject' => 'Rekayasa Struktur',
            'start_year' => 2022,
            'period_code' => 'sd3',
            'position_code' => 'dosen',
            'sks_code' => 'sd3',
        ], [$compByCode['W.2.1.1']]);

        $fairService->saveEntry('6', $student, [
            'language_name' => 'Bahasa Inggris',
            'lang_type_code' => 'asing',
            'verbal_skill_code' => 'aktif',
            'test_score' => 'IELTS 7.5',
        ], [$compByCode['W.4.4.2']]);

        $this->app->make(AcademicService::class)->assignLecturer($studentId, (int) $period['id'], (int) $dosen['id'], null);

        // Login sebagai Dosen -> buka /dosen/students/{id}/assessment dan halaman MK harus 200 (tanpa TypeError)
        $this->actingAs((int) $dosen['id'], 'dosen');
        $summaryResp = $this->getRequest('/dosen/students/' . $studentId . '/assessment');
        self::assertSame(200, $summaryResp->status());
        self::assertStringContainsString('Mhs Form 346', $summaryResp->content());

        foreach (['PROF', 'K3LL', 'SK'] as $courseCode) {
            $courseResp = $this->getRequest('/dosen/students/' . $studentId . '/courses/' . $courseCode);
            self::assertSame(200, $courseResp->status());
        }
    }

    public function test_FR_SCORE_seleksi_butir_portofolio_populasi_simulasi_dan_baca_fair_per_form(): void
    {
        $period = $this->createActivePeriod();
        $pembimbing = $this->createUser('Dr Seleksi Pemb', 'drselpemb', 'drselpemb@ui.ac.id', ['dosen']);
        $st = $this->createStudent('Mhs Seleksi', 'mhssel', 'mhssel@ui.ac.id', (int) $period['id'], 'submitted');
        $student = $st['student'];
        $studentId = (int) $student['id'];

        $fairService = $this->app->make(FairService::class);
        $refs = $this->app->make(ReferenceRepository::class);
        $compByCode = [];
        foreach ($refs->allCompetencies() as $c) {
            $compByCode[(string) $c['code']] = (int) $c['id'];
        }

        // Mahasiswa mengisi profil I.1 dan 2 entri organisasi I.3
        $this->actingAs((int) $st['user']['id'], 'mahasiswa');
        $fairService->saveProfile($student, ['birth_place' => 'Bandung', 'bio_html' => '<p>Profil uji</p>'], '127.0.0.1', 'PHPUnit');
        $orgA = $fairService->saveEntry('1.3', $student, [
            'name' => 'Organisasi Unggulan PII',
            'org_type_code' => 'pii',
            'start_year' => 2019,
            'duration_code' => 'lbih10',
            'position_code' => 'pimpinan',
            'org_level_code' => 'internasional',
            'scope_code' => 'aso',
        ], [$compByCode['W.1.1.3']]);
        $orgB = $fairService->saveEntry('1.3', $student, [
            'name' => 'Organisasi Tambahan Lokal',
            'org_type_code' => 'lain',
            'start_year' => 2023,
            'duration_code' => 'sd5',
            'position_code' => 'biasa',
            'org_level_code' => 'lokal',
            'scope_code' => 'lain',
        ], [$compByCode['W.1.1.3']]);

        $this->app->make(AcademicService::class)->assignLecturer($studentId, (int) $period['id'], (int) $pembimbing['id'], null);

        $this->actingAs((int) $pembimbing['id'], 'dosen');

        // 1. Baca FAIR dipisahkan per form: default 1.1 tidak mencampur isi 1.3; ?form=1.3 menampilkan entri 1.3
        $tab11 = $this->getRequest('/dosen/students/' . $studentId . '/fair');
        self::assertSame(200, $tab11->status());
        self::assertStringContainsString('Bandung', $tab11->content());
        self::assertStringNotContainsString('Organisasi Unggulan PII', $tab11->content());

        $tab13 = $this->getRequest('/dosen/students/' . $studentId . '/fair', ['form' => '1.3']);
        self::assertSame(200, $tab13->status());
        self::assertStringContainsString('Organisasi Unggulan PII', $tab13->content());
        self::assertStringContainsString('Organisasi Tambahan Lokal', $tab13->content());

        // 2. Halaman penilaian memuat checkbox seleksi, tombol populasi nilai, dan panel simulasi huruf mutu
        $coursePage = $this->getRequest('/dosen/students/' . $studentId . '/courses/PROF');
        self::assertSame(200, $coursePage->status());
        self::assertStringContainsString('score-select', $coursePage->content());
        self::assertStringContainsString('btn-populate-suggested', $coursePage->content());
        self::assertStringContainsString('sim-grade-scale', $coursePage->content());

        // 3. Dosen memilih HANYA orgA (P=4, Q=4, R=4 -> T=64) dan tidak memilih orgB (is_selected=false)
        $draftResp = $this->postWithCsrf('/dosen/students/' . $studentId . '/courses/PROF/draft', [
            'items' => [
                [
                    'entry_type' => 'fair_organizations',
                    'entry_id' => $orgA,
                    'is_selected' => true,
                    'p' => 4,
                    'q' => 4,
                    'r' => 4,
                    'reason' => 'Sesuai bukti kepemimpinan internasional',
                ],
                [
                    'entry_type' => 'fair_organizations',
                    'entry_id' => $orgB,
                    'is_selected' => false,
                    'p' => 1,
                    'q' => 1,
                    'r' => 1,
                ],
            ],
        ], ['Accept' => 'application/json']);

        self::assertSame(200, $draftResp->status());
        $json = json_decode($draftResp->content(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $json['selected_items']);
        self::assertSame(64.0, (float) $json['sum_t']);
        self::assertSame(64.0, (float) $json['avg_t']);
        self::assertSame('A', $json['letter']);

        // 4. Pastikan computeCourseAverageForAssignment hanya memperhitungkan orgA (bukan orgB)
        $assignment = $this->app->make(AssignmentRepository::class)->findActiveByRole($studentId, (int) $period['id'], 'pembimbing');
        $profCourse = $this->app->make(CourseRepository::class)->findByCode('PROF');
        self::assertNotNull($assignment);
        self::assertNotNull($profCourse);
        $avgCalc = $this->app->make(ScoringService::class)->computeCourseAverageForAssignment((int) $assignment['id'], $studentId, (int) $profCourse['id']);
        self::assertSame(1, $avgCalc['count']);
        self::assertSame(64.0, $avgCalc['avg']);

        // 5. Ringkasan penilaian menampilkan 1/2 dipilih dan tabel simulasi rekap 6 MK
        $summaryPage = $this->getRequest('/dosen/students/' . $studentId . '/assessment');
        self::assertSame(200, $summaryPage->status());
        self::assertStringContainsString('1/2 dipilih', $summaryPage->content());
        self::assertStringContainsString('Simulasi Rekap Nilai 6 Mata Kuliah', $summaryPage->content());
    }

    public function test_FR_SCORE_10_pemetaan_mata_kuliah_sesuai_dokumen_2024_fair(): void
    {
        $period = $this->createActivePeriod('2026/2027', 'gasal');
        $pembimbing = $this->createUser('Dosen Pemb Mapping', 'pembmap', 'pembmap@ui.ac.id', ['dosen']);
        $penilai = $this->createUser('Dosen Pen Mapping', 'penmap', 'penmap@ui.ac.id', ['dosen']);
        $st = $this->createStudent('Mhs Mapping 2024', 'mhsmap24', 'mhsmap24@ui.ac.id', (int) $period['id']);
        $student = $st['student'];
        $studentId = (int) $student['id'];

        $fairService = $this->app->make(FairService::class);
        $refs = $this->app->make(ReferenceRepository::class);
        $compByCode = [];
        foreach ($refs->allCompetencies() as $c) {
            $compByCode[(string) $c['code']] = (int) $c['id'];
        }
        self::assertArrayHasKey('P.9.4.6', $compByCode);
        self::assertArrayHasKey('P.11.3', $compByCode);

        $this->actingAs((int) $st['user']['id'], 'mahasiswa');

        // I.2 dengan W.2.2.1 -> masuk PROF, TIDAK masuk SK (karena SK = W2.1, W2.3-6)
        $eduW22 = $fairService->saveEntry('1.2', $student, [
            'degree_code' => 's1', 'institution' => 'UI Standar', 'major' => 'Teknik Sipil', 'graduation_year' => 2019, 'gpa' => 3.60,
        ], [$compByCode['W.2.2.1']]);

        // I.2 dengan W.2.1.1 -> masuk SK, TIDAK masuk PROF
        $eduW21 = $fairService->saveEntry('1.2', $student, [
            'degree_code' => 's2', 'institution' => 'UI Riset', 'major' => 'Teknik Sipil', 'graduation_year' => 2022, 'gpa' => 3.85,
        ], [$compByCode['W.2.1.1']]);

        // I.3 dengan W.2.3 -> TIDAK masuk SK (I.3 tidak ada di pemetaan SK 2024)
        $orgOnlyW23 = $fairService->saveEntry('1.3', $student, [
            'name' => 'Org Konsultansi', 'org_type_code' => 'ins', 'start_year' => 2020, 'duration_code' => 'sd5',
            'position_code' => 'anggota', 'org_level_code' => 'nasional', 'scope_code' => 'aso',
        ], [$compByCode['W.2.3']]);

        // I.5 dengan W.4.5 -> masuk SEM (form 1.5 sekarang masuk SEM sesuai 2024 TXT), TIDAK masuk SK
        $trainW45 = $fairService->saveEntry('1.5', $student, [
            'name' => 'Pelatihan Kepemimpinan Tim', 'organizer' => 'PII', 'training_year' => 2024,
            'hours_code' => 'smp100', 'level_code' => 'lanjut',
        ], [$compByCode['W.4.5']]);

        // III dengan P.9.4.6 -> masuk K3LL
        $qualK3 = $fairService->saveEntry('3', $student, [
            'start_date' => '2021-01-01', 'duration_code' => 'smp3', 'institution' => 'PT Kimia Aman',
            'position_title' => 'HSE Lead', 'position_code' => 'supervisor', 'project_name' => 'Pengelolaan Limbah B3',
            'project_value_code' => '1m_5m', 'responsibility_value_code' => 'sd1m', 'hr_code' => 'sedang',
            'difficulty_code' => 'tinggi', 'scale_code' => 'nasional',
        ], [$compByCode['P.9.4.6']]);

        // V.1 hanya dengan W.4.1 (tanpa W.4.4/W.4.5) -> masuk SK, TIDAK masuk SEM
        $pubOnlySk = $fairService->saveEntry('5.1', $student, [
            'title' => 'Manajemen Proyek Infrastruktur', 'media_name' => 'Jurnal Manajemen',
            'media_level_code' => 'nasional', 'pub_year' => 2024, 'difficulty_code' => 'sedang',
        ], [$compByCode['W.4.1']]);

        // V.3 dengan W.2.2.1 -> masuk PROF (V.3 sekarang masuk PROF sesuai 2024 TXT!)
        $semProf = $fairService->saveEntry('5.3', $student, [
            'seminar_name' => 'Lokakarya Standar SNI', 'organizer' => 'BSN', 'seminar_year' => 2025,
            'role_code' => 'peserta', 'level_code' => 'nasional', 'difficulty_code' => 'sedang',
        ], [$compByCode['W.2.2.1']]);

        // VI Bahasa dengan W.4.4 -> masuk SEM (form 6 sekarang masuk SEM sesuai 2024 TXT), TIDAK masuk SK
        $langSem = $fairService->saveEntry('6', $student, [
            'language_name' => 'Bahasa Inggris', 'lang_type_code' => 'asing', 'verbal_skill_code' => 'aktif', 'test_score' => 'IELTS 7.0',
        ], [$compByCode['W.4.4']]);

        $this->app->make(AcademicService::class)->assignLecturer($studentId, (int) $period['id'], (int) $pembimbing['id'], (int) $penilai['id']);

        $courses = $this->app->make(CourseRepository::class);
        $mapper = $this->app->make(CourseMappingService::class);

        // Cek PROF: berisi eduW22 & semProf (V.3!), tidak berisi eduW21
        $profCourse = $courses->findByCode('PROF');
        \assert($profCourse !== null);
        $profGrouped = $mapper->groupedItemsFor($studentId, (int) $profCourse['id']);
        self::assertArrayHasKey('1.2', $profGrouped);
        self::assertArrayHasKey('5.3', $profGrouped);
        $profIds = array_map(static fn (array $i): int => (int) $i['id'], $mapper->itemsFor($studentId, (int) $profCourse['id']));
        self::assertContains($eduW22, $profIds);
        self::assertContains($semProf, $profIds);
        self::assertNotContains($eduW21, $profIds);

        // Cek K3LL: berisi qualK3 (P.9.4.6)
        $k3llCourse = $courses->findByCode('K3LL');
        \assert($k3llCourse !== null);
        $k3llGrouped = $mapper->groupedItemsFor($studentId, (int) $k3llCourse['id']);
        self::assertArrayHasKey('3', $k3llGrouped);
        self::assertSame($qualK3, (int) $k3llGrouped['3']['items'][0]['id']);

        // Cek SEM: berisi trainW45 (1.5) & langSem (6), TIDAK berisi pubOnlySk (5.1 tanpa W.4.4/W.4.5)
        $semCourse = $courses->findByCode('SEM');
        \assert($semCourse !== null);
        $semGrouped = $mapper->groupedItemsFor($studentId, (int) $semCourse['id']);
        self::assertArrayHasKey('1.5', $semGrouped);
        self::assertArrayHasKey('6', $semGrouped);
        self::assertArrayNotHasKey('5.1', $semGrouped);
        $semIds = array_map(static fn (array $i): int => (int) $i['id'], $mapper->itemsFor($studentId, (int) $semCourse['id']));
        self::assertContains($trainW45, $semIds);
        self::assertContains($langSem, $semIds);
        self::assertNotContains($pubOnlySk, $semIds);

        // Cek SK: berisi eduW21 (W.2.1) & pubOnlySk (W.4.1), TIDAK berisi eduW22 (W.2.2), orgOnlyW23 (I.3), trainW45 (W.4.5), langSem (W.4.4)
        $skCourse = $courses->findByCode('SK');
        \assert($skCourse !== null);
        $skIds = array_map(static fn (array $i): int => (int) $i['id'], $mapper->itemsFor($studentId, (int) $skCourse['id']));
        self::assertContains($eduW21, $skIds);
        self::assertContains($pubOnlySk, $skIds);
        self::assertNotContains($eduW22, $skIds);
        self::assertNotContains($orgOnlyW23, $skIds);
        self::assertNotContains($trainW45, $skIds);
        self::assertNotContains($langSem, $skIds);

        // Cek tampilan halaman penilaian MK identik untuk Pembimbing dan Penilai dan dikelompokkan per form
        $this->actingAs((int) $pembimbing['id'], 'dosen');
        $respPemb = $this->getRequest('/dosen/students/' . $studentId . '/courses/SEM');
        self::assertSame(200, $respPemb->status());
        self::assertStringContainsString('Pemetaan MK SEM:', $respPemb->content());
        self::assertStringContainsString('I.5 Pendidikan/Pelatihan Teknik dan Manajemen', $respPemb->content());
        self::assertStringContainsString('VI Bahasa yang Dikuasai', $respPemb->content());

        $this->actingAs((int) $penilai['id'], 'dosen');
        $respPen = $this->getRequest('/dosen/students/' . $studentId . '/courses/SEM');
        self::assertSame(200, $respPen->status());
        self::assertStringContainsString('I.5 Pendidikan/Pelatihan Teknik dan Manajemen', $respPen->content());
        self::assertStringContainsString('VI Bahasa yang Dikuasai', $respPen->content());
    }
}
