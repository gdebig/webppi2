<?php

declare(strict_types=1);

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'superadmin';
    case Admin = 'admin';
    case Dosen = 'dosen';
    case Mahasiswa = 'mahasiswa';
    case Calon = 'calon';
    case AdminPii = 'admin_pii';

    public function rank(): int
    {
        return match ($this) {
            self::SuperAdmin => 40,
            self::Admin => 30,
            self::Dosen => 20,
            self::Mahasiswa => 10,
            self::Calon => 5,
            self::AdminPii => 0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin Prodi',
            self::Dosen => 'Dosen',
            self::Mahasiswa => 'Mahasiswa',
            self::Calon => 'Calon Peserta',
            self::AdminPii => 'Admin PII',
        };
    }

    public function dashboardPath(): string
    {
        return match ($this) {
            self::SuperAdmin, self::Admin => '/admin/dashboard',
            self::Dosen => '/dosen/dashboard',
            self::Mahasiswa => '/mahasiswa/dashboard',
            self::AdminPii => '/pii/participants',
            self::Calon => '/login',
        };
    }

    public function isHierarchical(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Dosen, self::Mahasiswa], true);
    }
}
