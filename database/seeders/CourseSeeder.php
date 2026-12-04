<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class CourseSeeder
{
    public function run(Connection $conn): void
    {
        // PENDING-DECISION: PRD 9.4 — Syarat minimum per MK sebelum dosen boleh submit (min_items dapat diubah Admin)
        $courses = [
            ['code' => 'PROF', 'name' => 'Profesionalisme', 'sks' => 2, 'sort_order' => 1, 'min_items' => 1],
            ['code' => 'ETIK', 'name' => 'Kode Etik dan Etika Profesi Insinyur', 'sks' => 2, 'sort_order' => 2, 'min_items' => 1],
            ['code' => 'K3LL', 'name' => 'Keselamatan, Kesehatan Kerja dan Lingkungan', 'sks' => 2, 'sort_order' => 3, 'min_items' => 1],
            ['code' => 'SEM', 'name' => 'Pemateri pada Seminar, Workshop, dan Diskusi', 'sks' => 2, 'sort_order' => 4, 'min_items' => 1],
            ['code' => 'SK', 'name' => 'Studi Kasus', 'sks' => 4, 'sort_order' => 5, 'min_items' => 1],
            ['code' => 'PK', 'name' => 'Praktik Keinsinyuran', 'sks' => 12, 'sort_order' => 6, 'min_items' => 0],
        ];

        foreach ($courses as $course) {
            $conn->table('courses')->upsert($course, ['name', 'sks', 'sort_order', 'min_items']);
        }
    }
}
