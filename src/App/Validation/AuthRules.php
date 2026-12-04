<?php

declare(strict_types=1);

namespace App\Validation;

final class AuthRules
{
    /** @return array<string, string|list<string>> */
    public static function login(): array
    {
        return [
            'identifier' => 'required|string|max:190',
            'password' => 'required|string|max:200',
            'captcha' => 'required|string|max:20',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function register(): array
    {
        return [
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:190|unique:users,email',
            'username' => 'required|string|min:3|max:60|unique:users,username',
            'npm' => 'nullable|string|max:40',
            'registration_number' => 'required|string|max:60',
            'phone' => 'nullable|string|max:40',
            'track' => 'required|in:rpl,reguler',
            'password' => 'required|string|min:10|max:200|confirmed',
            'captcha' => 'required|string|max:20',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function forgotPassword(): array
    {
        return [
            'email' => 'required|email|max:190',
            'captcha' => 'required|string|max:20',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function resetPassword(): array
    {
        return [
            'token' => 'required|string|max:128',
            'password' => 'required|string|min:10|max:200|confirmed',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function changePassword(): array
    {
        return [
            'current_password' => 'required|string|max:200',
            'password' => 'required|string|min:10|max:200|confirmed',
        ];
    }

    /** @return array<string, string|list<string>> */
    public static function switchRole(): array
    {
        return [
            'role' => 'required|in:superadmin,admin,dosen,mahasiswa',
        ];
    }
}
