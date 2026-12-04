<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\Auth\ImpersonationService;
use App\Services\Auth\RoleSwitchService;
use App\Validation\AuthRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class RoleSwitchController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly RoleSwitchService $roleSwitcher,
        private readonly ImpersonationService $impersonation,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function switchRole(Request $request): Response
    {
        $data = $this->validate($request, AuthRules::switchRole());
        $newRole = $this->roleSwitcher->switchTo((string) $data['role'], $request->ip(), $request->userAgent());
        $this->flash->success('Peran aktif diubah menjadi ' . $newRole->label() . '.');

        return $this->redirect($newRole->dashboardPath());
    }

    public function leaveImpersonation(Request $request): Response
    {
        $left = $this->impersonation->leave($request->ip(), $request->userAgent());
        if ($left) {
            $this->flash->info('Anda telah kembali ke akun Admin.');
        }

        return $this->redirect('/admin/dashboard');
    }
}
