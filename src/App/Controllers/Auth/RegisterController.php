<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Repositories\AcademicPeriodRepository;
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

final class RegisterController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AcademicPeriodRepository $periods,
        private readonly AuthService $authService,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function showRegister(Request $request): Response
    {
        $window = $this->periods->findOpenRegistrationWindow();
        $nextWindow = $window === null ? $this->periods->findNextRegistrationWindow() : null;

        return $this->view('auth/register', [
            'title' => 'Registrasi Calon Peserta',
            'openWindow' => $window,
            'nextWindow' => $nextWindow,
        ]);
    }

    public function register(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::register());
        $result = $this->authService->registerCandidate(
            $data,
            is_string($data['captcha'] ?? null) ? $data['captcha'] : null,
            $request->ip(),
            $request->userAgent()
        );

        if (!$result['ok']) {
            if ($request->expectsJson()) {
                return $this->json(['message' => $result['error'] ?? 'Registrasi gagal.'], (int) ($result['status_code'] ?? 422));
            }
            $this->flash->error((string) ($result['error'] ?? 'Registrasi gagal.'));
            $this->flash->setOldInput($data);

            return $this->redirect('/register');
        }

        $this->flash->success(__('auth.registration_success'));

        return $this->redirect('/login');
    }

    public function showActivate(Request $request): Response
    {
        $token = is_string($request->query('token')) ? $request->query('token') : '';

        return $this->view('auth/activate', [
            'title' => 'Aktivasi Akun',
            'token' => $token,
        ]);
    }

    public function activate(Request $request): Response
    {
        $token = is_string($request->input('token')) ? $request->input('token') : '';
        $newPassword = is_string($request->input('password')) ? $request->input('password') : null;
        if ($newPassword !== null && $newPassword !== '') {
            $confirm = is_string($request->input('password_confirmation')) ? $request->input('password_confirmation') : '';
            if ($newPassword !== $confirm) {
                $this->flash->error('Konfirmasi password tidak cocok.');

                return $this->redirect('/activate?token=' . urlencode($token));
            }
        }

        if (!$this->authService->activateWithToken($token, $newPassword)) {
            $this->flash->error('Tautan aktivasi tidak valid atau sudah kedaluwarsa.');

            return $this->redirect('/login');
        }

        $this->flash->success(__('auth.activation_success'));

        return $this->redirect('/login');
    }
}
