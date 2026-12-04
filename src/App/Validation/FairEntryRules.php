<?php

declare(strict_types=1);

namespace App\Validation;

use App\Repositories\ReferenceRepository;

final class FairEntryRules
{
    /**
     * Aturan validasi I.1 Data Pribadi.
     *
     * @return array<string, string|list<string>>
     */
    public static function profile(): array
    {
        return [
            'birth_place' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|in:L,P',
            'nik' => 'nullable|string|max:40',
            'address' => 'nullable|string|plain_max:500',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'work_institution' => 'nullable|string|max:190',
            'work_position' => 'nullable|string|max:150',
            'work_address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:40',
            'bio_html' => 'nullable|string|plain_max:5000',
        ];
    }

    /**
     * Mengembalikan aturan validasi untuk form 1.2–6, dengan pilihan dropdown diambil dinamis dari `ref_options` (FR-FAIR-02).
     *
     * @return array<string, string|list<string>>
     */
    public static function forForm(string $formCode, ReferenceRepository $refs, int $maxKb = 2048): array
    {
        $in = static fn (string $group): string => 'in:' . implode(',', $refs->allowedCodes($group));
        $evidence = 'nullable|file|mimetypes:application/pdf,image/jpeg,image/png|max_kb:' . $maxKb;

        return match ($formCode) {
            '1.2' => [
                'degree_code' => ['required', $in('edu_degree')],
                'institution' => 'required|string|max:190',
                'faculty' => 'nullable|string|max:150',
                'major' => 'required|string|max:150',
                'city' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'graduation_year' => 'required|int|between:1950,2035',
                'degree_title' => 'nullable|string|max:50',
                'thesis_title' => 'nullable|string|max:300',
                'gpa' => 'required|numeric|between:0,4',
                'honors' => 'nullable|string|max:100',
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'nullable|array',
                'evidence' => $evidence,
            ],
            '1.3' => [
                'name' => 'required|string|max:190',
                'org_type_code' => ['required', $in('org_type')],
                'city' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'start_year' => 'required|int|between:1950,2035',
                'end_year' => 'nullable|int|between:1950,2035',
                'duration_code' => ['required', $in('org_duration')],
                'position_code' => ['required', $in('org_position')],
                'org_level_code' => ['required', $in('org_level')],
                'scope_code' => ['required', $in('org_scope')],
                'activity_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '1.4' => [
                'award_year' => 'required|int|between:1950,2035',
                'award_month' => 'nullable|int|between:1,12',
                'name' => 'required|string|max:200',
                'institution' => 'required|string|max:190',
                'city' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'award_level_code' => ['required', $in('award_level')],
                'institute_level_code' => ['required', $in('institute_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '1.5' => [
                'name' => 'required|string|max:200',
                'organizer' => 'required|string|max:190',
                'city' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'training_year' => 'required|int|between:1950,2035',
                'training_month' => 'nullable|int|between:1,12',
                'hours_code' => ['required', $in('training_hours')],
                'level_code' => ['required', $in('training_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '1.6' => [
                'name' => 'required|string|max:200',
                'organizer' => 'required|string|max:190',
                'city' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'cert_year' => 'required|int|between:1950,2035',
                'cert_month' => 'nullable|int|between:1,12',
                'hours_code' => ['required', $in('training_hours')],
                'level_code' => ['required', $in('training_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '2.1' => [
                'name' => 'required|string|max:150',
                'address' => 'required|string|max:300',
                'city' => 'nullable|string|max:100',
                'province' => 'nullable|string|max:100',
                'country' => 'nullable|string|max:100',
                'phone' => 'required|string|max:40',
                'email' => 'required|email|max:190',
                'relationship' => 'required|string|max:150',
            ],
            '2.2' => [
                'opinion_html' => 'required|string|plain_max:5000',
            ],
            '3' => [
                'start_date' => 'required|date',
                'end_date' => 'nullable|date',
                'is_current' => 'nullable|bool',
                'duration_code' => ['required', $in('qual_duration')],
                'institution' => 'required|string|max:190',
                'position_title' => 'required|string|max:150',
                'position_code' => ['required', $in('qual_position')],
                'project_name' => 'required|string|max:200',
                'client_name' => 'nullable|string|max:190',
                'location' => 'nullable|string|max:150',
                'project_value_code' => ['required', $in('qual_project_value')],
                'responsibility_value_code' => ['required', $in('qual_project_value')],
                'hr_code' => ['required', $in('qual_hr')],
                'difficulty_code' => ['required', $in('difficulty_level')],
                'scale_code' => ['required', $in('difficulty_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '4' => [
                'start_year' => 'required|int|between:1950,2035',
                'end_year' => 'nullable|int|between:1950,2035',
                'period_code' => ['required', $in('teach_period')],
                'institution' => 'required|string|max:190',
                'subject' => 'required|string|max:200',
                'location' => 'nullable|string|max:150',
                'position_code' => ['required', $in('teach_position')],
                'sks_code' => ['required', $in('teach_sks')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '5.1' => [
                'title' => 'required|string|max:300',
                'media_name' => 'required|string|max:190',
                'media_level_code' => ['required', $in('pub_level')],
                'pub_year' => 'required|int|between:1950,2035',
                'pub_month' => 'nullable|int|between:1,12',
                'difficulty_code' => ['required', $in('difficulty_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '5.2' => [
                'title' => 'required|string|max:300',
                'seminar_name' => 'required|string|max:200',
                'organizer' => 'required|string|max:190',
                'location' => 'nullable|string|max:150',
                'paper_year' => 'required|int|between:1950,2035',
                'paper_month' => 'nullable|int|between:1,12',
                'level_code' => ['required', $in('seminar_level')],
                'difficulty_code' => ['required', $in('difficulty_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '5.3' => [
                'seminar_name' => 'required|string|max:200',
                'organizer' => 'required|string|max:190',
                'location' => 'nullable|string|max:150',
                'seminar_year' => 'required|int|between:1950,2035',
                'seminar_month' => 'nullable|int|between:1,12',
                'role_code' => ['required', $in('seminar_role')],
                'level_code' => ['required', $in('seminar_level')],
                'difficulty_code' => ['required', $in('difficulty_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '5.4' => [
                'title' => 'required|string|max:300',
                'pub_year' => 'required|int|between:1950,2035',
                'pub_month' => 'nullable|int|between:1,12',
                'media_name' => 'nullable|string|max:190',
                'pub_level_code' => ['required', $in('pub_level')],
                'difficulty_code' => ['required', $in('difficulty_level')],
                'description_html' => 'nullable|string|plain_max:5000',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            '6' => [
                'language_name' => 'required|string|max:100',
                'lang_type_code' => ['required', $in('lang_type')],
                'verbal_skill_code' => ['required', $in('lang_verbal')],
                'writing_type' => 'nullable|string|max:100',
                'test_score' => 'nullable|string|max:80',
                'competency_ids' => 'required|array|min:1',
                'evidence' => $evidence,
            ],
            default => [],
        };
    }
}
