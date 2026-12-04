<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Repositories\FileRepository;
use App\Repositories\ReferenceRepository;
use App\Services\Academic\AcademicService;
use App\Services\Fair\FairService;
use Core\Console\AdminCreator;
use Core\Http\Request;
use Core\Http\UploadedFile;
use Core\Security\Captcha;
use Core\Security\Hasher;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\TestCase;

#[Group('security')]
final class SecurityControlsTest extends TestCase
{
    /** SECURITY.md 11.1: Matriks peran x route (403 untuk peran tidak berhak, redirect untuk anonim) */
    public function test_role_route_matrix_blocks_unauthorized_roles(): void
    {
        $period = $this->createActivePeriod();
        $mhs = $this->createStudent('Mhs Sec', 'mhssec', 'mhssec@ui.ac.id', (int) $period['id']);
        $dosen = $this->createUser('Dosen Sec', 'dosensec', 'dosensec@ui.ac.id', ['dosen']);

        // Anonim diarahkan ke /login
        $anonAdmin = $this->getRequest('/admin/dashboard');
        self::assertSame(302, $anonAdmin->status());
        self::assertSame('/login', $anonAdmin->header('Location'));

        // Mahasiswa mengakses /admin/*, /dosen/*, /pii/* -> 403 (menutup bug lama K1/M1)
        $this->actingAs((int) $mhs['user']['id'], 'mahasiswa');
        self::assertSame(403, $this->getRequest('/admin/dashboard')->status());
        self::assertSame(403, $this->getRequest('/admin/students')->status());
        self::assertSame(403, $this->getRequest('/admin/students/create')->status());
        self::assertSame(403, $this->getRequest('/admin/lecturers/create')->status());
        self::assertSame(403, $this->getRequest('/dosen/dashboard')->status());
        self::assertSame(403, $this->getRequest('/pii/participants')->status());

        // Admin biasa tidak boleh menghapus akun Super Admin yang juga punya peran dosen -> 403
        $admin = $this->createUser('Admin Biasa', 'admbiasa2', 'admbiasa2@ui.ac.id', ['admin']);
        $superDosen = $this->createUser('Super Admin Dosen', 'superdosen2', 'superdosen2@ui.ac.id', ['superadmin', 'dosen']);
        $this->actingAs((int) $admin['id'], 'admin');
        self::assertSame(403, $this->postWithCsrf('/admin/lecturers/' . $superDosen['id'], ['_method' => 'DELETE'])->status());
        // Admin biasa tidak boleh menjalankan aksi CRUD Master khusus Super Admin -> 403
        self::assertSame(403, $this->postWithCsrf('/admin/master/courses', ['code' => 'X1', 'name' => 'Test', 'sks' => '2', 'min_items' => '1'])->status());
        self::assertSame(403, $this->postWithCsrf('/admin/master/rubrics', ['form_code' => '1.2', 'factor' => 'P', 'source_field' => 'gpa', 'score' => '1', 'explanation' => 'x'])->status());
        self::assertSame(403, $this->postWithCsrf('/admin/master/references', ['option_group' => 'g', 'code' => 'c', 'label' => 'l'])->status());
        self::assertSame(403, $this->postWithCsrf('/admin/master/grade-scales/item', ['letter' => 'A', 'upper_bound' => '64'])->status());

        // Dosen mengakses /admin/* dan /mahasiswa/* -> 403
        $this->actingAs((int) $dosen['id'], 'dosen');
        self::assertSame(403, $this->getRequest('/admin/dashboard')->status());
        self::assertSame(403, $this->getRequest('/mahasiswa/dashboard')->status());
    }

    /** SECURITY.md 11.2: Dosen A tidak dapat membuka, menyimpan, atau submit nilai mahasiswa milik Dosen B */
    public function test_dosen_cannot_access_unassigned_student_assessment(): void
    {
        $period = $this->createActivePeriod();
        $st = $this->createStudent('Mhs IDOR', 'mhsidor', 'mhsidor@ui.ac.id', (int) $period['id'], 'submitted');
        $dosenA = $this->createUser('Dosen A', 'dosena', 'dosena@ui.ac.id', ['dosen']);
        $dosenB = $this->createUser('Dosen B', 'dosenb', 'dosenb@ui.ac.id', ['dosen']);

        // Hanya Dosen B yang ditugaskan
        $this->app->make(AcademicService::class)->assignLecturer((int) $st['student']['id'], (int) $period['id'], (int) $dosenB['id'], null);

        // Login sebagai Dosen A -> semua endpoint penilaian mahasiswa tersebut harus 403 (menutup D2)
        $this->actingAs((int) $dosenA['id'], 'dosen');
        self::assertSame(403, $this->getRequest('/dosen/students/' . $st['student']['id'] . '/assessment')->status());
        self::assertSame(403, $this->getRequest('/dosen/students/' . $st['student']['id'] . '/courses/PROF')->status());
        self::assertSame(403, $this->postWithCsrf('/dosen/students/' . $st['student']['id'] . '/courses/PROF/draft', ['items' => []])->status());
        self::assertSame(403, $this->postWithCsrf('/dosen/students/' . $st['student']['id'] . '/assessment/submit')->status());
    }

    /** SECURITY.md 11.3: Payload SQLi pada pencarian, filter, dan sort tidak error 500 */
    public function test_sqli_payloads_in_search_filter_and_sort_are_safe(): void
    {
        $admin = $this->createUser('Admin SQLi', 'admsqli', 'admsqli@ui.ac.id', ['admin']);
        $this->actingAs((int) $admin['id'], 'admin');

        $payloads = [
            "' OR 1=1 --",
            '1; DROP TABLE users; --',
            "' UNION SELECT username, password FROM users --",
        ];

        foreach ($payloads as $p) {
            $resp = $this->getRequest('/admin/students', [
                'search' => $p,
                'sort' => 'name; DROP TABLE users',
                'dir' => 'DESC; --',
                'per_page' => '25',
            ]);
            self::assertSame(200, $resp->status());
            self::assertStringNotContainsString('SQLSTATE', $resp->content());
        }
    }

    /** SECURITY.md 11.4: Payload XSS di teks & Summernote bersih dan tidak tereksekusi */
    public function test_xss_payloads_are_sanitized_in_summernote_and_escaped_in_views(): void
    {
        $period = $this->createActivePeriod();
        $st = $this->createStudent('Mhs XSS', 'mhsxss', 'mhsxss@ui.ac.id', (int) $period['id']);
        $this->actingAs((int) $st['user']['id'], 'mahasiswa');

        $fairService = $this->app->make(FairService::class);
        $fairService->saveEntry('2.2', $st['student'], [
            'opinion_html' => '<p>Pendapat sah</p><script>alert("xss")</script><img src=x onerror=alert(1)><svg onload=alert(2)><a href="javascript:alert(3)">klik</a>',
        ]);

        $resp = $this->getRequest('/mahasiswa/fair/2.2');
        self::assertSame(200, $resp->status());
        self::assertStringNotContainsString('<script>alert', $resp->content());
        self::assertStringNotContainsString('onerror=', $resp->content());
        self::assertStringNotContainsString('onload=', $resp->content());
        self::assertStringNotContainsString('javascript:alert', $resp->content());

        // Verifikasi aset Summernote lokal (tanpa CDN) termuat kondisional hanya pada halaman ber-textarea
        $createForm = $this->getRequest('/mahasiswa/fair/2.2/create');
        self::assertSame(200, $createForm->status());
        self::assertStringContainsString('/assets/vendor/summernote/summernote-lite.min.css', $createForm->content());
        self::assertStringContainsString('/assets/vendor/jquery/jquery.min.js', $createForm->content());
        self::assertStringContainsString('/assets/vendor/summernote/summernote-lite.min.js', $createForm->content());
        self::assertStringContainsString('/assets/js/summernote-init', $createForm->content());

        // Halaman tanpa textarea (dashboard) tidak memuat beban Summernote (~308 KB hemat)
        $dashPage = $this->getRequest('/mahasiswa/dashboard');
        self::assertSame(200, $dashPage->status());
        self::assertStringNotContainsString('summernote-lite.min.js', $dashPage->content());

        // Verifikasi sanitasi Summernote pada form Admin (Jendela Registrasi) & Dosen (Catatan Revisi)
        $admin = $this->createUser('Admin XSS', 'admxss', 'admxss@ui.ac.id', ['admin']);
        $this->actingAs((int) $admin['id'], 'admin');
        $winResp = $this->postWithCsrf('/admin/registration-windows', [
            'academic_period_id' => (string) $period['id'],
            'track' => 'rpl',
            'opens_at' => '2026-08-01 08:00:00',
            'closes_at' => '2026-08-31 23:59:59',
            'message' => '<p><b>Pengumuman</b> <a href="https://eng.ui.ac.id">FT UI</a></p><script>alert(9)</script>',
        ]);
        self::assertSame(302, $winResp->status());
        $winPage = $this->getRequest('/admin/registration-windows');
        self::assertStringContainsString('<b>Pengumuman</b>', $winPage->content());
        self::assertStringContainsString('rel="noopener noreferrer"', $winPage->content());
        self::assertStringNotContainsString('<script>alert(9)', $winPage->content());

        // Pastikan seluruh <textarea> pada semua view memakai Summernote (data-rich-editor="1")
        $viewsRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'views';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsRoot));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/<textarea\b(?:<\?(?:php|=).*?\?>|[^>])*>/is', $src, $matches)) {
                foreach ($matches[0] as $tag) {
                    self::assertStringContainsString(
                        'data-rich-editor="1"',
                        $tag,
                        'Textarea tanpa Summernote ditemukan di ' . $file->getPathname() . ': ' . $tag
                    );
                }
            }
        }
    }

    /** SECURITY.md 11.5: Request POST tanpa token CSRF ditolak dengan 419 */
    public function test_post_without_csrf_token_returns_419(): void
    {
        $req = Request::create('POST', '/login', [], ['identifier' => 'a', 'password' => 'b']);
        $resp = $this->app->handle($req);
        self::assertSame(419, $resp->status());
    }

    /** SECURITY.md 11.6a: Proteksi file /files/{public_id} (anonim redirect, unauthorized 404, authorized 200 + noindex + sandbox) */
    public function test_file_controller_enforces_auth_policy_404_and_security_headers(): void
    {
        $period = $this->createActivePeriod();
        $st1 = $this->createStudent('Pemilik File', 'ownfile', 'ownfile@ui.ac.id', (int) $period['id']);
        $st2 = $this->createStudent('Orang Lain', 'otherfile', 'otherfile@ui.ac.id', (int) $period['id']);

        $pdfTmp = tempnam(sys_get_temp_dir(), 'secpdf');
        \assert($pdfTmp !== false);
        file_put_contents($pdfTmp, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");

        $storage = $this->app->make(PrivateStorage::class);
        $stored = $storage->storeEvidence(new UploadedFile($pdfTmp, 'ijazah.pdf', filesize($pdfTmp) ?: 0, UPLOAD_ERR_OK, true), (int) $st1['student']['id']);
        @unlink($pdfTmp);

        $this->app->make(FileRepository::class)->create([
            'public_id' => $stored['public_id'],
            'student_id' => (int) $st1['student']['id'],
            'entry_type' => 'fair_educations',
            'entry_id' => 1,
            'stored_path' => $stored['stored_path'],
            'original_name' => $stored['original_name'],
            'mime' => $stored['mime'],
            'size' => $stored['size'],
            'sha256' => $stored['sha256'],
            'uploaded_by' => (int) $st1['user']['id'],
        ]);

        // Anonim -> redirect login
        $anon = $this->getRequest('/files/' . $stored['public_id']);
        self::assertSame(302, $anon->status());
        self::assertSame('/login', $anon->header('Location'));

        // Mahasiswa lain -> 404 (bukan 403, agar keberadaan file tidak bocor)
        $this->actingAs((int) $st2['user']['id'], 'mahasiswa');
        $other = $this->getRequest('/files/' . $stored['public_id']);
        self::assertSame(404, $other->status());

        // Pemilik -> 200 dengan header keamanan lengkap
        $this->actingAs((int) $st1['user']['id'], 'mahasiswa');
        $owner = $this->getRequest('/files/' . $stored['public_id']);
        self::assertSame(200, $owner->status());
        self::assertStringContainsString('noindex', (string) $owner->header('X-Robots-Tag'));
        self::assertStringContainsString('sandbox', (string) $owner->header('Content-Security-Policy'));
        self::assertSame('nosniff', $owner->header('X-Content-Type-Options'));

        $storage->delete($stored['stored_path']);
    }

    /** SECURITY.md 11.6b: .gitignore, .htaccess storage/root, dan admin:create tolak web SAPI & password lemah */
    public function test_gitignore_htaccess_and_admin_create_hardening(): void
    {
        $root = dirname(__DIR__, 2);
        $gitignore = (string) file_get_contents($root . '/.gitignore');
        self::assertStringContainsString('.env', $gitignore);
        self::assertStringContainsString('storage/private/**', $gitignore);
        self::assertStringContainsString('*.sql', $gitignore);
        self::assertStringContainsString('!database/migrations/*.sql', $gitignore);
        self::assertStringContainsString('vendor/', $gitignore);

        self::assertFileExists($root . '/.htaccess');
        self::assertFileExists($root . '/storage/.htaccess');
        self::assertStringContainsString('Require all denied', (string) file_get_contents($root . '/storage/.htaccess'));
        self::assertStringContainsString('php_flag engine off', (string) file_get_contents($root . '/storage/.htaccess'));

        // admin:create menolak SAPI non-cli
        $webCreator = new AdminCreator($this->db, $this->app->make(Hasher::class), new Clock(), 'apache2handler');
        try {
            $webCreator->create('Hack', 'hackadm', 'hack@ui.ac.id', 'PasswordKuat123!');
            self::fail('admin:create harus menolak dijalankan lewat web.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('CLI', $e->getMessage());
        }

        // admin:create menolak password lemah (< 10 karakter)
        $cliCreator = new AdminCreator($this->db, $this->app->make(Hasher::class), new Clock(), 'cli');
        try {
            $cliCreator->create('Weak', 'weakadm', 'weak@ui.ac.id', '123456', true);
            self::fail('admin:create harus menolak password lemah.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('10 karakter', $e->getMessage());
        }
    }

    /** SECURITY.md 11.7: Login tanpa captcha lokal valid ditolak, endpoint /captcha menghasilkan PNG, & rate limit aktif setelah 5 kali gagal */
    public function test_local_captcha_rejection_and_login_rate_limiting(): void
    {
        $this->createUser('User RL', 'userrl', 'userrl@ui.ac.id', ['mahasiswa'], 'active', 'PasswordKuat123!');

        // Endpoint /captcha menghasilkan gambar PNG dengan no-store dan tanpa pihak ketiga di CSP
        $imgResp = $this->getRequest('/captcha');
        self::assertSame(200, $imgResp->status());
        self::assertSame('image/png', $imgResp->header('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1A\n", $imgResp->content());
        self::assertStringNotContainsString('cloudflare', (string) $imgResp->header('Content-Security-Policy'));

        $captcha = $this->app->make(Captcha::class);
        $captcha->generate();

        // Captcha salah -> 422
        $badCaptcha = $this->postWithCsrf('/login', [
            'identifier' => 'userrl',
            'password' => 'PasswordKuat123!',
            'captcha' => 'SALAH1',
        ], ['Accept' => 'application/json']);
        self::assertSame(422, $badCaptcha->status());

        // Captcha valid, password salah 4 kali lagi (total 5) -> percobaan ke-6 kena 429
        for ($i = 0; $i < 4; $i++) {
            $code = $captcha->generate();
            $this->postWithCsrf('/login', [
                'identifier' => 'userrl',
                'password' => 'SalahTerus123!',
                'captcha' => $code,
            ], ['Accept' => 'application/json']);
        }
        $code6 = $captcha->generate();
        $locked = $this->postWithCsrf('/login', [
            'identifier' => 'userrl',
            'password' => 'PasswordKuat123!',
            'captcha' => $code6,
        ], ['Accept' => 'application/json']);
        self::assertSame(429, $locked->status());
    }

    /** SECURITY.md 11.8: Manipulasi T/rata-rata dari browser diabaikan server */
    public function test_browser_manipulated_t_score_is_ignored_by_server(): void
    {
        $period = $this->createActivePeriod();
        $st = $this->createStudent('Mhs Tamper', 'mhstamper', 'mhstamper@ui.ac.id', (int) $period['id'], 'submitted');
        $dosen = $this->createUser('Dosen Tamper', 'dosentamper', 'dosentamper@ui.ac.id', ['dosen']);
        $this->app->make(AcademicService::class)->assignLecturer((int) $st['student']['id'], (int) $period['id'], (int) $dosen['id'], null);

        $refs = $this->app->make(ReferenceRepository::class);
        $compId = 0;
        foreach ($refs->allCompetencies() as $c) {
            if ((string) $c['code'] === 'W.1.1.1') {
                $compId = (int) $c['id'];
                break;
            }
        }
        self::assertGreaterThan(0, $compId);
        $orgId = $this->app->make(FairService::class)->saveEntry('1.3', $st['student'], [
            'name' => 'PII', 'org_type_code' => 'pii', 'start_year' => 2021, 'duration_code' => 'sd5',
            'position_code' => 'anggota', 'org_level_code' => 'lokal', 'scope_code' => 'aso',
        ], [$compId]);

        $this->actingAs((int) $dosen['id'], 'dosen');
        // Kirim P=3, Q=2, R=1 (seharusnya T=6), tetapi browser mencoba menyisipkan t=64 dan avg_t=64
        $resp = $this->postWithCsrf('/dosen/students/' . $st['student']['id'] . '/courses/PROF/draft', [
            'items' => [[
                'entry_type' => 'fair_organizations',
                'entry_id' => $orgId,
                'p' => 3,
                'q' => 2,
                'r' => 1,
                't' => 64,
                'avg_t' => 64,
            ]],
        ], ['Accept' => 'application/json']);

        self::assertSame(200, $resp->status());
        $json = json_decode($resp->content(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(6, $json['saved']['fair_organizations:' . $orgId]);
        self::assertSame(6.0, (float) $json['avg_t']);
    }

    /** SECURITY.md 5: Semua output <?= di views/ wajib menggunakan helper escape aman */
    public function test_all_views_use_escaped_output_helpers_only(): void
    {
        $viewsDir = dirname(__DIR__, 2) . '/views';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir));
        $violations = [];

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/<\?=(?!\s*(?:e|sanitized_html|csrf_field|method_field|vite|partial|__|json_attr)\s*\()([^?\n]+)/', $content, $matches)) {
                foreach ($matches[0] as $m) {
                    $violations[] = basename($file->getPathname()) . ': ' . trim($m);
                }
            }
        }

        self::assertSame([], $violations, 'Ditemukan output tidak di-escape di views/: ' . implode(', ', $violations));
    }

    /** Idle timeout 30 menit: sesi mahasiswa, dosen, dan admin hancur dan kembali ke /login */
    public function test_session_destroys_and_redirects_to_login_after_30_minutes_idle_for_all_roles(): void
    {
        $period = $this->createActivePeriod();
        $mhs = $this->createStudent('Mhs Idle', 'mhsidle', 'mhsidle@ui.ac.id', (int) $period['id']);
        $dosen = $this->createUser('Dosen Idle', 'dosenidle', 'dosenidle@ui.ac.id', ['dosen']);
        $admin = $this->createUser('Admin Idle', 'adminidle', 'adminidle@ui.ac.id', ['admin']);

        $clock = $this->app->make(Clock::class);
        $auth = $this->app->make(\Core\Auth\Auth::class);

        $cases = [
            [(int) $mhs['user']['id'], 'mahasiswa', '/mahasiswa/dashboard'],
            [(int) $dosen['id'], 'dosen', '/dosen/dashboard'],
            [(int) $admin['id'], 'admin', '/admin/dashboard'],
        ];

        $t0 = new \DateTimeImmutable('2026-12-04 10:00:00', new \DateTimeZone('Asia/Jakarta'));

        try {
            foreach ($cases as [$uid, $role, $path]) {
                $clock->freeze($t0);
                $this->actingAs($uid, $role);

                // Aktivitas awal: halaman dapat dibuka dan memuat atribut idle timeout 1800 detik
                $ok1 = $this->getRequest($path);
                self::assertSame(200, $ok1->status());
                self::assertStringContainsString('data-idle-timeout="1800"', $ok1->content());

                // 29 menit kemudian masih aktif (dan memperbarui _last_activity)
                $clock->freeze($t0->modify('+29 minutes'));
                $ok2 = $this->getRequest($path);
                self::assertSame(200, $ok2->status());
                self::assertTrue($auth->check());

                // 30 menit tidak aktif sejak aktivitas terakhir -> sesi hancur & redirect ke /login
                $clock->freeze($t0->modify('+59 minutes'));
                $expired = $this->getRequest($path);
                self::assertSame(302, $expired->status());
                self::assertSame('/login', $expired->header('Location'));
                self::assertFalse($auth->check());

                // Halaman /login menampilkan pesan sesi berakhir 30 menit
                $loginPage = $this->getRequest('/login');
                self::assertSame(200, $loginPage->status());
                self::assertStringContainsString('30 menit', $loginPage->content());
            }
        } finally {
            $clock->freeze(null);
        }
    }
}
