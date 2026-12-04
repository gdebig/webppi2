<?php

declare(strict_types=1);

namespace Database\Seeders;

use Core\Database\Connection;

final class DatabaseSeeder
{
    public function run(Connection $conn): void
    {
        // Tanpa akun bawaan dengan password tetap (SECURITY.md 9.2)
        (new RoleSeeder())->run($conn);
        (new RefOptionSeeder())->run($conn);
        (new CompetencySeeder())->run($conn);
        (new RubricSeeder())->run($conn);
        (new CourseSeeder())->run($conn);
        (new CourseMappingSeeder())->run($conn);
        (new GradeScaleSeeder())->run($conn);
        (new SettingSeeder())->run($conn);
    }
}
