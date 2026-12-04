<?php

declare(strict_types=1);

namespace App\Validation;

final class AdminRules
{
    /** @return array<string, string|list<string>> */
    public static function storePeriod(): array
    {
        return [
            'academic_year' => 'required|string|regex:/^[0-9]{4}\/[0-9]{4}$/',
            'semester' => 'required|in:gasal,genap',
            'starts_on' => 'required|date',
            'ends_on' => 'required|date',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeWindow(): array
    {
        return [
            'academic_period_id' => 'required|int|exists:academic_periods,id',
            'track' => 'required|in:rpl,reguler',
            'opens_at' => 'required|date',
            'closes_at' => 'required|date',
            'quota' => 'nullable|int|between:1,5000',
            'message' => 'nullable|string|plain_max:1000',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function assignLecturer(): array
    {
        return [
            'student_ids' => 'required|array|min:1',
            'academic_period_id' => 'required|int|exists:academic_periods,id',
            'pembimbing_id' => 'nullable|int|exists:users,id',
            'penilai_id' => 'nullable|int|exists:users,id',
            'confirm_replace' => 'nullable|bool',
            'reason' => 'nullable|string|max:500',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function decideRecap(): array
    {
        return [
            'course_id' => 'required|int|exists:courses,id',
            'action' => 'required|in:reopen,override',
            'override_value' => 'nullable|numeric|between:1,64',
            'reason' => 'required|string|min:5|max:500',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function savePkGrade(): array
    {
        return [
            'score' => 'required|numeric|between:1,64',
            'assessor_notes' => 'nullable|string|plain_max:350',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function reasonOnly(): array
    {
        return [
            'reason' => 'required|string|min:5|max:500',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function impersonate(): array
    {
        return [
            'reason' => 'required|string|min:5|max:500',
            'as_role' => 'nullable|in:mahasiswa,dosen',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeUser(): array
    {
        return [
            'name' => 'required|string|max:150',
            'username' => 'required|string|min:3|max:60|unique:users,username',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => 'required|string|min:10|max:200',
            'nip' => 'nullable|string|max:40',
            'npm' => 'nullable|string|max:40',
            'unit' => 'nullable|string|max:120',
            'status' => 'required|in:active,inactive,pending',
            'roles' => 'required|array|min:1',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function updateUserRoles(): array
    {
        return [
            'roles' => 'required|array|min:1',
            'status' => 'required|in:active,inactive,pending,rejected',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeStudent(): array
    {
        return [
            'name' => 'required|string|max:150',
            'username' => 'required|string|min:3|max:60|unique:users,username',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => 'required|string|min:10|max:200',
            'npm' => 'required|string|max:40|unique:users,npm',
            'registration_number' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:40',
            'cohort_year' => 'required|int|between:2000,2040',
            'track' => 'required|in:rpl,reguler',
            'admitted_period_id' => 'nullable|int|exists:academic_periods,id',
            'faip_id' => 'nullable|string|max:80',
            'faip_cert_type' => 'nullable|in:IPP,IPM,IPU',
            'status' => 'required|in:active,inactive,pending',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function updateStudent(int $ignoreUserId): array
    {
        return [
            'name' => 'required|string|max:150',
            'username' => 'required|string|min:3|max:60|unique:users,username,' . $ignoreUserId,
            'email' => 'required|email|max:190|unique:users,email,' . $ignoreUserId,
            'password' => 'nullable|string|min:10|max:200',
            'npm' => 'required|string|max:40|unique:users,npm,' . $ignoreUserId,
            'registration_number' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:40',
            'cohort_year' => 'required|int|between:2000,2040',
            'track' => 'required|in:rpl,reguler',
            'admitted_period_id' => 'nullable|int|exists:academic_periods,id',
            'faip_id' => 'nullable|string|max:80',
            'faip_cert_type' => 'nullable|in:IPP,IPM,IPU',
            'status' => 'required|in:active,inactive,pending,rejected',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeLecturer(): array
    {
        return [
            'name' => 'required|string|max:150',
            'username' => 'required|string|min:3|max:60|unique:users,username',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => 'required|string|min:10|max:200',
            'nip' => 'nullable|string|max:40',
            'phone' => 'nullable|string|max:40',
            'unit' => 'nullable|string|max:120',
            'status' => 'required|in:active,inactive',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function updateLecturer(int $ignoreUserId): array
    {
        return [
            'name' => 'required|string|max:150',
            'username' => 'required|string|min:3|max:60|unique:users,username,' . $ignoreUserId,
            'email' => 'required|email|max:190|unique:users,email,' . $ignoreUserId,
            'password' => 'nullable|string|min:10|max:200',
            'nip' => 'nullable|string|max:40',
            'phone' => 'nullable|string|max:40',
            'unit' => 'nullable|string|max:120',
            'status' => 'required|in:active,inactive',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeCourse(): array
    {
        return [
            'code' => 'required|string|max:16|regex:/^[A-Za-z0-9_-]+$/|unique:courses,code',
            'name' => 'required|string|max:150',
            'sks' => 'required|int|between:1,24',
            'min_items' => 'required|int|between:0,50',
            'sort_order' => 'nullable|int|between:0,255',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function updateCourse(int $ignoreId): array
    {
        return [
            'code' => 'nullable|string|max:16|regex:/^[A-Za-z0-9_-]+$/|unique:courses,code,' . $ignoreId,
            'name' => 'required|string|max:150',
            'sks' => 'required|int|between:1,24',
            'min_items' => 'required|int|between:0,50',
            'sort_order' => 'nullable|int|between:0,255',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function saveMapping(): array
    {
        return [
            'course_id' => 'required|int|exists:courses,id',
            'form_code' => 'required|string|max:20',
            'competency_patterns' => 'nullable|string|max:500',
            'all_entries' => 'nullable|bool',
            'extra_role' => 'nullable|in:peserta,pemateri',
            'is_active' => 'nullable|bool',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function storeRubricRule(): array
    {
        return [
            'rubric_version_id' => 'nullable|int|exists:rubric_versions,id',
            'form_code' => 'required|string|max:20',
            'factor' => 'required|in:P,Q,R,T',
            'source_field' => 'required|string|max:80',
            'match_value' => 'nullable|string|max:80',
            'range_min' => 'nullable|numeric',
            'range_max' => 'nullable|numeric',
            'score' => 'required|int|between:1,64',
            'explanation' => 'required|string|max:300',
            'sort_order' => 'nullable|int|between:0,9999',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function updateRubricRule(): array
    {
        return [
            'form_code' => 'nullable|string|max:20',
            'factor' => 'nullable|in:P,Q,R,T',
            'source_field' => 'nullable|string|max:80',
            'match_value' => 'nullable|string|max:80',
            'range_min' => 'nullable|numeric',
            'range_max' => 'nullable|numeric',
            'score' => 'required|int|between:1,64',
            'explanation' => 'required|string|max:300',
            'sort_order' => 'nullable|int|between:0,9999',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function saveReference(): array
    {
        return [
            'option_group' => 'required|string|max:60|regex:/^[a-zA-Z0-9_-]+$/',
            'code' => 'required|string|max:40|regex:/^[a-zA-Z0-9_.-]+$/',
            'label' => 'required|string|max:150',
            'sort_order' => 'nullable|int|between:0,9999',
            'is_active' => 'nullable|bool',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function saveGradeScaleItem(): array
    {
        return [
            'period_id' => 'nullable|int|exists:academic_periods,id',
            'letter' => 'required|string|max:5',
            'upper_bound' => 'required|numeric|between:0,64',
            'sort_order' => 'nullable|int|between:0,255',
        ];
    }
}
