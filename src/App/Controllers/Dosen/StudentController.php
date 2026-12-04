<?php

declare(strict_types=1);

namespace App\Controllers\Dosen;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\FairEntryRepository;
use App\Repositories\StudentRepository;
use App\Services\Fair\FairService;
use App\Services\Listing\ListQuery;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class StudentController extends Controller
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
        private readonly FairEntryRepository $entries,
        private readonly FairService $fairService,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $period = $this->periods->findActive();
        $query = ListQuery::fromRequest($request, ['cohort_year', 'academic_year', 'semester', 'track', 'fair_status']);
        // Identitas dosen SELALU diambil dari Auth::id() (aturan keras #2)
        $paginator = $this->students->paginate($query, $period !== null ? (int) $period['id'] : null, (int) $this->auth->id());

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('dosen/students', [
            'title' => 'Mahasiswa Saya',
            'paginator' => $paginator,
            'query' => $query,
            'cohorts' => $this->students->distinctCohorts(),
            'periods' => $this->periods->all(),
        ]);
    }

    public function showFair(Request $request, string $studentId): Response
    {
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }
        $this->authorize('student', 'view', $student);

        $period = $this->periods->findActive();
        $periodId = $period !== null ? (int) $period['id'] : (int) ($student['admitted_period_id'] ?? 0);
        $assignment = $this->assignments->findActiveForDosenAndStudent((int) $this->auth->id(), (int) $student['id'], $periodId);
        if ($assignment === null) {
            throw new HttpException(403, 'Anda tidak ditugaskan untuk mahasiswa ini pada periode aktif.');
        }

        $summary = $this->entries->completenessSummary((int) $student['id']);
        $profile = $this->entries->findProfile((int) $student['id']) ?? [];

        $formTabs = [
            '1.1' => [
                'code' => '1.1',
                'label' => 'I.1 Data Pribadi',
                'count' => (int) ($summary['1.1']['entries'] ?? 0),
                'files' => 0,
            ],
        ];
        foreach (FairEntryRepository::formCodes() as $code) {
            $meta = FairEntryRepository::FORM_META[$code];
            $formTabs[$code] = [
                'code' => $code,
                'label' => $meta['label'],
                'count' => (int) ($summary[$code]['entries'] ?? 0),
                'files' => (int) ($summary[$code]['files'] ?? 0),
            ];
        }
        $formTabs['7'] = [
            'code' => '7',
            'label' => 'VII Pernyataan',
            'count' => !empty($student['submitted_at']) ? 1 : 0,
            'files' => 0,
        ];

        $tabKeys = array_map('strval', array_keys($formTabs));
        $requestedForm = is_string($request->query('form')) ? trim($request->query('form')) : '1.1';
        $activeForm = in_array($requestedForm, $tabKeys, true) ? $requestedForm : '1.1';

        $activeIndex = (int) array_search($activeForm, $tabKeys, true);
        $prevForm = $activeIndex > 0 ? $tabKeys[$activeIndex - 1] : null;
        $nextForm = $activeIndex < count($tabKeys) - 1 ? $tabKeys[$activeIndex + 1] : null;

        $activeMeta = isset(FairEntryRepository::FORM_META[$activeForm]) ? FairEntryRepository::FORM_META[$activeForm] : null;
        $activeEntries = $activeMeta !== null
            ? $this->entries->allEntriesForStudent($activeForm, (int) $student['id'])
            : [];

        return $this->view('dosen/fair-view', [
            'title' => 'Baca FAIR — ' . (string) $student['name'],
            'student' => $student,
            'assignment' => $assignment,
            'isPembimbing' => ($assignment['role'] ?? '') === 'pembimbing',
            'profile' => $profile,
            'formTabs' => $formTabs,
            'activeForm' => $activeForm,
            'activeMeta' => $activeMeta,
            'activeEntries' => $activeEntries,
            'prevForm' => $prevForm,
            'nextForm' => $nextForm,
        ]);
    }

    public function addRevisionNote(Request $request, string $studentId): Response
    {
        $period = $this->periods->findActive();
        if ($period === null) {
            throw new HttpException(422, 'Belum ada periode akademik aktif.');
        }
        $assignment = $this->assignments->findActiveForDosenAndStudent((int) $this->auth->id(), (int) $studentId, (int) $period['id']);
        if ($assignment === null) {
            throw new HttpException(403, 'Anda tidak ditugaskan sebagai Pembimbing mahasiswa ini.');
        }
        $this->authorize('fair', 'advise', $assignment);

        $data = $this->validate($request, [
            'entry_type' => 'required|string|max:40',
            'entry_id' => 'nullable|int',
            'note' => 'required|string|plain_max:1000',
        ]);

        $this->fairService->addRevisionNote(
            (int) $studentId,
            (string) $data['entry_type'],
            is_int($data['entry_id'] ?? null) ? $data['entry_id'] : null,
            (int) $this->auth->id(),
            (string) $data['note'],
            $request->ip(),
            $request->userAgent()
        );
        $this->flash->success('Catatan revisi berhasil ditambahkan.');

        return $this->redirect('/dosen/students/' . (int) $studentId . '/fair');
    }

    public function returnToDraft(Request $request, string $studentId): Response
    {
        $period = $this->periods->findActive();
        if ($period === null) {
            throw new HttpException(422, 'Belum ada periode akademik aktif.');
        }
        $assignment = $this->assignments->findActiveForDosenAndStudent((int) $this->auth->id(), (int) $studentId, (int) $period['id']);
        if ($assignment === null) {
            throw new HttpException(403, 'Anda tidak ditugaskan sebagai Pembimbing mahasiswa ini.');
        }
        $this->authorize('fair', 'advise', $assignment);

        $data = $this->validate($request, ['note' => 'required|string|plain_max:1000']);
        $this->fairService->returnToDraft((int) $studentId, (int) $this->auth->id(), (string) $data['note'], $request->ip(), $request->userAgent());
        $this->flash->success(__('fair.returned_to_draft'));

        return $this->redirect('/dosen/students/' . (int) $studentId . '/fair');
    }
}
