<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Repositories\CourseRepository;
use App\Repositories\FairEntryRepository;

final class CourseMappingService
{
    public function __construct(
        private readonly CourseRepository $courses,
        private readonly FairEntryRepository $entries,
    ) {
    }

    /**
     * Mengembalikan daftar butir FAIR identik untuk Pembimbing dan Penilai
     * berdasarkan tabel `course_mappings` (FR-SCORE-10, ARCHITECTURE.md 5.2).
     *
     * @return list<array<string, mixed>>
     */
    public function itemsFor(int $studentId, int $courseId): array
    {
        $mappings = $this->courses->mappingsForCourse($courseId);
        $collected = [];
        $seen = [];

        foreach ($mappings as $mapping) {
            $formCode = (string) $mapping['form_code'];
            if (!isset(FairEntryRepository::FORM_META[$formCode])) {
                continue;
            }

            /** @var list<string>|null $patterns */
            $patterns = is_array($mapping['competency_patterns_arr'] ?? null)
                ? $mapping['competency_patterns_arr']
                : null;
            $allEntries = (int) ($mapping['all_entries'] ?? 0) === 1;
            /** @var array<string, string>|null $extra */
            $extra = is_array($mapping['extra_condition_arr'] ?? null)
                ? $mapping['extra_condition_arr']
                : null;

            $rows = $this->entries->findForCourseMapping($studentId, $formCode, $patterns, $allEntries, $extra);
            foreach ($rows as $row) {
                $key = $row['entry_type'] . ':' . $row['id'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $collected[] = $row;
            }
        }

        // Urutkan sesuai urutan baku form 1.2–6
        $formOrder = array_flip(FairEntryRepository::formCodes());
        usort($collected, static function (array $a, array $b) use ($formOrder): int {
            $oa = $formOrder[(string) $a['form_code']] ?? 99;
            $ob = $formOrder[(string) $b['form_code']] ?? 99;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return ((int) $a['id']) <=> ((int) $b['id']);
        });

        return $collected;
    }

    /**
     * Mengelompokkan butir per form sesuai urutan 1–15 (FR-SCORE-03).
     *
     * @return array<int|string, array{form_code: string, form_label: string, items: list<array<string, mixed>>}>
     */
    public function groupedItemsFor(int $studentId, int $courseId): array
    {
        $grouped = [];
        foreach ($this->itemsFor($studentId, $courseId) as $item) {
            $code = (string) $item['form_code'];
            if (!isset($grouped[$code])) {
                $grouped[$code] = [
                    'form_code' => $code,
                    'form_label' => (string) $item['form_label'],
                    'items' => [],
                ];
            }
            $grouped[$code]['items'][] = $item;
        }

        return $grouped;
    }
}
