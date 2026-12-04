<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Enums\Role;
use App\Services\Auth\AuthService;
use App\Validation\AuthRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class LoginController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AuthService $authService,
        private readonly bool $ssoEnabled,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function home(Request $request): Response
    {
        if ($this->auth->check()) {
            $role = Role::tryFrom((string) $this->auth->activeRole());

            return $this->redirect($role !== null ? $role->dashboardPath() : '/login');
        }

        return $this->redirect('/login');
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            $role = Role::tryFrom((string) $this->auth->activeRole());

            return $this->redirect($role !== null ? $role->dashboardPath() : '/');
        }

        return $this->view('auth/login', [
            'title' => 'Masuk',
            'ssoEnabled' => $this->ssoEnabled,
        ]);
    }

    public function login(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::login());
        $result = $this->authService->attemptLogin(
            (string) $data['identifier'],
            (string) $data['password'],
            is_string($data['captcha'] ?? null) ? $data['captcha'] : null,
            $request->ip(),
            $request->userAgent()
        );

        if (!$result['ok']) {
            if ($request->expectsJson()) {
                return $this->json(['message' => $result['error'] ?? 'Login gagal.'], (int) ($result['status_code'] ?? 401));
            }
            $this->flash->error((string) ($result['error'] ?? 'Username atau password salah.'));
            $this->flash->setOldInput(['identifier' => $data['identifier']]);

            return $this->redirect('/login');
        }

        return $this->redirect((string) ($result['redirect'] ?? '/'));
    }

    public function logout(Request $request): Response
    {
        $reason = is_string($request->input('reason')) ? trim($request->input('reason')) : '';
        $this->authService->logout($request->ip(), $request->userAgent());
        if ($reason === 'idle') {
            $this->flash->error('Sesi Anda telah berakhir karena tidak aktif selama 30 menit. Silakan masuk kembali.');
        } else {
            $this->flash->info('Anda telah keluar dari sistem.');
        }

        return $this->redirect('/login');
    }
}
