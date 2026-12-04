<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class RoleSeeder
{
    public function run(Connection $conn): void
    {
        $roles = [
            ['slug' => 'superadmin', 'name' => 'Super Admin', 'rank' => 40],
            ['slug' => 'admin', 'name' => 'Admin Prodi', 'rank' => 30],
            ['slug' => 'dosen', 'name' => 'Dosen', 'rank' => 20],
            ['slug' => 'mahasiswa', 'name' => 'Mahasiswa', 'rank' => 10],
            ['slug' => 'calon', 'name' => 'Calon Peserta', 'rank' => 5],
            ['slug' => 'admin_pii', 'name' => 'Admin PII', 'rank' => 0],
        ];

        foreach ($roles as $role) {
            $conn->table('roles')->upsert($role, ['name', 'rank']);
        }
    }
}
