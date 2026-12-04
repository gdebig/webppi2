<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use Core\Database\QueryBuilder;
use Core\Http\Client\FakeHttpClient;
use Core\Http\Client\HttpResponse;
use Core\Http\HttpException;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\UploadedFile;
use Core\Log\Logger;
use Core\Routing\Router;
use Core\Security\Captcha;
use Core\Security\Crypto;
use Core\Security\Csrf;
use Core\Security\Hasher;
use Core\Security\HtmlSanitizer;
use Core\Security\RateLimiter;
use Core\Security\Turnstile;
use Core\Session\SessionManager;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;
use Core\Support\Paginator;
use Core\Support\Str;
use Core\Validation\ValidationException;
use Core\Validation\Validator;
use Tests\Support\TestCase;

final class CoreFrameworkTest extends TestCase
{
    public function test_router_matches_typed_params_and_rejects_invalid_types_or_methods(): void
    {
        $router = new Router();
        $router->group(['public' => true], static function (Router $r): void {
            $r->get('/items/{id:int}', static fn (): Response => new Response('ok'))->name('items.show');
            $r->post('/items', static fn (): Response => new Response('created', 201));
        });

        $matched = $router->match('GET', '/items/42');
        self::assertSame('42', $matched['params']['id']);
        self::assertSame('/items/42', $router->url('items.show', ['id' => 42]));

        try {
            $router->match('GET', '/items/abc');
            self::fail('Harusnya melempar 404 untuk tipe int tidak cocok.');
        } catch (HttpException $e) {
            self::assertSame(404, $e->statusCode());
        }

        try {
            $router->match('DELETE', '/items/42');
            self::fail('Harusnya melempar 405 untuk metode tidak diizinkan.');
        } catch (HttpException $e) {
            self::assertSame(405, $e->statusCode());
        }
    }

    public function test_router_assert_protected_routes_rejects_unauthenticated_non_public_route(): void
    {
        $router = new Router();
        $router->get('/secret', static fn (): Response => new Response('oops'));

        $this->expectException(\RuntimeException::class);
        $router->assertProtectedRoutes();
    }

    public function test_redirect_response_blocks_open_redirects(): void
    {
        self::assertSame('/', (new RedirectResponse('https://evil.example/phish'))->targetUrl());
        self::assertSame('/', (new RedirectResponse('//evil.example/phish'))->targetUrl());
        self::assertSame('/', (new RedirectResponse("/ok\r\nSet-Cookie: bad=1"))->targetUrl());
        self::assertSame('/mahasiswa/dashboard', (new RedirectResponse('/mahasiswa/dashboard'))->targetUrl());
    }

    public function test_request_method_override_only_allows_put_patch_delete_from_post(): void
    {
        $r1 = Request::create('POST', '/x', [], ['_method' => 'DELETE']);
        self::assertSame('DELETE', $r1->method());

        $r2 = Request::create('GET', '/x', ['_method' => 'DELETE']);
        self::assertSame('GET', $r2->method());
    }

    public function test_query_builder_rejects_unsafe_identifiers_and_binds_parameters(): void
    {
        $qb = new QueryBuilder($this->db);
        $sql = $qb->from('users')
            ->select(['id', 'name'])
            ->where('status', '=', 'active')
            ->whereSearch(['name', 'email'], "admin' OR 1=1 --")
            ->orderBy('id', 'DESC')
            ->limit(10)
            ->toSql();

        self::assertStringContainsString('WHERE `status` = ? AND (`name` LIKE ? ESCAPE \'\\\\\' OR `email` LIKE ? ESCAPE \'\\\\\')', $sql);
        self::assertCount(3, $qb->getBindings());

        $this->expectException(\InvalidArgumentException::class);
        (new QueryBuilder($this->db))->from('users; DROP TABLE users;--');
    }

    public function test_validator_returns_allowlisted_fields_only(): void
    {
        $validator = new Validator($this->db);
        $clean = $validator->validate(
            ['name' => '  Andi  ', 'email' => 'andi@ui.ac.id', 'is_admin' => 1, 'score' => '3'],
            ['name' => 'required|string|max:50', 'email' => 'required|email', 'score' => 'required|int|between:1,4']
        );

        self::assertSame(['name' => 'Andi', 'email' => 'andi@ui.ac.id', 'score' => 3], $clean);
        self::assertArrayNotHasKey('is_admin', $clean);

        $this->expectException(ValidationException::class);
        $validator->validate(['score' => '99'], ['score' => 'required|int|between:1,4']);
    }

    public function test_csrf_verify_and_rotate(): void
    {
        $session = new SessionManager(null, new Clock(), '__Host-test', false, 3600, true);
        $csrf = new Csrf($session);
        $t1 = $csrf->token();
        self::assertTrue($csrf->verify($t1));
        self::assertFalse($csrf->verify('salah'));

        $t2 = $csrf->rotate();
        self::assertNotSame($t1, $t2);
        self::assertFalse($csrf->verify($t1));
        self::assertTrue($csrf->verify($t2));
    }

    public function test_hasher_argon2id_bcrypt_rehash_and_hibp_check(): void
    {
        $http = new FakeHttpClient();
        $pwnedPass = 'PwnedPassword123!';
        $sha1 = strtoupper(sha1($pwnedPass));
        $http->fake('api.pwnedpasswords.com/range/' . substr($sha1, 0, 5), new HttpResponse(200, substr($sha1, 5) . ':42'));

        $hasher = new Hasher($http, true);
        $hash = $hasher->hash('RahasiaSuperKuat2026!');
        self::assertTrue($hasher->verify('RahasiaSuperKuat2026!', $hash));
        self::assertFalse($hasher->needsRehash($hash));

        // Legacy bcrypt hash harus terverifikasi dan ditandai perlu rehash ke Argon2id
        $legacyHash = password_hash('LegacyPass123!', PASSWORD_BCRYPT);
        self::assertTrue($hasher->verify('LegacyPass123!', $legacyHash));
        self::assertTrue($hasher->needsRehash($legacyHash));

        self::assertNotEmpty($hasher->validatePolicy('pendek'));
        self::assertNotEmpty($hasher->validatePolicy($pwnedPass, true));
        self::assertSame([], $hasher->validatePolicy('PasswordBaruAman2026!', true));
    }

    public function test_local_captcha_renders_png_verifies_once_and_expires(): void
    {
        $clock = new Clock();
        $clock->freeze(new \DateTimeImmutable('2026-12-03 10:00:00'));
        $session = new SessionManager(null, $clock, '__Host-test', false, 3600, true);
        $captcha = new Captcha($session, $clock);

        $png = $captcha->renderPng();
        self::assertStringStartsWith("\x89PNG\r\n\x1A\n", $png);

        $code = $captcha->generate();
        self::assertSame(6, strlen($code));
        // Verifikasi case-insensitive berhasil sekali
        self::assertTrue($captcha->verify(strtolower($code)));
        // Anti-replay: pemakaian ulang kode yang sama harus gagal
        self::assertFalse($captcha->verify($code));

        // Kedaluwarsa setelah > 5 menit
        $code2 = $captcha->generate();
        $clock->freeze(new \DateTimeImmutable('2026-12-03 10:06:00'));
        self::assertFalse($captcha->verify($code2));
    }

    public function test_turnstile_fails_closed_on_invalid_or_network_error(): void
    {
        $http = new FakeHttpClient();
        $http->fake('challenges.cloudflare.com', new HttpResponse(200, '{"success":false}'));
        $ts = new Turnstile($http, 'site', 'secret');

        self::assertFalse($ts->verify('', '127.0.0.1'));
        self::assertFalse($ts->verify('bad-token', '127.0.0.1'));

        $http->fake('challenges.cloudflare.com', new HttpResponse(200, '{"success":true}'));
        self::assertTrue($ts->verify('good-token', '127.0.0.1'));
    }

    public function test_rate_limiter_locks_after_max_attempts(): void
    {
        $clock = new Clock();
        $rl = new RateLimiter($this->db, $clock);
        $key = 'unit-rl-' . Str::uuid4();

        for ($i = 1; $i <= 5; $i++) {
            self::assertFalse($rl->tooManyAttempts($key, 5));
            $rl->hit($key, 60, 5, 900);
        }
        self::assertTrue($rl->tooManyAttempts($key, 5));
        self::assertGreaterThan(60, $rl->availableIn($key));
        $rl->clear($key);
        self::assertFalse($rl->tooManyAttempts($key, 5));
    }

    public function test_html_sanitizer_strips_xss_and_adds_noopener(): void
    {
        $sanitizer = new HtmlSanitizer();
        $dirty = '<p>Halo <b>Insinyur</b></p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">bad</a><a href="https://ui.ac.id">UI</a>';
        $res = $sanitizer->sanitize($dirty);

        self::assertStringNotContainsString('<script', $res['html']);
        self::assertStringNotContainsString('onerror', $res['html']);
        self::assertStringNotContainsString('javascript:', $res['html']);
        self::assertStringNotContainsString('<img', $res['html']);
        self::assertStringContainsString('rel="noopener noreferrer"', $res['html']);
        self::assertStringContainsString('Halo Insinyur', $res['text']);
    }

    public function test_crypto_encrypt_decrypt_and_logger_redaction(): void
    {
        $key = Crypto::generateKey();
        $crypto = new Crypto($key);
        $enc = $crypto->encrypt('data rahasia');
        self::assertSame('data rahasia', $crypto->decrypt($enc));

        $logger = new Logger($this->app->basePath('storage/logs'), new Clock());
        $redacted = $logger->redact(['username' => 'budi', 'password' => 'rahasia', 'nested' => ['api_secret' => 'xyz']]);
        self::assertSame('budi', $redacted['username']);
        self::assertSame('[REDACTED]', $redacted['password']);
        self::assertSame('[REDACTED]', $redacted['nested']['api_secret']);
    }

    public function test_private_storage_validates_files_and_prevents_traversal(): void
    {
        $storage = new PrivateStorage(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fair2_test_priv_' . Str::randomHex(4));

        // PDF valid
        $validPdf = tempnam(sys_get_temp_dir(), 'pdf');
        \assert($validPdf !== false);
        file_put_contents($validPdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $stored = $storage->storeEvidence(new UploadedFile($validPdf, 'sertifikat.pdf', filesize($validPdf) ?: 0, UPLOAD_ERR_OK, true), 10, 2048);
        self::assertStringStartsWith('fair/10/', $stored['stored_path']);
        self::assertStringNotContainsString('.pdf', $stored['stored_path']);
        self::assertNotNull($storage->resolveSafePath($stored['stored_path']));
        self::assertNull($storage->resolveSafePath('../../.env'));
        @unlink($validPdf);

        // PDF dengan /JavaScript ditolak
        $jsPdf = tempnam(sys_get_temp_dir(), 'jspdf');
        \assert($jsPdf !== false);
        file_put_contents($jsPdf, "%PDF-1.4\n/JavaScript (app.alert(1))\n%%EOF");
        try {
            $storage->storeEvidence(new UploadedFile($jsPdf, 'evil.pdf', filesize($jsPdf) ?: 0, UPLOAD_ERR_OK, true), 10, 2048);
            self::fail('PDF ber-JavaScript harus ditolak.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('berbahaya', $e->getMessage());
        } finally {
            @unlink($jsPdf);
        }

        // File PHP disamarkan menjadi .pdf ditolak
        $phpFake = tempnam(sys_get_temp_dir(), 'phpfake');
        \assert($phpFake !== false);
        file_put_contents($phpFake, '<?php echo "pwned"; ?>');
        try {
            $storage->storeEvidence(new UploadedFile($phpFake, 'shell.pdf', filesize($phpFake) ?: 0, UPLOAD_ERR_OK, true), 10, 2048);
            self::fail('File PHP disamarkan menjadi .pdf harus ditolak.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('tidak diizinkan', $e->getMessage());
        } finally {
            @unlink($phpFake);
        }

        $storage->delete($stored['stored_path']);
    }

    public function test_paginator_calculations_and_escape_helper(): void
    {
        $pag = new Paginator([['id' => 1], ['id' => 2]], 52, 25, 2);
        self::assertSame(3, $pag->lastPage());
        self::assertSame(26, $pag->from());
        self::assertSame(50, $pag->to());
        self::assertTrue($pag->hasMorePages());
        self::assertSame('&lt;script&gt;&quot;&#039;', e('<script>"\''));
    }
}
