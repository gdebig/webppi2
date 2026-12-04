<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Role;
use App\Repositories\AcademicPeriodRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Mail\MailerInterface;
use Core\Security\Captcha;
use Core\Security\Csrf;
use Core\Security\Hasher;
use Core\Security\RateLimiter;
use Core\Support\Clock;
use Core\Support\Str;

final class AuthService
{
    public function __construct(
        private readonly Connection $db,
        private readonly UserRepository $users,
        private readonly StudentRepository $students,
        private readonly AcademicPeriodRepository $periods,
        private readonly SettingRepository $settings,
        private readonly Auth $auth,
        private readonly Csrf $csrf,
        private readonly Hasher $hasher,
        private readonly RateLimiter $rateLimiter,
        private readonly Captcha $captcha,
        private readonly MailerInterface $mailer,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
        private readonly string $appUrl,
    ) {
    }

    /**
     * @return array{ok: bool, error?: string, redirect?: string, status_code?: int}
     */
    public function attemptLogin(
        string $identifier,
        string $password,
        ?string $captchaAnswer,
        string $ip,
        string $userAgent,
    ): array {
        $rateKey = 'login:' . strtolower(trim($identifier)) . ':' . $ip;
        if ($this->rateLimiter->tooManyAttempts($rateKey, 5)) {
            $minutes = max(1, (int) ceil($this->rateLimiter->availableIn($rateKey) / 60));

            return [
                'ok' => false,
                'status_code' => 429,
                'error' => 'Terlalu banyak percobaan login. Silakan coba lagi dalam ' . $minutes . ' menit.',
            ];
        }

        if (!$this->captcha->verify($captchaAnswer)) {
            $this->rateLimiter->hit($rateKey, 60, 5, 900);

            return [
                'ok' => false,
                'status_code' => 422,
                'error' => 'Kode keamanan (captcha) salah atau kedaluwarsa. Silakan coba lagi.',
            ];
        }

        $user = $this->users->findByUsernameOrEmail($identifier);
        if ($user === null || !$this->hasher->verify($password, (string) $user['password'])) {
            $this->rateLimiter->hit($rateKey, 60, 5, 900);
            $this->audit->log(
                'auth.login_failed',
                'users',
                $user !== null ? (int) $user['id'] : null,
                null,
                ['identifier' => $identifier],
                $ip,
                $userAgent
            );

            return [
                'ok' => false,
                'status_code' => 401,
                'error' => 'Username atau password salah.',
            ];
        }

        // Kredensial valid -> periksa status akun dengan pesan spesifik (SECURITY.md 2 & FR-AUTH-03)
        $status = (string) $user['status'];
        if ($status === 'pending') {
            return ['ok' => false, 'status_code' => 403, 'error' => 'Akun Anda belum dikonfirmasi oleh Admin.'];
        }
        if ($status === 'rejected') {
            return ['ok' => false, 'status_code' => 403, 'error' => 'Pendaftaran Anda tidak diterima.'];
        }
        if ($status === 'inactive') {
            return ['ok' => false, 'status_code' => 403, 'error' => 'Akun Anda tidak aktif. Hubungi Admin prodi.'];
        }

        // Rehash bcrypt lama ke Argon2id otomatis saat login (SECURITY.md 2)
        if ($this->hasher->needsRehash((string) $user['password'])) {
            $this->users->update((int) $user['id'], ['password' => $this->hasher->hash($password)]);
        }

        /** @var list<string> $roles */
        $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
        $initialRole = $this->pickInitialRole($roles);
        if ($initialRole === null) {
            return ['ok' => false, 'status_code' => 403, 'error' => 'Akun Anda belum memiliki peran aktif.'];
        }

        $this->rateLimiter->clear($rateKey);
        $this->auth->login((int) $user['id'], $initialRole->value);
        $this->csrf->rotate();

        $this->audit->log(
            'auth.login_success',
            'users',
            (int) $user['id'],
            null,
            ['role' => $initialRole->value],
            $ip,
            $userAgent
        );

        $redirect = (int) ($user['must_change_password'] ?? 0) === 1
            ? '/account/password'
            : $initialRole->dashboardPath();

        return ['ok' => true, 'redirect' => $redirect];
    }

    public function logout(string $ip, string $userAgent): void
    {
        $userId = $this->auth->id();
        $actorId = $this->auth->actorId();
        $this->audit->log('auth.logout', 'users', $userId, null, null, $ip, $userAgent, $userId, $actorId);
        $this->auth->logout();
    }

    /**
     * Registrasi calon peserta (FR-AUTH-01, FR-AUTH-02, rate limit 3 akun/IP/jam).
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, error?: string, status_code?: int, user_id?: int}
     */
    public function registerCandidate(array $data, ?string $captchaAnswer, string $ip, string $userAgent): array
    {
        $rateKey = 'register:' . $ip;
        if ($this->rateLimiter->tooManyAttempts($rateKey, 3)) {
            return ['ok' => false, 'status_code' => 429, 'error' => 'Terlalu banyak pendaftaran dari alamat IP ini. Coba lagi nanti.'];
        }

        if (!$this->captcha->verify($captchaAnswer)) {
            return ['ok' => false, 'status_code' => 422, 'error' => 'Kode keamanan (captcha) salah atau kedaluwarsa. Silakan coba lagi.'];
        }

        $track = (string) ($data['track'] ?? 'rpl');
        $window = $this->periods->findOpenRegistrationWindow($track);
        if ($window === null) {
            $next = $this->periods->findNextRegistrationWindow();
            $msg = $next !== null
                ? 'Registrasi belum dibuka. Registrasi berikutnya: ' . (string) $next['opens_at'] . '.'
                : 'Registrasi belum dibuka. Belum ada jadwal registrasi berikutnya.';

            return ['ok' => false, 'status_code' => 403, 'error' => $msg];
        }

        if ($window['quota'] !== null) {
            $currentCount = $this->students->countInPeriod((int) $window['academic_period_id'], $track);
            if ($currentCount >= (int) $window['quota']) {
                return ['ok' => false, 'status_code' => 403, 'error' => 'Kuota registrasi untuk periode ini telah terpenuhi.'];
            }
        }

        $hibp = $this->settings->getBool('security.hibp_enabled', true);
        $pwErrors = $this->hasher->validatePolicy((string) $data['password'], $hibp);
        if ($pwErrors !== []) {
            return ['ok' => false, 'status_code' => 422, 'error' => implode(' ', $pwErrors)];
        }

        $this->rateLimiter->hit($rateKey, 3600, 3, 0);

        $userId = $this->db->transaction(function () use ($data, $window, $track): int {
            $email = strtolower(trim((string) $data['email']));
            $username = trim((string) ($data['username'] ?? $email));

            $uid = $this->users->create([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'username' => $username,
                'password' => $this->hasher->hash((string) $data['password']),
                'npm' => $data['npm'] ?? null,
                'registration_number' => $data['registration_number'] ?? null,
                'phone' => $data['phone'] ?? null,
                'status' => 'pending',
            ]);
            $this->users->attachRole($uid, Role::Calon->value);

            $cohortYear = (int) substr((string) $window['academic_year'], 0, 4);
            $this->students->create([
                'user_id' => $uid,
                'cohort_year' => $cohortYear > 2000 ? $cohortYear : (int) $this->clock->now()->format('Y'),
                'track' => $track,
                'admitted_period_id' => (int) $window['academic_period_id'],
                'fair_status' => 'draft',
            ]);

            $token = Str::randomHex(32);
            $this->users->createToken($uid, 'activation', $token, 60);

            $link = rtrim($this->appUrl, '/') . '/activate?token=' . urlencode($token);
            $this->mailer->send(
                $email,
                (string) $data['name'],
                'Aktivasi Akun FAIR2 PPI FT UI',
                '<p>Halo ' . e((string) $data['name']) . ',</p><p>Silakan klik tautan berikut untuk memverifikasi email akun Anda (berlaku 60 menit):</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>',
                "Aktivasi akun FAIR2: {$link}"
            );

            return $uid;
        });

        $this->audit->log('auth.registered', 'users', $userId, null, ['track' => $track], $ip, $userAgent, $userId, $userId);

        return ['ok' => true, 'user_id' => $userId];
    }

    /**
     * Memproses tautan aktivasi akun bertoken sekali pakai (FR-AUTH-04).
     */
    public function activateWithToken(string $plainToken, ?string $newPassword = null): bool
    {
        $row = $this->users->findValidToken('activation', $plainToken);
        if ($row === null) {
            return false;
        }

        $userId = (int) $row['user_id'];
        $update = ['email_verified_at' => $this->clock->nowSql()];
        if ($newPassword !== null && $newPassword !== '') {
            $hibp = $this->settings->getBool('security.hibp_enabled', true);
            $pwErrors = $this->hasher->validatePolicy($newPassword, $hibp);
            if ($pwErrors !== []) {
                return false;
            }
            $update['password'] = $this->hasher->hash($newPassword);
            $update['must_change_password'] = 0;
        }

        $this->db->transaction(function () use ($userId, $row, $update): void {
            $this->users->update($userId, $update);
            $this->users->markTokenUsed((int) $row['id']);
        });

        return true;
    }

    /**
     * Meminta tautan reset password (rate limit 3/jam/email + Turnstile).
     *
     * @return array{ok: bool, error?: string, status_code?: int}
     */
    public function requestPasswordReset(string $email, ?string $captchaAnswer, string $ip): array
    {
        $normalized = strtolower(trim($email));
        $rateKey = 'pwreset:' . $normalized;
        if ($this->rateLimiter->tooManyAttempts($rateKey, 3)) {
            return ['ok' => false, 'status_code' => 429, 'error' => 'Terlalu banyak permintaan reset password. Coba lagi dalam 1 jam.'];
        }

        if (!$this->captcha->verify($captchaAnswer)) {
            return ['ok' => false, 'status_code' => 422, 'error' => 'Kode keamanan (captcha) salah atau kedaluwarsa.'];
        }

        $this->rateLimiter->hit($rateKey, 3600, 3, 0);

        $user = $this->users->findByUsernameOrEmail($normalized);
        if ($user !== null && (string) $user['status'] === 'active') {
            $token = Str::randomHex(32);
            $this->users->createToken((int) $user['id'], 'password_reset', $token, 60);
            $link = rtrim($this->appUrl, '/') . '/reset-password?token=' . urlencode($token);
            $this->mailer->send(
                (string) $user['email'],
                (string) $user['name'],
                'Atur Ulang Password FAIR2 PPI FT UI',
                '<p>Klik tautan berikut untuk mengatur ulang password (berlaku 60 menit):</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>',
                "Reset password: {$link}"
            );
        }

        return ['ok' => true];
    }

    public function resetPasswordWithToken(string $plainToken, string $newPassword, string $ip, string $userAgent): bool
    {
        $row = $this->users->findValidToken('password_reset', $plainToken);
        if ($row === null) {
            return false;
        }

        $hibp = $this->settings->getBool('security.hibp_enabled', true);
        if ($this->hasher->validatePolicy($newPassword, $hibp) !== []) {
            return false;
        }

        $userId = (int) $row['user_id'];
        $this->db->transaction(function () use ($userId, $row, $newPassword): void {
            $this->users->update($userId, [
                'password' => $this->hasher->hash($newPassword),
                'must_change_password' => 0,
            ]);
            $this->users->markTokenUsed((int) $row['id']);
        });

        $this->audit->log('auth.password_reset', 'users', $userId, null, null, $ip, $userAgent, $userId, $userId);

        return true;
    }

    /**
     * Memetakan login SSO UI ke akun lokal berdasarkan email atau NIP (FR-AUTH-05).
     * Tidak pernah membuat akun dengan peran tinggi secara otomatis (SECURITY.md 2).
     *
     * @return array{ok: bool, error?: string, redirect?: string}
     */
    public function loginFromSso(string $email, ?string $nip, string $ssoId, string $ip, string $userAgent): array
    {
        $user = $this->users->findByEmailOrNip($email, $nip);
        if ($user === null || (string) $user['status'] !== 'active') {
            return ['ok' => false, 'error' => 'Akun SSO UI belum terdaftar atau tidak aktif di FAIR2. Hubungi Admin prodi.'];
        }

        /** @var list<string> $roles */
        $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
        $role = $this->pickInitialRole($roles);
        if ($role === null) {
            return ['ok' => false, 'error' => 'Akun SSO UI tidak memiliki peran aktif.'];
        }

        if (($user['sso_id'] ?? '') !== $ssoId) {
            $this->users->update((int) $user['id'], ['sso_id' => $ssoId]);
        }

        $this->auth->login((int) $user['id'], $role->value);
        $this->csrf->rotate();
        $this->audit->log('auth.sso_login', 'users', (int) $user['id'], null, ['role' => $role->value], $ip, $userAgent);

        return ['ok' => true, 'redirect' => $role->dashboardPath()];
    }

    /**
     * @param list<string> $roleSlugs
     */
    private function pickInitialRole(array $roleSlugs): ?Role
    {
        $priority = [
            Role::SuperAdmin,
            Role::Admin,
            Role::AdminPii,
            Role::Dosen,
            Role::Mahasiswa,
        ];

        foreach ($priority as $candidate) {
            if (in_array($candidate->value, $roleSlugs, true)) {
                return $candidate;
            }
        }

        return null;
    }
}
