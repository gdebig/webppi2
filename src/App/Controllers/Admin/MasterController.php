<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CourseRepository;
use App\Repositories\ReferenceRepository;
use App\Repositories\RubricRepository;
use App\Repositories\SettingRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Listing\ListQuery;
use App\Validation\AdminRules;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Hasher;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class MasterController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly CourseRepository $courses,
        private readonly RubricRepository $rubrics,
        private readonly ReferenceRepository $refs,
        private readonly SettingRepository $settings,
        private readonly UserRepository $users,
        private readonly AcademicPeriodRepository $periods,
        private readonly AuditLogRepository $auditLogs,
        private readonly Hasher $hasher,
        private readonly AuditLogger $audit,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function courses(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request);
        $paginator = $this->courses->paginateCourses($query);

        return $this->view('admin/master/courses', [
            'title' => 'Master Mata Kuliah',
            'paginator' => $paginator,
            'query' => $query,
            'isSuperAdmin' => $this->gate->allows('user', 'superAdminOnly'),
        ]);
    }

    public function storeCourse(Request $request): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $data = $this->validate($request, AdminRules::storeCourse());
        $payload = [
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'sks' => (int) $data['sks'],
            'min_items' => (int) $data['min_items'],
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
        ];
        $id = $this->courses->createCourse($payload);
        $this->audit->log('course.created', 'courses', $id, null, $payload, $request->ip(), $request->userAgent());
        $this->flash->success('Mata kuliah baru berhasil ditambahkan.');

        return $this->redirect('/admin/master/courses');
    }

    public function updateCourse(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $courseId = (int) $id;
        $existing = $this->courses->findById($courseId);
        if ($existing === null) {
            throw new HttpException(404, 'Mata kuliah tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::updateCourse($courseId));
        $payload = [
            'name' => trim((string) $data['name']),
            'sks' => (int) $data['sks'],
            'min_items' => (int) $data['min_items'],
        ];
        if ($this->gate->allows('user', 'superAdminOnly')) {
            if (is_string($data['code'] ?? null) && trim($data['code']) !== '') {
                $payload['code'] = strtoupper(trim($data['code']));
            }
            if (is_numeric($data['sort_order'] ?? null)) {
                $payload['sort_order'] = (int) $data['sort_order'];
            }
        }
        $this->courses->updateCourse($courseId, $payload);
        $this->audit->log('course.updated', 'courses', $courseId, $existing, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/courses');
    }

    public function deleteCourse(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $courseId = (int) $id;
        $existing = $this->courses->findById($courseId);
        if ($existing === null) {
            throw new HttpException(404, 'Mata kuliah tidak ditemukan.');
        }
        if ($this->courses->courseHasUsage($courseId)) {
            $this->flash->error('Mata kuliah tidak dapat dihapus karena sudah dipakai pada data penilaian atau nilai akhir.');

            return $this->redirect('/admin/master/courses');
        }

        $this->courses->deleteCourse($courseId);
        $this->audit->log('course.deleted', 'courses', $courseId, $existing, null, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/admin/master/courses');
    }

    public function mappings(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['course_id']);
        $paginator = $this->courses->paginateMappings($query);
        $isSuperAdmin = $this->gate->allows('user', 'superAdminOnly');
        $editMapping = null;
        if ($isSuperAdmin && is_numeric($request->query('edit'))) {
            $editMapping = $this->courses->findMappingById((int) $request->query('edit'));
        }

        return $this->view('admin/master/mappings', [
            'title' => 'Pemetaan Mata Kuliah',
            'paginator' => $paginator,
            'query' => $query,
            'courses' => $this->courses->allCourses(),
            'isSuperAdmin' => $isSuperAdmin,
            'editMapping' => $editMapping,
        ]);
    }

    public function storeMapping(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $data = $this->validate($request, AdminRules::saveMapping());
        $payload = $this->buildMappingPayload($data);
        $id = $this->courses->saveMapping($payload);
        $this->audit->log('course_mapping.created', 'course_mappings', $id, null, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/mappings');
    }

    public function updateMapping(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $mappingId = (int) $id;
        $existing = $this->courses->findMappingById($mappingId);
        if ($existing === null) {
            throw new HttpException(404, 'Aturan pemetaan tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::saveMapping());
        $payload = $this->buildMappingPayload($data);
        $payload['id'] = $mappingId;
        $this->courses->saveMapping($payload);
        $this->audit->log('course_mapping.updated', 'course_mappings', $mappingId, $existing, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/mappings');
    }

    public function deleteMapping(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $mappingId = (int) $id;
        $existing = $this->courses->findMappingById($mappingId);
        if ($existing === null) {
            throw new HttpException(404, 'Aturan pemetaan tidak ditemukan.');
        }

        $this->courses->deleteMapping($mappingId);
        $this->audit->log('course_mapping.deleted', 'course_mappings', $mappingId, $existing, null, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/admin/master/mappings');
    }

    public function rubrics(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['form_code', 'factor']);
        $versionId = is_numeric($request->query('version_id')) ? (int) $request->query('version_id') : null;
        $paginator = $this->rubrics->paginateRules($query, $versionId);
        $canEdit = $this->gate->allows('user', 'superAdminOnly');
        $editRule = null;
        if ($canEdit && is_numeric($request->query('edit'))) {
            $editRule = $this->rubrics->findRuleById((int) $request->query('edit'));
        }

        return $this->view('admin/master/rubrics', [
            'title' => 'Rubrik Bakuan PII',
            'paginator' => $paginator,
            'query' => $query,
            'versions' => $this->rubrics->allVersions(),
            'currentVersion' => $this->rubrics->currentVersion(),
            'canEditRubric' => $canEdit,
            'editRule' => $editRule,
        ]);
    }

    public function storeRubricRule(Request $request): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $data = $this->validate($request, AdminRules::storeRubricRule());
        $versionId = is_numeric($data['rubric_version_id'] ?? null)
            ? (int) $data['rubric_version_id']
            : (int) ($this->rubrics->currentVersion()['id'] ?? 0);
        if ($versionId <= 0) {
            throw new HttpException(422, 'Versi rubrik aktif belum tersedia.');
        }

        $payload = [
            'rubric_version_id' => $versionId,
            'form_code' => trim((string) $data['form_code']),
            'factor' => (string) $data['factor'],
            'source_field' => trim((string) $data['source_field']),
            'match_value' => is_string($data['match_value'] ?? null) && trim($data['match_value']) !== '' ? trim($data['match_value']) : null,
            'range_min' => is_numeric($data['range_min'] ?? null) ? (float) $data['range_min'] : null,
            'range_max' => is_numeric($data['range_max'] ?? null) ? (float) $data['range_max'] : null,
            'score' => (int) $data['score'],
            'explanation' => trim((string) $data['explanation']),
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
        ];
        $id = $this->rubrics->createRule($payload);
        $this->audit->log('rubric.rule_created', 'rubric_rules', $id, null, $payload, $request->ip(), $request->userAgent());
        $this->flash->success('Aturan rubrik berhasil ditambahkan.');

        return $this->redirect('/admin/master/rubrics');
    }

    public function updateRubricRule(Request $request, string $ruleId): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $id = (int) $ruleId;
        $existing = $this->rubrics->findRuleById($id);
        if ($existing === null) {
            throw new HttpException(404, 'Aturan rubrik tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::updateRubricRule());
        $payload = [
            'form_code' => is_string($data['form_code'] ?? null) && trim($data['form_code']) !== '' ? trim($data['form_code']) : (string) $existing['form_code'],
            'factor' => is_string($data['factor'] ?? null) && $data['factor'] !== '' ? $data['factor'] : (string) $existing['factor'],
            'source_field' => is_string($data['source_field'] ?? null) && trim($data['source_field']) !== '' ? trim($data['source_field']) : (string) $existing['source_field'],
            'match_value' => array_key_exists('match_value', $data)
                ? (is_string($data['match_value']) && trim($data['match_value']) !== '' ? trim($data['match_value']) : null)
                : $existing['match_value'],
            'range_min' => array_key_exists('range_min', $data)
                ? (is_numeric($data['range_min']) ? (float) $data['range_min'] : null)
                : $existing['range_min'],
            'range_max' => array_key_exists('range_max', $data)
                ? (is_numeric($data['range_max']) ? (float) $data['range_max'] : null)
                : $existing['range_max'],
            'score' => (int) $data['score'],
            'explanation' => trim((string) $data['explanation']),
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : (int) ($existing['sort_order'] ?? 0),
        ];
        $this->rubrics->updateRule($id, $payload);
        $this->audit->log('rubric.rule_updated', 'rubric_rules', $id, $existing, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/rubrics');
    }

    public function deleteRubricRule(Request $request, string $ruleId): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $id = (int) $ruleId;
        $existing = $this->rubrics->findRuleById($id);
        if ($existing === null) {
            throw new HttpException(404, 'Aturan rubrik tidak ditemukan.');
        }

        $this->rubrics->deleteRule($id);
        $this->audit->log('rubric.rule_deleted', 'rubric_rules', $id, $existing, null, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/admin/master/rubrics');
    }

    public function references(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request, ['option_group']);
        $paginator = $this->refs->paginateRefOptions($query);
        $isSuperAdmin = $this->gate->allows('user', 'superAdminOnly');
        $editRef = null;
        if ($isSuperAdmin && is_numeric($request->query('edit'))) {
            $editRef = $this->refs->findRefOptionById((int) $request->query('edit'));
        }

        return $this->view('admin/master/references', [
            'title' => 'Referensi Dropdown',
            'paginator' => $paginator,
            'query' => $query,
            'groups' => $this->refs->distinctGroups(),
            'isSuperAdmin' => $isSuperAdmin,
            'editRef' => $editRef,
        ]);
    }

    public function storeReference(Request $request): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $data = $this->validate($request, AdminRules::saveReference());
        $group = trim((string) $data['option_group']);
        $code = trim((string) $data['code']);
        if ($this->refs->existsGroupCode($group, $code)) {
            $this->flash->error('Kombinasi grup dan kode referensi sudah ada.');

            return $this->redirect('/admin/master/references');
        }

        $payload = [
            'option_group' => $group,
            'code' => $code,
            'label' => trim((string) $data['label']),
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null ? ((bool) $data['is_active'] ? 1 : 0) : 1,
        ];
        $id = $this->refs->saveRefOption($payload);
        $this->audit->log('reference.created', 'ref_options', $id, null, $payload, $request->ip(), $request->userAgent());
        $this->flash->success('Referensi dropdown berhasil ditambahkan.');

        return $this->redirect('/admin/master/references');
    }

    public function updateReference(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $refId = (int) $id;
        $existing = $this->refs->findRefOptionById($refId);
        if ($existing === null) {
            throw new HttpException(404, 'Referensi dropdown tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::saveReference());
        $group = trim((string) $data['option_group']);
        $code = trim((string) $data['code']);
        if ($this->refs->existsGroupCode($group, $code, $refId)) {
            $this->flash->error('Kombinasi grup dan kode referensi sudah dipakai baris lain.');

            return $this->redirect('/admin/master/references?edit=' . $refId);
        }

        $payload = [
            'id' => $refId,
            'option_group' => $group,
            'code' => $code,
            'label' => trim((string) $data['label']),
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
            'is_active' => (bool) ($data['is_active'] ?? false) ? 1 : 0,
        ];
        $this->refs->saveRefOption($payload);
        $this->audit->log('reference.updated', 'ref_options', $refId, $existing, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/references');
    }

    public function deleteReference(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $refId = (int) $id;
        $existing = $this->refs->findRefOptionById($refId);
        if ($existing === null) {
            throw new HttpException(404, 'Referensi dropdown tidak ditemukan.');
        }

        $this->refs->deleteRefOption($refId);
        $this->audit->log('reference.deleted', 'ref_options', $refId, $existing, null, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/admin/master/references');
    }

    public function gradeScales(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $periodId = is_numeric($request->query('period_id')) ? (int) $request->query('period_id') : null;

        return $this->view('admin/master/grade-scales', [
            'title' => 'Huruf Mutu (Skala 1–64)',
            'scales' => $this->courses->gradeScaleRowsForPeriod($periodId),
            'periods' => $this->periods->all(),
            'selectedPeriodId' => $periodId,
            'isSuperAdmin' => $this->gate->allows('user', 'superAdminOnly'),
        ]);
    }

    public function storeGradeScaleItem(Request $request): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $data = $this->validate($request, AdminRules::saveGradeScaleItem());
        $periodId = is_numeric($data['period_id'] ?? null) ? (int) $data['period_id'] : null;
        $payload = [
            'academic_period_id' => $periodId,
            'letter' => strtoupper(trim((string) $data['letter'])),
            'upper_bound' => (float) $data['upper_bound'],
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : 0,
        ];
        $id = $this->courses->createGradeScaleItem($payload);
        $this->audit->log('grade_scale.created', 'grade_scales', $id, null, $payload, $request->ip(), $request->userAgent());
        $this->flash->success('Huruf mutu berhasil ditambahkan.');

        return $this->redirect('/admin/master/grade-scales' . ($periodId !== null ? '?period_id=' . $periodId : ''));
    }

    public function updateGradeScaleItem(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $scaleId = (int) $id;
        $existing = $this->courses->findGradeScaleById($scaleId);
        if ($existing === null) {
            throw new HttpException(404, 'Baris huruf mutu tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::saveGradeScaleItem());
        $payload = [
            'letter' => strtoupper(trim((string) $data['letter'])),
            'upper_bound' => (float) $data['upper_bound'],
            'sort_order' => is_numeric($data['sort_order'] ?? null) ? (int) $data['sort_order'] : (int) ($existing['sort_order'] ?? 0),
        ];
        $this->courses->updateGradeScaleItem($scaleId, $payload);
        $this->audit->log('grade_scale.updated', 'grade_scales', $scaleId, $existing, $payload, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        $periodId = $existing['academic_period_id'] !== null ? (int) $existing['academic_period_id'] : null;

        return $this->redirect('/admin/master/grade-scales' . ($periodId !== null ? '?period_id=' . $periodId : ''));
    }

    public function deleteGradeScaleItem(Request $request, string $id): Response
    {
        $this->authorize('user', 'superAdminOnly');
        $scaleId = (int) $id;
        $existing = $this->courses->findGradeScaleById($scaleId);
        if ($existing === null) {
            throw new HttpException(404, 'Baris huruf mutu tidak ditemukan.');
        }

        $periodId = $existing['academic_period_id'] !== null ? (int) $existing['academic_period_id'] : null;
        if ($this->courses->countGradeScalesForPeriod($periodId) <= 1) {
            $this->flash->error('Minimal harus tersisa satu baris skala huruf mutu.');

            return $this->redirect('/admin/master/grade-scales' . ($periodId !== null ? '?period_id=' . $periodId : ''));
        }

        $this->courses->deleteGradeScaleItem($scaleId);
        $this->audit->log('grade_scale.deleted', 'grade_scales', $scaleId, $existing, null, $request->ip(), $request->userAgent());
        $this->flash->success(__('app.deleted'));

        return $this->redirect('/admin/master/grade-scales' . ($periodId !== null ? '?period_id=' . $periodId : ''));
    }

    public function saveGradeScales(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $periodId = is_numeric($request->input('period_id')) ? (int) $request->input('period_id') : null;
        $letters = is_array($request->input('letter')) ? $request->input('letter') : [];
        $bounds = is_array($request->input('upper_bound')) ? $request->input('upper_bound') : [];

        $scales = [];
        foreach ($letters as $i => $letter) {
            $l = trim((string) $letter);
            if ($l !== '' && isset($bounds[$i]) && is_numeric($bounds[$i])) {
                $scales[] = ['letter' => $l, 'upper_bound' => (float) $bounds[$i]];
            }
        }
        if ($scales === []) {
            throw new HttpException(422, 'Minimal satu baris skala huruf mutu wajib diisi.');
        }

        $this->courses->saveGradeScale($periodId, $scales);
        $this->audit->log('grade_scale.updated', 'grade_scales', $periodId, null, ['scales' => $scales], $request->ip(), $request->userAgent());
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/master/grade-scales' . ($periodId !== null ? '?period_id=' . $periodId : ''));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildMappingPayload(array $data): array
    {
        $patterns = null;
        if (is_string($data['competency_patterns'] ?? null) && trim($data['competency_patterns']) !== '') {
            $patterns = json_encode(array_values(array_filter(array_map('trim', explode(',', $data['competency_patterns'])))), JSON_THROW_ON_ERROR);
        }
        $extra = is_string($data['extra_role'] ?? null) && $data['extra_role'] !== ''
            ? json_encode(['role_code' => $data['extra_role']], JSON_THROW_ON_ERROR)
            : null;

        return [
            'course_id' => (int) $data['course_id'],
            'form_code' => trim((string) $data['form_code']),
            'competency_patterns' => $patterns,
            'all_entries' => (bool) ($data['all_entries'] ?? false) ? 1 : 0,
            'extra_condition' => $extra,
            'is_active' => array_key_exists('is_active', $data) && $data['is_active'] !== null ? ((bool) $data['is_active'] ? 1 : 0) : 1,
        ];
    }

    public function settings(Request $request): Response
    {
        $this->authorize('student', 'manage');

        return $this->view('admin/settings', [
            'title' => 'Pengaturan Sistem',
            'settings' => $this->settings->all(),
        ]);
    }

    public function updateSettings(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $all = $this->settings->all();
        $actorId = (int) $this->auth->actorId();
        $changed = [];

        foreach ($all as $row) {
            $key = (string) $row['setting_key'];
            $fieldName = 'setting_' . str_replace('.', '_', $key);
            $rawVal = $request->input($fieldName);
            if ($rawVal === null) {
                continue;
            }

            $old = $row['value'];
            if (is_bool($old)) {
                $newVal = in_array($rawVal, [true, 1, '1', 'true', 'on'], true);
            } elseif (is_int($old)) {
                $newVal = (int) $rawVal;
            } elseif (is_float($old)) {
                $newVal = (float) $rawVal;
            } elseif (is_array($old)) {
                $decoded = is_string($rawVal) ? json_decode($rawVal, true) : $rawVal;
                $newVal = is_array($decoded) ? $decoded : $old;
            } else {
                $newVal = trim((string) $rawVal);
            }

            if ($newVal !== $old) {
                $this->settings->set($key, $newVal, $actorId);
                $changed[$key] = ['before' => $old, 'after' => $newVal];
            }
        }

        if ($changed !== []) {
            $this->audit->log('settings.updated', 'settings', null, null, $changed, $request->ip(), $request->userAgent());
        }
        $this->flash->success(__('app.saved'));

        return $this->redirect('/admin/settings');
    }

    public function users(Request $request): Response
    {
        $this->authorize('user', 'manage');
        $query = ListQuery::fromRequest($request, ['status', 'role']);
        $paginator = $this->users->paginateUsers($query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/users', [
            'title' => 'Pengguna & Peran',
            'paginator' => $paginator,
            'query' => $query,
            'allRoles' => $this->users->allRoles(),
            'isSuperAdmin' => $this->auth->activeRole() === 'superadmin',
        ]);
    }

    public function storeUser(Request $request): Response
    {
        $this->authorize('user', 'manage');
        $data = $this->validate($request, AdminRules::storeUser());
        /** @var list<string> $roles */
        $roles = array_values(array_map('strval', (array) $data['roles']));
        $this->authorize('user', 'assignRoles', $roles);

        $pwErrors = $this->hasher->validatePolicy((string) $data['password'], false);
        if ($pwErrors !== []) {
            throw new HttpException(422, implode(' ', $pwErrors));
        }

        $uid = $this->users->create([
            'name' => (string) $data['name'],
            'username' => (string) $data['username'],
            'email' => strtolower((string) $data['email']),
            'password' => $this->hasher->hash((string) $data['password']),
            'must_change_password' => 1,
            'nip' => $data['nip'] ?? null,
            'npm' => $data['npm'] ?? null,
            'unit' => $data['unit'] ?? null,
            'status' => (string) $data['status'],
        ]);
        $this->users->syncRoles($uid, $roles);
        $this->audit->log('user.created', 'users', $uid, null, ['username' => $data['username'], 'roles' => $roles], $request->ip(), $request->userAgent());
        $this->flash->success('Pengguna baru berhasil ditambahkan.');

        return $this->redirect('/admin/users');
    }

    public function updateUserRoles(Request $request, string $userId): Response
    {
        $this->authorize('user', 'manage');
        $target = $this->users->findById((int) $userId);
        if ($target === null) {
            throw new HttpException(404, 'Pengguna tidak ditemukan.');
        }

        $data = $this->validate($request, AdminRules::updateUserRoles());
        /** @var list<string> $roles */
        $roles = array_values(array_map('strval', (array) $data['roles']));
        $this->authorize('user', 'assignRoles', $roles);

        $before = ['roles' => $target['roles'], 'status' => $target['status']];
        $this->users->update((int) $userId, ['status' => (string) $data['status']]);
        $this->users->syncRoles((int) $userId, $roles);

        $this->audit->log('user.roles_updated', 'users', (int) $userId, $before, ['roles' => $roles, 'status' => $data['status']], $request->ip(), $request->userAgent());
        $this->flash->success('Peran dan status pengguna diperbarui.');

        return $this->redirect('/admin/users');
    }

    public function auditLogs(Request $request): Response
    {
        $this->authorize('user', 'manage');
        $query = ListQuery::fromRequest($request, ['action', 'subject_type']);
        $paginator = $this->auditLogs->paginate($query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/audit-logs', [
            'title' => 'Audit Log Sistem',
            'paginator' => $paginator,
            'query' => $query,
        ]);
    }
}
