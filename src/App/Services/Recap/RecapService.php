<?php

declare(strict_types=1);

namespace App\Services\Recap;

use App\Repositories\AssignmentRepository;
use App\Repositories\CourseRepository;
use App\Repositories\RecapRepository;
use App\Repositories\ScoringRepository;
use App\Repositories\SettingRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Courses\CourseMappingService;
use App\Services\Scoring\RubricResolver;
use App\Services\Scoring\ScoringService;
use Core\Database\Connection;
use Core\Http\HttpException;
use Core\Support\Clock;

final class RecapService
{
    public function __construct(
        private readonly Connection $db,
        private readonly CourseRepository $courses,
        private readonly AssignmentRepository $assignments,
        private readonly CourseMappingService $mapper,
        private readonly ScoringService $scoring,
        private readonly ScoringRepository $scores,
        private readonly RecapRepository $recaps,
        private readonly SettingRepository $settings,
        private readonly StudiKasusCalculator $skCalculator,
        private readonly RubricResolver $rubricResolver,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Menghitung rekap 6 MK untuk seorang mahasiswa pada suatu periode (FR-RECAP-01 s.d. FR-RECAP-05).
     *
     * @return array<string, mixed>
     */
    public function studentRecap(int $studentId, int $periodId): array
    {
        $threshold = $this->settings->getFloat('score.difference_threshold', 2.0);
        $pembimbing = $this->assignments->findActiveByRole($studentId, $periodId, 'pembimbing');
        $penilai = $this->assignments->findActiveByRole($studentId, $periodId, 'penilai');

        $pembSubmitted = $pembimbing !== null && ($pembimbing['submission_status'] ?? 'draft') === 'submitted';
        $penSubmitted = $penilai !== null && ($penilai['submission_status'] ?? 'draft') === 'submitted';
        $bothSubmitted = $pembSubmitted && $penSubmitted;

        $pkRow = $this->scores->findPkGrade($studentId, $periodId);
        $pkScore = $pkRow !== null ? (float) $pkRow['score'] : null;

        $existingFinals = [];
        foreach ($this->recaps->finalGradesForStudent($studentId, $periodId) as $fg) {
            $existingFinals[(int) $fg['course_id']] = $fg;
        }

        $courseRows = [];
        $hasUnresolvedDiff = false;

        foreach ($this->courses->allCourses() as $course) {
            $courseId = (int) $course['id'];
            $code = (string) $course['code'];
            $decision = $this->recaps->latestDecision($studentId, $periodId, $courseId);
            $finalRow = $existingFinals[$courseId] ?? null;

            if ($code === 'PK') {
                $letter = $pkScore !== null ? ($pkRow['letter'] ?? $this->courses->resolveLetter($pkScore, $periodId)) : null;
                $courseRows[] = [
                    'course' => $course,
                    'avg_pembimbing' => null,
                    'avg_penilai' => null,
                    'difference' => 0.0,
                    'exceeds_threshold' => false,
                    'needs_decision' => false,
                    'combined_value' => $pkScore,
                    'letter' => $letter,
                    'source' => 'pk_module',
                    'decision' => null,
                    'final_grade' => $finalRow,
                    'top_diffs' => [],
                ];
                continue;
            }

            $avgPemb = null;
            $avgPen = null;
            $pembItems = [];
            $penItems = [];

            if ($pembimbing !== null) {
                $resPemb = $this->scoring->computeCourseAverageForAssignment((int) $pembimbing['id'], $studentId, $courseId);
                $avgPemb = $resPemb['avg'];
                $pembItems = $resPemb['item_scores'];
            }
            if ($penilai !== null) {
                $resPen = $this->scoring->computeCourseAverageForAssignment((int) $penilai['id'], $studentId, $courseId);
                $avgPen = $resPen['avg'];
                $penItems = $resPen['item_scores'];
            }

            // Khusus Studi Kasus (SK): hitung komponen dokumen 1–6, V.4 Inovasi, dan nilai PK sesuai bobot settings
            if ($code === 'SK') {
                $avgPemb = $this->computeStudiKasusForAssignment($pembimbing, $studentId, $courseId, $pkScore);
                $avgPen = $this->computeStudiKasusForAssignment($penilai, $studentId, $courseId, $pkScore);
            }

            $diff = ($avgPemb !== null && $avgPen !== null) ? round(abs($avgPemb - $avgPen), 2) : null;
            $exceeds = $diff !== null && $diff > $threshold;

            // Cek apakah ada keputusan override terbaru setelah kedua dosen submit
            $hasOverride = $decision !== null && (string) $decision['action'] === 'override' && $decision['override_value'] !== null;
            $needsDecision = $bothSubmitted && $exceeds && !$hasOverride;
            if ($needsDecision) {
                $hasUnresolvedDiff = true;
            }

            if ($hasOverride) {
                $combined = round((float) $decision['override_value'], 2);
                $source = 'admin_decision';
            } elseif ($avgPemb !== null && $avgPen !== null) {
                $combined = round(($avgPemb + $avgPen) / 2.0, 2);
                $source = 'average';
            } else {
                $combined = null;
                $source = 'average';
            }

            // 5 butir dengan selisih T terbesar (DESIGN.md 7.3)
            $topDiffs = $this->topItemDifferences($studentId, $courseId, $pembItems, $penItems);

            $courseRows[] = [
                'course' => $course,
                'avg_pembimbing' => $avgPemb,
                'avg_penilai' => $avgPen,
                'difference' => $diff,
                'exceeds_threshold' => $exceeds,
                'needs_decision' => $needsDecision,
                'combined_value' => $combined,
                'letter' => $this->courses->resolveLetter($combined, $periodId),
                'source' => $source,
                'decision' => $decision,
                'final_grade' => $finalRow,
                'top_diffs' => $topDiffs,
            ];
        }

        $isConfirmed = count($existingFinals) > 0;
        $canConfirm = $bothSubmitted && !$hasUnresolvedDiff && !$isConfirmed;

        return [
            'threshold' => $threshold,
            'pembimbing' => $pembimbing,
            'penilai' => $penilai,
            'both_submitted' => $bothSubmitted,
            'has_unresolved_diff' => $hasUnresolvedDiff,
            'is_confirmed' => $isConfirmed,
            'can_confirm' => $canConfirm,
            'courses' => $courseRows,
        ];
    }

    /**
     * Keputusan Admin untuk selisih di atas threshold (FR-RECAP-02):
     * - action = 'reopen': membuka kembali nilai kedua dosen dengan catatan.
     * - action = 'override': menetapkan nilai akhir MK dengan alasan wajib.
     */
    public function decide(
        int $studentId,
        int $periodId,
        int $courseId,
        string $action,
        ?float $overrideValue,
        string $reason,
        int $adminId,
        string $ip = '127.0.0.1',
        string $ua = '',
    ): void {
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new HttpException(422, 'Alasan keputusan wajib diisi minimal 5 karakter.');
        }

        if ($action === 'override') {
            if ($overrideValue === null || $overrideValue < 1.0 || $overrideValue > 64.0) {
                throw new HttpException(422, 'Nilai ketetapan Admin harus antara 1 dan 64.');
            }
        } elseif ($action !== 'reopen') {
            throw new HttpException(422, 'Aksi keputusan tidak valid.');
        }

        $this->db->transaction(function () use ($studentId, $periodId, $courseId, $action, $overrideValue, $reason, $adminId, $ip, $ua): void {
            $decisionId = $this->recaps->recordDecision(
                $studentId,
                $periodId,
                $courseId,
                $action,
                $action === 'override' ? round((float) $overrideValue, 2) : null,
                $reason,
                $adminId
            );

            if ($action === 'reopen') {
                foreach (['pembimbing', 'penilai'] as $role) {
                    $as = $this->assignments->findActiveByRole($studentId, $periodId, $role);
                    if ($as !== null) {
                        $this->scores->reopenSubmission((int) $as['id'], $adminId, 'Tinjau ulang selisih nilai: ' . $reason);
                    }
                }
            }

            $this->audit->log(
                'recap.decided',
                'recap_decisions',
                $decisionId,
                null,
                [
                    'student_id' => $studentId,
                    'period_id' => $periodId,
                    'course_id' => $courseId,
                    'action' => $action,
                    'override_value' => $overrideValue,
                    'reason' => $reason,
                ],
                $ip,
                $ua
            );
        });
    }

    /**
     * Konfirmasi nilai akhir semua 6 MK dalam satu transaksi (FR-RECAP-03).
     * Selalu menghitung ulang semua angka di server; menolak bila belum kedua dosen submit
     * atau masih ada selisih di atas threshold yang belum diputuskan.
     */
    public function confirm(int $studentId, int $periodId, int $adminId, string $ip = '127.0.0.1', string $ua = ''): void
    {
        $recap = $this->studentRecap($studentId, $periodId);
        if (!$recap['both_submitted']) {
            throw new HttpException(422, 'Konfirmasi ditolak: kedua dosen (Pembimbing dan Penilai) harus sudah submit.');
        }
        if ($recap['has_unresolved_diff']) {
            throw new HttpException(422, 'Konfirmasi ditolak: masih ada mata kuliah dengan selisih di atas threshold yang belum diputuskan.');
        }

        $rubricVersionId = $this->rubricResolver->currentVersionId();
        $now = $this->clock->nowSql();

        $this->db->transaction(function () use ($recap, $studentId, $periodId, $adminId, $rubricVersionId, $now, $ip, $ua): void {
            $savedSummary = [];
            foreach ($recap['courses'] as $row) {
                $course = $row['course'];
                $finalVal = $row['combined_value'];
                if ($finalVal === null) {
                    continue;
                }
                $letter = $this->courses->resolveLetter((float) $finalVal, $periodId) ?? 'C';
                $decisionReason = is_array($row['decision'] ?? null) ? ($row['decision']['reason'] ?? null) : null;

                $this->recaps->upsertFinalGrade([
                    'student_id' => $studentId,
                    'academic_period_id' => $periodId,
                    'course_id' => (int) $course['id'],
                    'avg_pembimbing' => $row['avg_pembimbing'],
                    'avg_penilai' => $row['avg_penilai'],
                    'difference' => $row['difference'],
                    'final_value' => (float) $finalVal,
                    'letter' => $letter,
                    'source' => (string) $row['source'],
                    'reason' => $decisionReason,
                    'confirmed_by' => $adminId,
                    'confirmed_at' => $now,
                    'rubric_version_id' => $rubricVersionId > 0 ? $rubricVersionId : null,
                ]);

                $savedSummary[(string) $course['code']] = ['value' => (float) $finalVal, 'letter' => $letter];
            }

            $this->audit->log(
                'recap.confirmed',
                'students',
                $studentId,
                null,
                ['period_id' => $periodId, 'grades' => $savedSummary],
                $ip,
                $ua
            );
        });
    }

    /**
     * Super Admin membuka kembali nilai akhir yang sudah dikonfirmasi ke riwayat (ARCHITECTURE.md 6).
     */
    public function reopenFinalGrades(int $studentId, int $periodId, string $reason, int $superAdminId, string $ip = '127.0.0.1', string $ua = ''): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new HttpException(422, 'Alasan pembukaan kembali nilai akhir wajib diisi.');
        }

        $archived = $this->recaps->archiveAndDeleteFinalGrades($studentId, $periodId, $reason, $superAdminId);
        $this->audit->log(
            'recap.final_reopened',
            'students',
            $studentId,
            ['archived_rows' => $archived],
            ['period_id' => $periodId, 'reason' => $reason],
            $ip,
            $ua
        );
    }

    /**
     * @param array<string, mixed>|null $assignment
     */
    private function computeStudiKasusForAssignment(?array $assignment, int $studentId, int $courseId, ?float $pkScore): ?float
    {
        if ($assignment === null) {
            return null;
        }

        $assignmentId = (int) $assignment['id'];
        $items = $this->mapper->itemsFor($studentId, $courseId);
        $pqrMap = $this->scores->getItemScoresMap($assignmentId, $courseId);

        $portfolioSum = 0.0;
        $portfolioCount = 0;
        $innovSum = 0.0;
        $innovCount = 0;

        foreach ($items as $item) {
            $key = $item['entry_type'] . ':' . $item['id'];
            if (!isset($pqrMap[$key]) || (int) ($pqrMap[$key]['is_selected'] ?? 1) !== 1) {
                continue;
            }
            $t = (float) $pqrMap[$key]['t'];
            if ((string) $item['form_code'] === '5.4') {
                $innovSum += $t;
                $innovCount++;
            } else {
                $portfolioSum += $t;
                $portfolioCount++;
            }
        }

        $portfolioAvg = $portfolioCount > 0 ? round($portfolioSum / $portfolioCount, 2) : null;
        $innovAvg = $innovCount > 0 ? round($innovSum / $innovCount, 2) : null;

        if ($portfolioAvg === null && $innovAvg === null) {
            return null;
        }

        $calc = $this->skCalculator->calculate($portfolioAvg, $innovAvg, $pkScore);

        return $calc['value'];
    }

    /**
     * @param array<string, int> $pembItems
     * @param array<string, int> $penItems
     * @return list<array{entry_key: string, label: string, t_pembimbing: ?int, t_penilai: ?int, diff: int}>
     */
    private function topItemDifferences(int $studentId, int $courseId, array $pembItems, array $penItems): array
    {
        $items = $this->mapper->itemsFor($studentId, $courseId);
        $diffs = [];

        foreach ($items as $item) {
            $key = $item['entry_type'] . ':' . $item['id'];
            $tp = $pembItems[$key] ?? null;
            $tn = $penItems[$key] ?? null;
            if ($tp === null && $tn === null) {
                continue;
            }
            $d = ($tp !== null && $tn !== null) ? abs($tp - $tn) : 0;
            $diffs[] = [
                'entry_key' => $key,
                'label' => ($item['form_label'] ?? '') . ' — ' . ($item['title_preview'] ?? ''),
                't_pembimbing' => $tp,
                't_penilai' => $tn,
                'diff' => $d,
            ];
        }

        usort($diffs, static fn (array $a, array $b): int => $b['diff'] <=> $a['diff']);

        return array_slice($diffs, 0, 5);
    }
}
