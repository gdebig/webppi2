<?php

declare(strict_types=1);

namespace App\Controllers\Dosen;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\CourseRepository;
use App\Repositories\StudentRepository;
use App\Services\Scoring\ScoringService;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class AssessmentController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AcademicPeriodRepository $periods,
        private readonly StudentRepository $students,
        private readonly AssignmentRepository $assignments,
        private readonly CourseRepository $courses,
        private readonly ScoringService $scoringService,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function summary(Request $request, string $studentId): Response
    {
        [$student, $assignment] = $this->resolveStudentAndAssignment((int) $studentId);
        $this->authorize('assessment', 'view', $assignment);

        $summary = $this->scoringService->summaryForAssignment($assignment);

        return $this->view('dosen/assessment-summary', [
            'title' => 'Ringkasan Penilaian — ' . (string) $student['name'],
            'student' => $student,
            'assignment' => $assignment,
            'summary' => $summary,
        ]);
    }

    public function showCourse(Request $request, string $studentId, string $courseCode): Response
    {
        [$student, $assignment] = $this->resolveStudentAndAssignment((int) $studentId);
        $this->authorize('assessment', 'view', $assignment);

        $course = $this->courses->findByCode($courseCode) ?? (is_numeric($courseCode) ? $this->courses->findById((int) $courseCode) : null);
        if ($course === null) {
            throw new HttpException(404, 'Mata kuliah tidak ditemukan.');
        }

        $data = $this->scoringService->loadCourseScoringData($assignment, $course);
        $gradeScale = $this->courses->gradeScaleForPeriod((int) $assignment['academic_period_id']);
        $allSummary = $this->scoringService->summaryForAssignment($assignment);
        $courseMappings = $this->courses->mappingsForCourse((int) $course['id']);

        return $this->view('dosen/course-scoring', [
            'title' => (string) $course['name'] . ' — ' . (string) $student['name'],
            'student' => $student,
            'assignment' => $assignment,
            'course' => $course,
            'scoring' => $data,
            'gradeScale' => $gradeScale,
            'allCoursesSummary' => $allSummary['courses'],
            'courseMappings' => $courseMappings,
        ]);
    }

    public function saveDraft(Request $request, string $studentId, string $courseCode): Response
    {
        [$student, $assignment] = $this->resolveStudentAndAssignment((int) $studentId);
        $this->authorize('assessment', 'score', $assignment);

        $course = $this->courses->findByCode($courseCode) ?? (is_numeric($courseCode) ? $this->courses->findById((int) $courseCode) : null);
        if ($course === null) {
            throw new HttpException(404, 'Mata kuliah tidak ditemukan.');
        }

        $rawItems = $request->input('items', []);
        if (!is_array($rawItems)) {
            throw new HttpException(422, 'Format data penilaian tidak valid.');
        }

        /** @var list<array<string, mixed>> $items */
        $items = array_values(array_filter($rawItems, 'is_array'));
        $result = $this->scoringService->saveDraft($assignment, $course, $items, $request->ip(), $request->userAgent());

        if ($request->expectsJson()) {
            return $this->json([
                'message' => __('scoring.draft_saved'),
                'saved' => $result['saved'],
                'selected_items' => $result['selected_items'],
                'sum_t' => $result['sum_t'],
                'avg_t' => $result['avg_t'],
                'letter' => $result['letter'],
                'saved_at' => date('H.i'),
            ]);
        }

        $this->flash->success(__('scoring.draft_saved'));

        return $this->redirect('/dosen/students/' . (int) $student['id'] . '/courses/' . (string) $course['code']);
    }

    public function submit(Request $request, string $studentId): Response
    {
        [$student, $assignment] = $this->resolveStudentAndAssignment((int) $studentId);
        $this->authorize('assessment', 'score', $assignment);

        $this->scoringService->submit($assignment, $request->ip(), $request->userAgent());
        $this->flash->success(__('scoring.submitted'));

        return $this->redirect('/dosen/students/' . (int) $student['id'] . '/assessment');
    }

    /**
     * Identitas dosen SELALU diambil dari Auth::id() dan periode aktif — tidak pernah dari URL/form!
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function resolveStudentAndAssignment(int $studentId): array
    {
        $student = $this->students->findById($studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $period = $this->periods->findActive();
        $periodId = $period !== null ? (int) $period['id'] : (int) ($student['admitted_period_id'] ?? 0);
        if ($periodId <= 0) {
            throw new HttpException(422, 'Belum ada periode akademik aktif.');
        }

        $assignment = $this->assignments->findActiveForDosenAndStudent((int) $this->auth->id(), $studentId, $periodId);
        if ($assignment === null) {
            throw new HttpException(403, 'Anda tidak ditugaskan untuk menilai mahasiswa ini.');
        }

        return [$student, $assignment];
    }
}
