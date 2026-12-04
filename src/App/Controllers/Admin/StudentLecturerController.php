<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Enums\Role;
use App\Repositories\AcademicPeriodRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Academic\AcademicService;
use App\Services\Admin\AdminMemberService;
use App\Services\Auth\ImpersonationService;
use App\Services\Listing\ListQuery;
use App\Services\Report\ReportExportService;
use App\Validation\AdminRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class StudentLecturerController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentRepository $students,
        private readonly UserRepository $users,
        private readonly AcademicPeriodRepository $periods,
        private readonly AcademicService $academicService,
        private readonly AdminMemberService $memberService,
        private readonly ImpersonationService $impersonation,
        private readonly ReportExportService $exporter,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function students(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $allowed = ['cohort_year', 'academic_year', 'semester', 'track', 'fair_status', 'pembimbing_id', 'penilai_id'];
        $query = ListQuery::fromRequest($request, $allowed);
        $period = $this->periods->findActive();

        // Simpan filter terakhir per pengguna di `users.preferences` (FR-ACAD-06)
        $uid = (int) $this->auth->id();
        if ($query->filters !== [] || $request->query('reset') === '1') {
            $prefs = $this->users->getPreferences($uid);
            $prefs['student_filters'] = $request->query('reset') === '1' ? [] : $query->filters;
            $this->users->savePreferences($uid, $prefs);
        }

        $export = is_string($request->query('export')) ? $request->query('export') : '';
        if ($export === 'xlsx' || $export === 'pdf') {
            $allQuery = new ListQuery($query->search, $query->sort, $query->dir, 1, 100, $query->filters);
            $all = $this->students->paginate($allQuery, $period !== null ? (int) $period['id'] : null);
            $headers = ['NPM', 'Nama', 'Email', 'Angkatan', 'Jalur', 'Status FAIR', 'Pembimbing', 'Penilai'];
            $rows = [];
            foreach ($all->items as $r) {
                $rows[] = [
                    (string) ($r['npm'] ?? ''),
                    (string) ($r['name'] ?? ''),
                    (string) ($r['email'] ?? ''),
                    (string) ($r['cohort_year'] ?? ''),
                    strtoupper((string) ($r['track'] ?? '')),
                    (string) ($r['fair_status'] ?? ''),
                    (string) ($r['pembimbing_name'] ?? '—'),
                    (string) ($r['penilai_name'] ?? '—'),
                ];
            }

            if ($export === 'xlsx') {
                $bytes = $this->exporter->exportXlsx('students', 'Daftar Mahasiswa', $headers, $rows, $request->ip(), $request->userAgent());

                return new Response($bytes, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="daftar-mahasiswa-fair2.xlsx"',
                ]);
            }

            $tbody = '';
            foreach ($rows as $r) {
                $tbody .= '<tr><td>' . implode('</td><td>', array_map('e', $r)) . '</td></tr>';
            }
            $html = '<table><thead><tr><th>' . implode('</th><th>', $headers) . '</th></tr></thead><tbody>' . $tbody . '</tbody></table>';
            $user = $this->auth->user();
            $pdf = $this->exporter->exportPdf('students', 'Daftar Mahasiswa PPI FT UI', $html, (string) ($user['name'] ?? 'Admin'), 'landscape', $request->ip(), $request->userAgent());

            return new Response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="daftar-mahasiswa-fair2.pdf"',
            ]);
        }

        $paginator = $this->students->paginate($query, $period !== null ? (int) $period['id'] : null);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/students', [
            'title' => 'Daftar Mahasiswa',
            'paginator' => $paginator,
            'query' => $query,
            'cohorts' => $this->students->distinctCohorts(),
            'periods' => $this->periods->all(),
            'lecturers' => $this->users->allActiveLecturers(),
        ]);
    }

    public function lecturers(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['period_id']);
        $period = $this->periods->findActive();
        $periodId = isset($query->filters['period_id']) ? (int) $query->filters['period_id'] : ($period !== null ? (int) $period['id'] : null);
        $paginator = $this->users->paginateLecturers($query, $periodId);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/lecturers', [
            'title' => 'Daftar Dosen',
            'paginator' => $paginator,
            'query' => $query,
            'periods' => $this->periods->all(),
            'selectedPeriodId' => $periodId,
        ]);
    }

    public function createStudent(Request $request): Response
    {
        $this->authorize('student', 'manage');

        return $this->view('admin/student-form', [
            'title' => 'Tambah Mahasiswa',
            'student' => null,
            'periods' => $this->periods->all(),
            'activePeriod' => $this->periods->findActive(),
        ]);
    }

    public function storeStudent(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, AdminRules::storeStudent());
        $this->memberService->createStudent($data, $request->ip(), $request->userAgent());
        $this->flash->success('Mahasiswa baru berhasil ditambahkan.');

        return $this->redirect('/admin/students');
    }

    public function editStudent(Request $request, string $studentId): Response
    {
        $this->authorize('student', 'manage');
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        return $this->view('admin/student-form', [
            'title' => 'Ubah Data Mahasiswa — ' . (string) $student['name'],
            'student' => $student,
            'periods' => $this->periods->all(),
            'activePeriod' => $this->periods->findActive(),
        ]);
    }

    public function updateStudent(Request $request, string $studentId): Response
    {
        $this->authorize('student', 'manage');
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::updateStudent((int) $student['user_id']));
        $this->memberService->updateStudent($student, $data, $request->ip(), $request->userAgent());
        $this->flash->success('Data mahasiswa berhasil diperbarui.');

        return $this->redirect('/admin/students');
    }

    public function deleteStudent(Request $request, string $studentId): Response
    {
        $this->authorize('student', 'manage');
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $this->memberService->deleteStudent($student, $request->ip(), $request->userAgent());
        $this->flash->success('Data mahasiswa berhasil dihapus.');

        return $this->redirect('/admin/students');
    }

    public function createLecturer(Request $request): Response
    {
        $this->authorize('user', 'manage');

        return $this->view('admin/lecturer-form', [
            'title' => 'Tambah Dosen',
            'lecturer' => null,
        ]);
    }

    public function storeLecturer(Request $request): Response
    {
        $this->authorize('user', 'manage');
        $data = $this->validate($request, AdminRules::storeLecturer());
        $this->memberService->createLecturer($data, $request->ip(), $request->userAgent());
        $this->flash->success('Dosen baru berhasil ditambahkan.');

        return $this->redirect('/admin/lecturers');
    }

    public function editLecturer(Request $request, string $userId): Response
    {
        $this->authorize('user', 'manage');
        $lecturer = $this->findLecturerOrFail((int) $userId);

        return $this->view('admin/lecturer-form', [
            'title' => 'Ubah Data Dosen — ' . (string) $lecturer['name'],
            'lecturer' => $lecturer,
        ]);
    }

    public function updateLecturer(Request $request, string $userId): Response
    {
        $this->authorize('user', 'manage');
        $lecturer = $this->findLecturerOrFail((int) $userId);

        $data = $this->validate($request, AdminRules::updateLecturer((int) $lecturer['id']));
        $this->memberService->updateLecturer($lecturer, $data, $request->ip(), $request->userAgent());
        $this->flash->success('Data dosen berhasil diperbarui.');

        return $this->redirect('/admin/lecturers');
    }

    public function deleteLecturer(Request $request, string $userId): Response
    {
        $this->authorize('user', 'manage');
        $lecturer = $this->findLecturerOrFail((int) $userId);

        $this->memberService->deleteLecturer($lecturer, $request->ip(), $request->userAgent());
        $this->flash->success('Data dosen berhasil dihapus.');

        return $this->redirect('/admin/lecturers');
    }

    /**
     * @return array<string, mixed>
     */
    private function findLecturerOrFail(int $userId): array
    {
        $user = $this->users->findById($userId);
        $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
        if ($user === null || !in_array('dosen', $roles, true)) {
            throw new HttpException(404, 'Data dosen tidak ditemukan.');
        }

        return $user;
    }

    public function assignments(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['cohort_year', 'track', 'fair_status']);
        $period = $this->periods->findActive();
        $paginator = $this->students->paginate($query, $period !== null ? (int) $period['id'] : null);

        return $this->view('admin/assignments', [
            'title' => 'Penugasan Dosen',
            'paginator' => $paginator,
            'query' => $query,
            'period' => $period,
            'periods' => $this->periods->all(),
            'lecturers' => $this->users->allActiveLecturers(),
            'cohorts' => $this->students->distinctCohorts(),
        ]);
    }

    public function storeAssignments(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, AdminRules::assignLecturer());

        $periodId = (int) $data['academic_period_id'];
        $pembimbingId = is_int($data['pembimbing_id'] ?? null) ? $data['pembimbing_id'] : null;
        $penilaiId = is_int($data['penilai_id'] ?? null) ? $data['penilai_id'] : null;
        $confirmReplace = (bool) ($data['confirm_replace'] ?? false);
        $reason = is_string($data['reason'] ?? null) ? $data['reason'] : '';

        $errors = [];
        $okCount = 0;
        foreach ((array) $data['student_ids'] as $sid) {
            $res = $this->academicService->assignLecturer(
                (int) $sid,
                $periodId,
                $pembimbingId,
                $penilaiId,
                $confirmReplace,
                $reason,
                $request->ip(),
                $request->userAgent()
            );
            if ($res['ok']) {
                $okCount++;
            } else {
                $errors[] = 'Mahasiswa #' . (int) $sid . ': ' . ($res['error'] ?? 'Gagal ditugaskan.');
            }
        }

        if ($okCount > 0) {
            $this->flash->success('Berhasil menugaskan dosen untuk ' . $okCount . ' mahasiswa.');
        }
        if ($errors !== []) {
            $this->flash->error(implode(' | ', $errors));
        }

        return $this->redirect('/admin/assignments');
    }

    public function impersonate(Request $request, string $userId): Response
    {
        $target = $this->users->findById((int) $userId);
        if ($target === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }
        $this->authorize('user', 'impersonate', $target);

        $data = $this->validate($request, AdminRules::impersonate());
        $requestedRole = is_string($data['as_role'] ?? null) ? $data['as_role'] : null;
        $roleSlug = $this->impersonation->start((int) $userId, (string) $data['reason'], $request->ip(), $request->userAgent(), $requestedRole);
        $role = Role::from($roleSlug);

        return $this->redirect($role->dashboardPath());
    }
}
