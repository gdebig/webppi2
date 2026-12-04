<?php

declare(strict_types=1);

namespace App\Repositories;

use Core\Database\Connection;
use Core\Support\Clock;

final class ScoringRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Upsert per (assignment, course, entry). Tidak pernah menghapus baris milik assignment lain (AGENTS.md #7).
     */
    public function upsertItemScore(
        int $assignmentId,
        int $courseId,
        string $entryType,
        int $entryId,
        int $p,
        int $q,
        int $r,
        int $suggestedP,
        int $suggestedQ,
        int $suggestedR,
        ?string $deviationReason,
        ?int $updatedBy,
        bool $isSelected = true,
    ): int {
        $now = $this->clock->nowSql();
        $this->db->table('item_scores')->upsert([
            'assignment_id' => $assignmentId,
            'course_id' => $courseId,
            'entry_type' => $entryType,
            'entry_id' => $entryId,
            'p' => $p,
            'q' => $q,
            'r' => $r,
            'is_selected' => $isSelected ? 1 : 0,
            'suggested_p' => $suggestedP,
            'suggested_q' => $suggestedQ,
            'suggested_r' => $suggestedR,
            'deviation_reason' => $deviationReason,
            'updated_by' => $updatedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['p', 'q', 'r', 'is_selected', 'suggested_p', 'suggested_q', 'suggested_r', 'deviation_reason', 'updated_by', 'updated_at']);

        // Baca kembali kolom generated `t` dari database
        return (int) $this->db->fetchColumn(
            'SELECT t FROM item_scores WHERE assignment_id = ? AND course_id = ? AND entry_type = ? AND entry_id = ?',
            [$assignmentId, $courseId, $entryType, $entryId]
        );
    }

    public function upsertDirectScore(
        int $assignmentId,
        int $courseId,
        string $entryType,
        int $entryId,
        string $level,
        int $t,
        ?string $deviationReason,
        ?int $updatedBy,
        bool $isSelected = true,
    ): int {
        $now = $this->clock->nowSql();
        $this->db->table('direct_scores')->upsert([
            'assignment_id' => $assignmentId,
            'course_id' => $courseId,
            'entry_type' => $entryType,
            'entry_id' => $entryId,
            'level' => $level,
            't' => $t,
            'is_selected' => $isSelected ? 1 : 0,
            'deviation_reason' => $deviationReason,
            'updated_by' => $updatedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['level', 't', 'is_selected', 'deviation_reason', 'updated_by', 'updated_at']);

        return $t;
    }

    /**
     * @return array<string, array<string, mixed>> key: "{entry_type}:{entry_id}"
     */
    public function getItemScoresMap(int $assignmentId, int $courseId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM item_scores WHERE assignment_id = ? AND course_id = ?',
            [$assignmentId, $courseId]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row['entry_type'] . ':' . $row['entry_id']] = $row;
        }

        return $map;
    }

    /**
     * @return array<string, array<string, mixed>> key: "{entry_type}:{entry_id}"
     */
    public function getDirectScoresMap(int $assignmentId, int $courseId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM direct_scores WHERE assignment_id = ? AND course_id = ?',
            [$assignmentId, $courseId]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row['entry_type'] . ':' . $row['entry_id']] = $row;
        }

        return $map;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSubmission(int $assignmentId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM assessment_submissions WHERE assignment_id = ? LIMIT 1',
            [$assignmentId]
        );
    }

    public function markSubmitted(int $assignmentId, int $rubricVersionId): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('assessment_submissions')->upsert([
            'assignment_id' => $assignmentId,
            'status' => 'submitted',
            'submitted_at' => $now,
            'rubric_version_id' => $rubricVersionId,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['status', 'submitted_at', 'rubric_version_id', 'updated_at']);
    }

    public function reopenSubmission(int $assignmentId, int $adminId, string $reason): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('assessment_submissions')->upsert([
            'assignment_id' => $assignmentId,
            'status' => 'reopened',
            'reopened_by' => $adminId,
            'reopened_at' => $now,
            'reopen_reason' => $reason,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['status', 'reopened_by', 'reopened_at', 'reopen_reason', 'updated_at']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPkGrade(int $studentId, int $periodId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM pk_grades WHERE student_id = ? AND academic_period_id = ? LIMIT 1',
            [$studentId, $periodId]
        );
    }

    public function savePkGrade(int $studentId, int $periodId, float $score, ?string $letter, ?string $notes, ?int $recordedBy): void
    {
        $now = $this->clock->nowSql();
        $this->db->table('pk_grades')->upsert([
            'student_id' => $studentId,
            'academic_period_id' => $periodId,
            'score' => $score,
            'letter' => $letter,
            'assessor_notes' => $notes,
            'recorded_by' => $recordedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['score', 'letter', 'assessor_notes', 'recorded_by', 'updated_at']);
    }
}
