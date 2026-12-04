<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use App\Enums\AssessmentStatus;
use App\Repositories\AssignmentRepository;
use App\Repositories\CourseRepository;
use App\Repositories\FairEntryRepository;
use App\Repositories\ScoringRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Courses\CourseMappingService;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Http\HttpException;
use Core\Validation\ValidationException;

final class ScoringService
{
    public const DIRECT_FORMS = ['2.1', '2.2'];

    public function __construct(
        private readonly Connection $db,
        private readonly CourseRepository $courses,
        private readonly CourseMappingService $mapper,
        private readonly FairEntryRepository $entries,
        private readonly ScoringRepository $scores,
        private readonly AssignmentRepository $assignments,
        private readonly RubricResolver $rubricResolver,
        private readonly Auth $auth,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Memuat seluruh butir suatu MK beserta skor usulan dan skor draf dosen yang sedang login.
     * Tidak pernah memuat skor dosen pasangannya (aturan keras #10).
     *
     * @param array<string, mixed> $assignment
     * @param array<string, mixed> $course
     * @return array{grouped: array<int|string, array<string, mixed>>, stats: array<string, mixed>, is_locked: bool}
     */
    public function loadCourseScoringData(array $assignment, array $course): array
    {
        $assignmentId = (int) $assignment['id'];
        $studentId = (int) $assignment['student_id'];
        $periodId = (int) $assignment['academic_period_id'];
        $courseId = (int) $course['id'];

        $grouped = $this->mapper->groupedItemsFor($studentId, $courseId);
        $itemScoreMap = $this->scores->getItemScoresMap($assignmentId, $courseId);
        $directScoreMap = $this->scores->getDirectScoresMap($assignmentId, $courseId);
        $context = $this->entries->studentRubricContext($studentId);

        $totalItems = 0;
        $scoredItems = 0;
        $sumT = 0.0;

        foreach ($grouped as $formCodeKey => &$group) {
            $formCode = (string) ($group['form_code'] ?? $formCodeKey);
            $isDirect = in_array($formCode, self::DIRECT_FORMS, true);
            $group['is_direct'] = $isDirect;
            $group['rubric_options'] = $this->rubricResolver->factorOptions($formCode);

            foreach ($group['items'] as &$item) {
                $totalItems++;
                $key = $item['entry_type'] . ':' . $item['id'];

                if ($isDirect) {
                    $saved = $directScoreMap[$key] ?? null;
                    $isSelected = $saved !== null && (int) ($saved['is_selected'] ?? 1) === 1;
                    $item['is_direct'] = true;
                    $item['saved'] = $saved;
                    $item['is_selected'] = $isSelected;
                    if ($saved !== null && $isSelected) {
                        $scoredItems++;
                        $sumT += (float) $saved['t'];
                    }
                } else {
                    $suggested = $this->rubricResolver->suggest($formCode, $item, $context);
                    $saved = $itemScoreMap[$key] ?? null;
                    $isSelected = $saved !== null && (int) ($saved['is_selected'] ?? 1) === 1;
                    $item['is_direct'] = false;
                    $item['suggested'] = $suggested;
                    $item['saved'] = $saved;
                    $item['is_selected'] = $isSelected;
                    if ($saved !== null && $isSelected) {
                        $scoredItems++;
                        $sumT += (float) $saved['t'];
                    }
                }
            }
        }

        $avgT = $scoredItems > 0 ? round($sumT / $scoredItems, 2) : null;
        $letter = $this->courses->resolveLetter($avgT, $periodId);
        $status = AssessmentStatus::tryFrom((string) ($assignment['submission_status'] ?? 'draft')) ?? AssessmentStatus::Draft;

        return [
            'grouped' => $grouped,
            'stats' => [
                'total_items' => $totalItems,
                'selected_items' => $scoredItems,
                'scored_items' => $scoredItems,
                'unscored_items' => $totalItems - $scoredItems,
                'sum_t' => round($sumT, 2),
                'avg_t' => $avgT,
                'letter' => $letter,
                'min_items' => (int) $course['min_items'],
            ],
            'is_locked' => !$status->isEditable(),
        ];
    }

    /**
     * Ringkasan 6 MK untuk halaman Ringkasan Penilaian Dosen (FR-SCORE-02).
     *
     * @param array<string, mixed> $assignment
     * @return array{courses: list<array<string, mixed>>, can_submit: bool, blocking_reasons: list<string>, is_locked: bool}
     */
    public function summaryForAssignment(array $assignment): array
    {
        $studentId = (int) $assignment['student_id'];
        $periodId = (int) $assignment['academic_period_id'];
        $allCourses = $this->courses->allCourses();
        $rows = [];
        $blockingReasons = [];

        foreach ($allCourses as $course) {
            if ((string) $course['code'] === 'PK') {
                $pk = $this->scores->findPkGrade($studentId, $periodId);
                $pkScore = $pk !== null ? (float) $pk['score'] : null;
                $rows[] = [
                    'course' => $course,
                    'total_items' => 0,
                    'scored_items' => $pk !== null ? 1 : 0,
                    'avg_t' => $pkScore,
                    'letter' => $pk !== null ? ($pk['letter'] ?? $this->courses->resolveLetter($pkScore, $periodId)) : null,
                    'is_pk' => true,
                    'complete' => true,
                ];
                continue;
            }

            $data = $this->loadCourseScoringData($assignment, $course);
            $stats = $data['stats'];
            $minItems = (int) $course['min_items'];

            $complete = true;
            if ($stats['total_items'] > 0) {
                $required = min((int) $stats['total_items'], max(1, $minItems));
                if ((int) $stats['scored_items'] < $required) {
                    $complete = false;
                    $blockingReasons[] = sprintf(
                        '%s: pilih dan nilai minimal %d butir portofolio (saat ini %d dari %d butir dipilih).',
                        $course['name'],
                        $required,
                        (int) $stats['scored_items'],
                        (int) $stats['total_items']
                    );
                }
            }

            $rows[] = [
                'course' => $course,
                'total_items' => $stats['total_items'],
                'scored_items' => $stats['scored_items'],
                'avg_t' => $stats['avg_t'],
                'letter' => $stats['letter'],
                'is_pk' => false,
                'complete' => $complete,
            ];
        }

        $status = AssessmentStatus::tryFrom((string) ($assignment['submission_status'] ?? 'draft')) ?? AssessmentStatus::Draft;

        return [
            'courses' => $rows,
            'can_submit' => $status->isEditable() && $blockingReasons === [],
            'blocking_reasons' => $blockingReasons,
            'is_locked' => !$status->isEditable(),
        ];
    }

    /**
     * Menyimpan draf penilaian secara upsert per (assignment, course, entry).
     * Mengabaikan segala angka T / rata-rata yang dikirim browser — semuanya dihitung ulang di server!
     *
     * @param array<string, mixed> $assignment
     * @param array<string, mixed> $course
     * @param list<array<string, mixed>> $items
     * @return array{saved: array<string, int>, selected_items: int, sum_t: float, avg_t: ?float, letter: ?string}
     */
    public function saveDraft(
        array $assignment,
        array $course,
        array $items,
        string $ip = '127.0.0.1',
        string $ua = '',
    ): array {
        $status = AssessmentStatus::tryFrom((string) ($assignment['submission_status'] ?? 'draft')) ?? AssessmentStatus::Draft;
        if (!$status->isEditable()) {
            throw new HttpException(409, 'Nilai sudah disubmit dan terkunci. Hubungi Admin untuk membuka kunci.');
        }

        $assignmentId = (int) $assignment['id'];
        $studentId = (int) $assignment['student_id'];
        $courseId = (int) $course['id'];
        $actorId = $this->auth->actorId();

        // Bangun daftar butir yang sah untuk (student, course)
        $validItems = [];
        foreach ($this->mapper->itemsFor($studentId, $courseId) as $valid) {
            $validItems[$valid['entry_type'] . ':' . $valid['id']] = $valid;
        }
        $context = $this->entries->studentRubricContext($studentId);

        $errors = [];
        $preparedPqr = [];
        $preparedDirect = [];

        foreach ($items as $idx => $item) {
            $entryType = is_string($item['entry_type'] ?? null) ? $item['entry_type'] : '';
            $entryId = is_numeric($item['entry_id'] ?? null) ? (int) $item['entry_id'] : 0;
            $key = $entryType . ':' . $entryId;

            if (!isset($validItems[$key])) {
                $errors[$key][] = 'Butir tidak termasuk dalam mata kuliah ini.';
                continue;
            }

            $entry = $validItems[$key];
            $formCode = (string) $entry['form_code'];
            $isSelected = !array_key_exists('is_selected', $item)
                || filter_var($item['is_selected'], FILTER_VALIDATE_BOOLEAN);
            $reason = is_string($item['reason'] ?? null) ? trim($item['reason']) : null;
            if ($reason === '') {
                $reason = null;
            }

            if (in_array($formCode, self::DIRECT_FORMS, true)) {
                $level = is_string($item['level'] ?? null) ? $item['level'] : 'baik';
                $tVal = is_numeric($item['t'] ?? null) ? (int) $item['t'] : 56;
                if ($isSelected && !$this->rubricResolver->isValidDirectScore($level, $tVal)) {
                    $errors[$key][] = 'Nilai T langsung tidak sesuai rentang tingkat yang dipilih (Sangat baik 64, Baik 50–63, Sedang 35–49, Kurang 1–34).';
                    continue;
                }
                if (!$isSelected && !$this->rubricResolver->isValidDirectScore($level, $tVal)) {
                    $level = 'sedang';
                    $tVal = 42;
                }
                $preparedDirect[] = [
                    'key' => $key,
                    'entry_type' => $entryType,
                    'entry_id' => $entryId,
                    'level' => $level,
                    't' => $tVal,
                    'is_selected' => $isSelected,
                    'reason' => $reason,
                ];
                continue;
            }

            $suggested = $this->rubricResolver->suggest($formCode, $entry, $context);
            $p = is_numeric($item['p'] ?? null) ? (int) $item['p'] : ($isSelected ? 0 : $suggested['p']);
            $q = is_numeric($item['q'] ?? null) ? (int) $item['q'] : ($isSelected ? 0 : $suggested['q']);
            $r = is_numeric($item['r'] ?? null) ? (int) $item['r'] : ($isSelected ? 0 : $suggested['r']);

            if ($isSelected) {
                if ($p < 1 || $p > 4 || $q < 1 || $q > 4 || $r < 1 || $r > 4) {
                    $errors[$key][] = 'Nilai P, Q, dan R harus antara 1 sampai 4.';
                    continue;
                }

                // FR-SCORE-06: deviasi >= 2 tingkat di salah satu faktor wajib mengisi alasan singkat
                $diffP = abs($p - $suggested['p']);
                $diffQ = abs($q - $suggested['q']);
                $diffR = abs($r - $suggested['r']);
                if (($diffP >= 2 || $diffQ >= 2 || $diffR >= 2) && ($reason === null || mb_strlen($reason, 'UTF-8') < 3)) {
                    $errors[$key][] = 'Alasan wajib diisi bila skor berbeda 2 tingkat atau lebih dari skor usulan.';
                    continue;
                }
            } else {
                $p = max(1, min(4, $p > 0 ? $p : $suggested['p']));
                $q = max(1, min(4, $q > 0 ? $q : $suggested['q']));
                $r = max(1, min(4, $r > 0 ? $r : $suggested['r']));
            }

            $preparedPqr[] = [
                'key' => $key,
                'entry_type' => $entryType,
                'entry_id' => $entryId,
                'p' => $p,
                'q' => $q,
                'r' => $r,
                'is_selected' => $isSelected,
                'suggested_p' => $suggested['p'],
                'suggested_q' => $suggested['q'],
                'suggested_r' => $suggested['r'],
                'reason' => $reason,
            ];
        }

        if ($errors !== []) {
            throw new ValidationException($errors, [], 'Terdapat kesalahan pada isian skor.');
        }

        $savedMap = $this->db->transaction(function () use ($assignmentId, $courseId, $preparedPqr, $preparedDirect, $actorId): array {
            $result = [];
            foreach ($preparedPqr as $row) {
                $computedT = $this->scores->upsertItemScore(
                    $assignmentId,
                    $courseId,
                    $row['entry_type'],
                    $row['entry_id'],
                    $row['p'],
                    $row['q'],
                    $row['r'],
                    $row['suggested_p'],
                    $row['suggested_q'],
                    $row['suggested_r'],
                    $row['reason'],
                    $actorId,
                    $row['is_selected']
                );
                if ($row['is_selected']) {
                    $result[$row['key']] = $computedT;
                }
            }

            foreach ($preparedDirect as $row) {
                $computedT = $this->scores->upsertDirectScore(
                    $assignmentId,
                    $courseId,
                    $row['entry_type'],
                    $row['entry_id'],
                    $row['level'],
                    $row['t'],
                    $row['reason'],
                    $actorId,
                    $row['is_selected']
                );
                if ($row['is_selected']) {
                    $result[$row['key']] = $computedT;
                }
            }

            return $result;
        });

        $this->audit->log(
            'assessment.draft_saved',
            'assignments',
            $assignmentId,
            null,
            ['course_id' => $courseId, 'items_saved' => count($savedMap)],
            $ip,
            $ua
        );

        $reloaded = $this->loadCourseScoringData($assignment, $course);

        return [
            'saved' => $savedMap,
            'selected_items' => (int) $reloaded['stats']['selected_items'],
            'sum_t' => (float) $reloaded['stats']['sum_t'],
            'avg_t' => $reloaded['stats']['avg_t'],
            'letter' => $reloaded['stats']['letter'],
        ];
    }

    /**
     * Submit penilaian dosen dan kunci seluruh assignment (FR-SCORE-08).
     *
     * @param array<string, mixed> $assignment
     */
    public function submit(array $assignment, string $ip = '127.0.0.1', string $ua = ''): void
    {
        $summary = $this->summaryForAssignment($assignment);
        if ($summary['is_locked']) {
            throw new HttpException(409, 'Penilaian sudah disubmit dan terkunci.');
        }
        if (!$summary['can_submit']) {
            throw new HttpException(422, implode(' ', $summary['blocking_reasons']));
        }

        $assignmentId = (int) $assignment['id'];
        $versionId = $this->rubricResolver->currentVersionId();

        $this->scores->markSubmitted($assignmentId, $versionId);

        $this->audit->log(
            'assessment.submitted',
            'assignments',
            $assignmentId,
            ['status' => $assignment['submission_status'] ?? 'draft'],
            ['status' => 'submitted', 'rubric_version_id' => $versionId],
            $ip,
            $ua
        );
    }

    /**
     * Buka kunci penilaian dosen (hanya Admin/Super Admin dengan alasan wajib).
     */
    public function unlock(int $assignmentId, int $adminId, string $reason, string $ip = '127.0.0.1', string $ua = ''): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new HttpException(422, 'Alasan buka kunci wajib diisi minimal 5 karakter.');
        }

        $assignment = $this->assignments->findById($assignmentId);
        if ($assignment === null) {
            throw new HttpException(404, 'Penugasan dosen tidak ditemukan.');
        }

        $before = ['status' => $assignment['submission_status'] ?? 'draft'];
        $this->scores->reopenSubmission($assignmentId, $adminId, $reason);

        $this->audit->log(
            'assessment.unlocked',
            'assignments',
            $assignmentId,
            $before,
            ['status' => 'reopened', 'reason' => $reason],
            $ip,
            $ua
        );
    }

    /**
     * Rata-rata T untuk satu assignment dan satu MK (hanya dari butir yang dinilai).
     *
     * @return array{avg: ?float, count: int, item_scores: array<string, int>}
     */
    public function computeCourseAverageForAssignment(int $assignmentId, int $studentId, int $courseId): array
    {
        $items = $this->mapper->itemsFor($studentId, $courseId);
        $pqrMap = $this->scores->getItemScoresMap($assignmentId, $courseId);
        $directMap = $this->scores->getDirectScoresMap($assignmentId, $courseId);

        $sum = 0.0;
        $count = 0;
        $perItem = [];

        foreach ($items as $item) {
            $key = $item['entry_type'] . ':' . $item['id'];
            $isDirect = in_array((string) $item['form_code'], self::DIRECT_FORMS, true);
            if ($isDirect && isset($directMap[$key]) && (int) ($directMap[$key]['is_selected'] ?? 1) === 1) {
                $t = (int) $directMap[$key]['t'];
                $sum += $t;
                $count++;
                $perItem[$key] = $t;
            } elseif (!$isDirect && isset($pqrMap[$key]) && (int) ($pqrMap[$key]['is_selected'] ?? 1) === 1) {
                $t = (int) $pqrMap[$key]['t'];
                $sum += $t;
                $count++;
                $perItem[$key] = $t;
            }
        }

        return [
            'avg' => $count > 0 ? round($sum / $count, 2) : null,
            'count' => $count,
            'item_scores' => $perItem,
        ];
    }
}
