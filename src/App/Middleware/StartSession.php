<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\AcademicPeriodRepository;
use App\Services\Auth\ImpersonationService;
use App\Services\Auth\RoleSwitchService;
use Core\Auth\Auth;
use Core\Http\JsonResponse;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;
use Core\Security\Csrf;
use Core\Session\Flash;
use Core\Session\SessionManager;
use Core\View\View;

final class StartSession implements MiddlewareInterface
{
    public function __construct(
        private readonly SessionManager $session,
        private readonly Csrf $csrf,
        private readonly Auth $auth,
        private readonly Flash $flash,
        private readonly View $view,
        private readonly AcademicPeriodRepository $periods,
        private readonly RoleSwitchService $roleSwitcher,
        private readonly ImpersonationService $impersonation,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->session->start();
        if ($this->session->consumeIdleExpiredFlag()) {
            $this->auth->clearCache();
            $minutes = max(1, (int) round($this->session->idleTimeoutSeconds() / 60));
            $message = 'Sesi Anda telah berakhir karena tidak aktif selama ' . $minutes . ' menit. Silakan masuk kembali.';
            if ($request->expectsJson()) {
                return new JsonResponse(['message' => $message], 401);
            }
            $this->flash->error($message);
            if ($request->path() !== '/login') {
                return new RedirectResponse('/login');
            }
        }

        $this->impersonation->expireIfTimedOut($request->ip(), $request->userAgent());

        $token = $this->csrf->token();
        $this->view->setCsrfToken($token);

        $user = $this->auth->user();
        $activeRole = $this->auth->activeRole();
        $activePeriod = $this->periods->findActive();

        $switchableRoles = [];
        if ($user !== null) {
            $switchableRoles = $this->roleSwitcher->allowedTargetRoles((int) $user['id'], $this->auth->isImpersonating());
        }

        $this->view->share([
            'authUser' => $user,
            'activeRole' => $activeRole,
            'activePeriod' => $activePeriod,
            'switchableRoles' => $switchableRoles,
            'isImpersonating' => $this->auth->isImpersonating(),
            'impersonatedAt' => $this->auth->impersonatedAt(),
            'idleTimeoutSeconds' => $this->session->idleTimeoutSeconds(),
            'flashMessages' => $this->flash->pullMessages(),
            'validationErrors' => $this->flash->pullErrors(),
            'oldInput' => $this->flash->pullOldInput(),
            'currentPath' => $request->path(),
        ]);

        return $next($request);
    }
}
