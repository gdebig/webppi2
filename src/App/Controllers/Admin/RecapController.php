<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\CourseRepository;
use App\Repositories\ScoringRepository;
use App\Repositories\StudentRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Listing\ListQuery;
use App\Services\Recap\RecapService;
use App\Services\Scoring\ScoringService;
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

final class RecapController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AcademicPeriodRepository $periods,
        private readonly StudentRepository $students,
        private readonly CourseRepository $courses,
        private readonly ScoringRepository $scores,
        private readonly ScoringService $scoringService,
        private readonly RecapService $recapService,
        private readonly AuditLogger $audit,
        private readonly HtmlSanitizer $sanitizer,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $this->authorize('report', 'view');
        $period = $this->periods->findActive();
        $query = ListQuery::fromRequest($request, ['cohort_year', 'track', 'fair_status']);
        $paginator = $this->students->paginate($query, $period !== null ? (int) $period['id'] : null);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/recap/index', [
            'title' => 'Rekap & Konfirmasi Nilai',
            'paginator' => $paginator,
            'query' => $query,
            'period' => $period,
        ]);
    }

    public function show(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'view');
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $period = $this->periods->findActive();
        $periodId = $period !== null ? (int) $period['id'] : (int) ($student['admitted_period_id'] ?? 0);
        if ($periodId <= 0) {
            throw new HttpException(422, 'Periode akademik belum tersedia.');
        }

        $recap = $this->recapService->studentRecap((int) $student['id'], $periodId);
        $pk = $this->scores->findPkGrade((int) $student['id'], $periodId);

        return $this->view('admin/recap/show', [
            'title' => 'Rekap Nilai — ' . (string) $student['name'],
            'student' => $student,
            'periodId' => $periodId,
            'recap' => $recap,
            'pkGrade' => $pk,
            'canReopenFinal' => $this->gate->allows('report', 'reopenFinal'),
        ]);
    }

    public function decide(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'view');
        $data = $this->validate($request, AdminRules::decideRecap());
        $period = $this->periods->findActive();
        $periodId = is_numeric($request->input('academic_period_id'))
            ? (int) $request->input('academic_period_id')
            : ($period !== null ? (int) $period['id'] : 0);

        $this->recapService->decide(
            (int) $studentId,
            $periodId,
            (int) $data['course_id'],
            (string) $data['action'],
            is_numeric($data['override_value'] ?? null) ? (float) $data['override_value'] : null,
            (string) $data['reason'],
            (int) $this->auth->actorId(),
            $request->ip(),
            $request->userAgent()
        );

        $this->flash->success('Keputusan selisih berhasil disimpan.');

        return $this->redirect('/admin/recap/' . (int) $studentId);
    }

    public function confirm(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'view');
        $period = $this->periods->findActive();
        $periodId = is_numeric($request->input('academic_period_id'))
            ? (int) $request->input('academic_period_id')
            : ($period !== null ? (int) $period['id'] : 0);

        $this->recapService->confirm((int) $studentId, $periodId, (int) $this->auth->actorId(), $request->ip(), $request->userAgent());
        $this->flash->success(__('scoring.confirmed'));

        return $this->redirect('/admin/recap/' . (int) $studentId);
    }

    public function unlockAssignment(Request $request, string $assignmentId): Response
    {
        $this->authorize('assessment', 'unlock');
        $data = $this->validate($request, AdminRules::reasonOnly());
        $this->scoringService->unlock((int) $assignmentId, (int) $this->auth->actorId(), (string) $data['reason'], $request->ip(), $request->userAgent());
        $this->flash->success(__('scoring.unlocked'));

        $redirectTo = is_string($request->input('redirect_to')) ? $request->input('redirect_to') : '/admin/recap';

        return $this->redirect($redirectTo);
    }

    public function reopenFinal(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'reopenFinal');
        $data = $this->validate($request, AdminRules::reasonOnly());
        $period = $this->periods->findActive();
        $periodId = is_numeric($request->input('academic_period_id'))
            ? (int) $request->input('academic_period_id')
            : ($period !== null ? (int) $period['id'] : 0);

        $this->recapService->reopenFinalGrades((int) $studentId, $periodId, (string) $data['reason'], (int) $this->auth->actorId(), $request->ip(), $request->userAgent());
        $this->flash->success('Nilai akhir dibuka kembali dan diarsipkan ke riwayat.');

        return $this->redirect('/admin/recap/' . (int) $studentId);
    }

    public function savePkGrade(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'view');
        $data = $this->validate($request, AdminRules::savePkGrade());
        $period = $this->periods->findActive();
        $periodId = $period !== null ? (int) $period['id'] : 0;
        if ($periodId <= 0) {
            throw new HttpException(422, 'Belum ada periode akademik aktif.');
        }

        $score = (float) $data['score'];
        $letter = $this->courses->resolveLetter($score, $periodId);
        $safeNotes = null;
        if (is_string($data['assessor_notes'] ?? null) && trim($data['assessor_notes']) !== '') {
            $clean = $this->sanitizer->sanitize($data['assessor_notes']);
            $safeNotes = $clean['html'] !== '' ? mb_substr($clean['html'], 0, 500, 'UTF-8') : null;
        }
        $this->scores->savePkGrade(
            (int) $studentId,
            $periodId,
            $score,
            $letter,
            $safeNotes,
            (int) $this->auth->actorId()
        );
        $this->audit->log('pk_grade.saved', 'pk_grades', (int) $studentId, null, ['score' => $score, 'letter' => $letter], $request->ip(), $request->userAgent());
        $this->flash->success('Nilai Praktik Keinsinyuran tersimpan.');

        return $this->redirect('/admin/recap/' . (int) $studentId);
    }
}
