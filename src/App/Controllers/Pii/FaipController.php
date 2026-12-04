<?php

declare(strict_types=1);

namespace App\Controllers\Pii;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Services\Faip\FaipService;
use App\Services\Listing\ListQuery;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class FaipController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentRepository $students,
        private readonly AcademicPeriodRepository $periods,
        private readonly SettingRepository $settings,
        private readonly FaipService $faipService,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $this->authorize('student', 'sendFaip');
        $period = $this->periods->findActive();
        $query = ListQuery::fromRequest($request, ['cohort_year', 'fair_status']);
        $paginator = $this->students->paginate($query, $period !== null ? (int) $period['id'] : null);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('pii/participants', [
            'title' => 'Daftar Peserta & Kirim FAIP PII',
            'paginator' => $paginator,
            'query' => $query,
            'faipEnabled' => $this->settings->getBool('faip.enabled', false),
        ]);
    }

    public function send(Request $request, string $studentId): Response
    {
        $this->authorize('student', 'sendFaip');
        $result = $this->faipService->send((int) $studentId, $request->ip(), $request->userAgent());
        if ($result['ok']) {
            $this->flash->success($result['message']);
        } else {
            $this->flash->error($result['message']);
        }

        return $this->redirect('/pii/participants');
    }
}
