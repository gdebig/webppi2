<?php

declare(strict_types=1);

namespace App\Controllers\Mahasiswa;

use App\Repositories\FairEntryRepository;
use App\Repositories\FileRepository;
use App\Repositories\ReferenceRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Services\Fair\FairService;
use App\Services\Listing\ListQuery;
use App\Validation\FairEntryRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class FairController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentRepository $students,
        private readonly FairEntryRepository $entries,
        private readonly ReferenceRepository $refs,
        private readonly FileRepository $files,
        private readonly SettingRepository $settings,
        private readonly FairService $fairService,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function showProfile(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'view', $student);

        return $this->view('mahasiswa/fair/profile', [
            'title' => 'I.1 Data Pribadi',
            'student' => $student,
            'profile' => $this->entries->findProfile((int) $student['id']) ?? [],
            'canEdit' => $this->gate->allows('fair', 'modify', $student),
        ]);
    }

    public function saveProfile(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'modify', $student);

        $data = $this->validate($request, FairEntryRules::profile());
        $this->fairService->saveProfile($student, $data, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/mahasiswa/fair/1.1');
    }

    public function indexForm(Request $request, string $formCode): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'view', $student);

        $query = ListQuery::fromRequest($request);
        $paginator = $this->entries->paginateEntries($formCode, (int) $student['id'], $query);
        $meta = $this->entries->meta($formCode);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('mahasiswa/fair/list', [
            'title' => $meta['label'],
            'formCode' => $formCode,
            'meta' => $meta,
            'student' => $student,
            'paginator' => $paginator,
            'query' => $query,
            'canEdit' => $this->gate->allows('fair', 'modify', $student),
        ]);
    }

    public function createForm(Request $request, string $formCode): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'modify', $student);

        return $this->renderEntryForm($formCode, $student, null);
    }

    public function storeEntry(Request $request, string $formCode): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'modify', $student);

        $maxKb = $this->settings->getInt('upload.max_kb', 2048);
        $data = $this->validate($request, FairEntryRules::forForm($formCode, $this->refs, $maxKb));
        /** @var list<int> $compIds */
        $compIds = array_map('intval', is_array($data['competency_ids'] ?? null) ? $data['competency_ids'] : []);

        $this->fairService->saveEntry(
            $formCode,
            $student,
            $data,
            $compIds,
            $request->file('evidence'),
            null,
            $request->ip(),
            $request->userAgent()
        );

        $this->flash->success(__('app.saved'));

        return $this->redirect('/mahasiswa/fair/' . $formCode);
    }

    public function editForm(Request $request, string $formCode, string $entryId): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $entry = $this->entries->findEntry($formCode, (int) $entryId);
        if ($entry === null) {
            throw new HttpException(404, 'Entri FAIR tidak ditemukan.');
        }
        $this->authorize('fair', 'update', $student, $entry);

        return $this->renderEntryForm($formCode, $student, $entry);
    }

    public function updateEntry(Request $request, string $formCode, string $entryId): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $entry = $this->entries->findEntry($formCode, (int) $entryId);
        if ($entry === null) {
            throw new HttpException(404, 'Entri FAIR tidak ditemukan.');
        }
        $this->authorize('fair', 'update', $student, $entry);

        $maxKb = $this->settings->getInt('upload.max_kb', 2048);
        $data = $this->validate($request, FairEntryRules::forForm($formCode, $this->refs, $maxKb));
        /** @var list<int> $compIds */
        $compIds = array_map('intval', is_array($data['competency_ids'] ?? null) ? $data['competency_ids'] : []);

        $this->fairService->saveEntry(
            $formCode,
            $student,
            $data,
            $compIds,
            $request->file('evidence'),
            (int) $entryId,
            $request->ip(),
            $request->userAgent()
        );

        $this->flash->success(__('app.saved'));

        return $this->redirect('/mahasiswa/fair/' . $formCode);
    }

    public function deleteEntry(Request $request, string $formCode, string $entryId): Response
    {
        $this->assertValidForm($formCode);
        $student = $this->requireOwnStudent();
        $entry = $this->entries->findEntry($formCode, (int) $entryId);
        if ($entry === null) {
            throw new HttpException(404, 'Entri FAIR tidak ditemukan.');
        }
        $this->authorize('fair', 'delete', $student, $entry);

        $this->fairService->deleteEntry($formCode, (int) $entryId, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/mahasiswa/fair/' . $formCode);
    }

    public function showStatement(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'view', $student);

        return $this->view('mahasiswa/fair/statement', [
            'title' => 'VII Pernyataan',
            'student' => $student,
            'completeness' => $this->entries->completenessSummary((int) $student['id']),
            'canEdit' => $this->gate->allows('fair', 'modify', $student),
        ]);
    }

    public function submitStatement(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'modify', $student);

        $data = $this->validate($request, ['agreed' => 'required|bool']);
        $this->fairService->submitFair($student, (bool) $data['agreed'], $request->ip(), $request->userAgent());
        $this->flash->success(__('fair.submitted'));

        return $this->redirect('/mahasiswa/fair/7');
    }

    public function showRecap(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'view', $student);

        return $this->view('mahasiswa/fair/recap', [
            'title' => 'Rekapitulasi Skor Mandiri',
            'student' => $student,
            'recap' => $this->fairService->calculateSelfRecap((int) $student['id']),
        ]);
    }

    public function showAttachments(Request $request): Response
    {
        $student = $this->requireOwnStudent();
        $this->authorize('fair', 'view', $student);

        $query = ListQuery::fromRequest($request);
        $paginator = $this->files->paginateForStudent((int) $student['id'], $query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('mahasiswa/fair/attachments', [
            'title' => 'Lampiran Bukti FAIR',
            'student' => $student,
            'paginator' => $paginator,
            'query' => $query,
        ]);
    }

    /**
     * @param array<string, mixed> $student
     * @param array<string, mixed>|null $entry
     */
    private function renderEntryForm(string $formCode, array $student, ?array $entry): Response
    {
        $meta = $this->entries->meta($formCode);
        $refGroups = [
            'edu_degree', 'org_type', 'org_duration', 'org_position', 'org_level', 'org_scope',
            'award_level', 'institute_level', 'training_hours', 'training_level',
            'qual_duration', 'qual_position', 'qual_project_value', 'qual_hr',
            'difficulty_level', 'teach_period', 'teach_position', 'teach_sks',
            'pub_level', 'seminar_level', 'seminar_role', 'lang_type', 'lang_verbal',
        ];
        $options = [];
        foreach ($refGroups as $g) {
            $options[$g] = $this->refs->optionsByGroup($g);
        }

        return $this->view('mahasiswa/fair/form', [
            'title' => ($entry === null ? 'Tambah ' : 'Ubah ') . $meta['label'],
            'formCode' => $formCode,
            'meta' => $meta,
            'student' => $student,
            'entry' => $entry,
            'options' => $options,
            'competencies' => $this->refs->allCompetencies(),
            'maxKb' => $this->settings->getInt('upload.max_kb', 2048),
            'maxPlainChars' => $this->settings->getInt('summernote.max_plain_chars', 5000),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOwnStudent(): array
    {
        $student = $this->students->findByUserId((int) $this->auth->id());
        if ($student === null) {
            throw new HttpException(404, 'Data mahasiswa tidak ditemukan.');
        }

        return $student;
    }

    private function assertValidForm(string $formCode): void
    {
        if (!isset(FairEntryRepository::FORM_META[$formCode])) {
            throw new HttpException(404, 'Form FAIR tidak ditemukan.');
        }
    }
}
