<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Enums\Role;
use App\Repositories\SettingRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthService;
use App\Validation\AuthRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Hasher;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class PasswordController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AuthService $authService,
        private readonly UserRepository $users,
        private readonly SettingRepository $settings,
        private readonly Hasher $hasher,
        private readonly AuditLogger $audit,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function showForgot(Request $request): Response
    {
        return $this->view('auth/forgot-password', [
            'title' => 'Lupa Password',
        ]);
    }

    public function sendReset(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::forgotPassword());
        $result = $this->authService->requestPasswordReset(
            (string) $data['email'],
            is_string($data['captcha'] ?? null) ? $data['captcha'] : null,
            $request->ip()
        );

        if (!$result['ok']) {
            $this->flash->error((string) ($result['error'] ?? 'Permintaan gagal.'));

            return $this->redirect('/forgot-password');
        }

        $this->flash->success(__('auth.password_reset_sent'));

        return $this->redirect('/login');
    }

    public function showReset(Request $request): Response
    {
        $token = is_string($request->query('token')) ? $request->query('token') : '';

        return $this->view('auth/reset-password', [
            'title' => 'Atur Ulang Password',
            'token' => $token,
        ]);
    }

    public function reset(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::resetPassword());
        $ok = $this->authService->resetPasswordWithToken(
            (string) $data['token'],
            (string) $data['password'],
            $request->ip(),
            $request->userAgent()
        );

        if (!$ok) {
            $this->flash->error('Token atur ulang tidak valid, sudah kedaluwarsa, atau password tidak memenuhi ketentuan.');

            return $this->redirect('/forgot-password');
        }

        $this->flash->success(__('auth.password_reset_success'));

        return $this->redirect('/login');
    }

    public function showChange(Request $request): Response
    {
        return $this->view('auth/change-password', [
            'title' => 'Ubah Password',
        ]);
    }

    public function change(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::changePassword());
        $user = $this->auth->user();
        if ($user === null) {
            return $this->redirect('/login');
        }

        if (!$this->hasher->verify((string) $data['current_password'], (string) $user['password'])) {
            $this->flash->error('Password saat ini tidak sesuai.');

            return $this->redirect('/account/password');
        }

        $hibp = $this->settings->getBool('security.hibp_enabled', true);
        $pwErrors = $this->hasher->validatePolicy((string) $data['password'], $hibp);
        if ($pwErrors !== []) {
            $this->flash->error(implode(' ', $pwErrors));

            return $this->redirect('/account/password');
        }

        $this->users->update((int) $user['id'], [
            'password' => $this->hasher->hash((string) $data['password']),
            'must_change_password' => 0,
        ]);
        $this->audit->log('auth.password_changed', 'users', (int) $user['id'], null, null, $request->ip(), $request->userAgent());
        $this->flash->success('Password berhasil diubah.');

        $role = Role::tryFrom((string) $this->auth->activeRole());

        return $this->redirect($role !== null ? $role->dashboardPath() : '/');
    }
}
