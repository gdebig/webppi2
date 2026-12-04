<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\StudentRepository;
use App\Services\Academic\AcademicService;
use App\Services\Audit\AuditLogger;
use App\Services\Listing\ListQuery;
use App\Validation\AdminRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\HtmlSanitizer;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class AcademicController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AcademicPeriodRepository $periods,
        private readonly StudentRepository $students,
        private readonly AcademicService $academicService,
        private readonly AuditLogger $audit,
        private readonly HtmlSanitizer $sanitizer,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function periods(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request);
        $paginator = $this->periods->paginate($query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/periods', [
            'title' => 'Periode Akademik',
            'paginator' => $paginator,
            'query' => $query,
        ]);
    }

    public function storePeriod(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, AdminRules::storePeriod());
        $this->academicService->createPeriod($data, $request->ip(), $request->userAgent());
        $this->flash->success('Periode akademik berhasil ditambahkan.');

        return $this->redirect('/admin/periods');
    }

    public function activatePeriod(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $this->academicService->activatePeriod((int) $id, $request->ip(), $request->userAgent());
        $this->flash->success('Periode akademik diaktifkan.');

        return $this->redirect('/admin/periods');
    }

    public function closePeriod(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $this->academicService->closePeriod((int) $id, $request->ip(), $request->userAgent());
        $this->flash->success('Periode akademik ditutup (mode baca-saja).');

        return $this->redirect('/admin/periods');
    }

    public function reopenPeriod(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $data = $this->validate($request, AdminRules::reasonOnly());
        $this->academicService->reopenPeriod((int) $id, (string) $data['reason'], $request->ip(), $request->userAgent());
        $this->flash->success('Periode akademik dibuka kembali.');

        return $this->redirect('/admin/periods');
    }

    public function windows(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request);
        $paginator = $this->periods->paginateWindows($query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/registration-windows', [
            'title' => 'Jendela Registrasi',
            'paginator' => $paginator,
            'query' => $query,
            'periods' => $this->periods->all(),
        ]);
    }

    public function storeWindow(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, AdminRules::storeWindow());
        if (is_string($data['message'] ?? null)) {
            $clean = $this->sanitizer->sanitize($data['message']);
            $data['message'] = $clean['html'] !== '' ? $clean['html'] : null;
        }
        $id = $this->periods->createWindow($data);
        $this->audit->log('registration_window.created', 'registration_windows', $id, null, $data, $request->ip(), $request->userAgent());
        $this->flash->success('Jendela registrasi berhasil dibuat.');

        return $this->redirect('/admin/registration-windows');
    }

    public function updateWindow(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $existing = $this->periods->findWindowById((int) $id);
        if ($existing === null) {
            throw new HttpException(404, 'Jendela registrasi tidak ditemukan.');
        }

        $data = $this->validate($request, [
            'opens_at' => 'required|date',
            'closes_at' => 'required|date',
            'quota' => 'nullable|int|between:1,5000',
            'message' => 'nullable|string|plain_max:1000',
        ]);
        if (is_string($data['message'] ?? null)) {
            $clean = $this->sanitizer->sanitize($data['message']);
            $data['message'] = $clean['html'] !== '' ? $clean['html'] : null;
        }
        $this->periods->updateWindow((int) $id, $data);
        $this->audit->log('registration_window.updated', 'registration_windows', (int) $id, $existing, $data, $request->ip(), $request->userAgent());
        $this->flash->success('Jendela registrasi diperbarui.');

        return $this->redirect('/admin/registration-windows');
    }

    public function candidates(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['track', 'academic_year', 'semester']);
        $forced = new ListQuery($query->search, $query->sort, $query->dir, $query->page, $query->perPage, array_merge($query->filters, ['user_status' => 'pending']));
        $paginator = $this->students->paginate($forced);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/candidates', [
            'title' => 'Seleksi Calon Peserta',
            'paginator' => $paginator,
            'query' => $query,
        ]);
    }

    public function decideCandidate(Request $request, string $studentId): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, ['decision' => 'required|in:accepted,rejected,moved_reguler']);
        $this->academicService->decideCandidate((int) $studentId, (string) $data['decision'], $request->ip(), $request->userAgent());
        $this->flash->success('Status seleksi calon peserta diperbarui.');

        return $this->redirect('/admin/candidates');
    }
}
