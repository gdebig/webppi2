<?php

declare(strict_types=1);

use App\Controllers\Admin\AcademicController;
use App\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Controllers\Admin\MasterController;
use App\Controllers\Admin\RecapController;
use App\Controllers\Admin\ReportController;
use App\Controllers\Admin\StudentImportController;
use App\Controllers\Admin\StudentLecturerController;
use App\Controllers\Auth\CaptchaController;
use App\Controllers\Auth\LoginController;
use App\Controllers\Auth\PasswordController;
use App\Controllers\Auth\RegisterController;
use App\Controllers\Auth\RoleSwitchController;
use App\Controllers\Auth\SsoController;
use App\Controllers\Dosen\AssessmentController;
use App\Controllers\Dosen\DashboardController as DosenDashboardController;
use App\Controllers\Dosen\StudentController as DosenStudentController;
use App\Controllers\FileController;
use App\Controllers\Mahasiswa\DashboardController as MahasiswaDashboardController;
use App\Controllers\Mahasiswa\FairController;
use App\Controllers\Mahasiswa\GradeController;
use App\Controllers\Pii\FaipController;
use Core\Routing\Router;

return static function (Router $router): void {
    // Grup Publik (tanpa Authenticate)
    $router->group(['public' => true], static function (Router $r): void {
        $r->get('/', [LoginController::class, 'home'])->name('home');
        $r->get('/captcha', [CaptchaController::class, 'image'])->name('captcha.image');
        $r->get('/login', [LoginController::class, 'showLogin'])->name('login');
        $r->post('/login', [LoginController::class, 'login'])->name('login.post');
        $r->get('/register', [RegisterController::class, 'showRegister'])->name('register');
        $r->post('/register', [RegisterController::class, 'register'])->name('register.post');
        $r->get('/activate', [RegisterController::class, 'showActivate'])->name('activate');
        $r->post('/activate', [RegisterController::class, 'activate'])->name('activate.post');
        $r->get('/forgot-password', [PasswordController::class, 'showForgot'])->name('password.forgot');
        $r->post('/forgot-password', [PasswordController::class, 'sendReset'])->name('password.forgot.post');
        $r->get('/reset-password', [PasswordController::class, 'showReset'])->name('password.reset');
        $r->post('/reset-password', [PasswordController::class, 'reset'])->name('password.reset.post');
        $r->get('/sso/login', [SsoController::class, 'redirectToSso'])->name('sso.login');
        $r->get('/sso/callback', [SsoController::class, 'callback'])->name('sso.callback');
    });

    // Grup Terautentikasi Umum
    $router->group(['middleware' => ['auth']], static function (Router $r): void {
        $r->post('/logout', [LoginController::class, 'logout'])->name('logout');
        $r->post('/role/switch', [RoleSwitchController::class, 'switchRole'])->name('role.switch');
        $r->post('/impersonate/leave', [RoleSwitchController::class, 'leaveImpersonation'])->name('impersonate.leave');

        $r->get('/account/password', [PasswordController::class, 'showChange'])->name('account.password')->middleware('no_impersonate');
        $r->post('/account/password', [PasswordController::class, 'change'])->name('account.password.post')->middleware('no_impersonate');

        // Satu-satunya jalur akses berkas bukti (SECURITY.md 8.3)
        $r->get('/files/{public_id:uuid}', [FileController::class, 'show'])->name('files.show');
        $r->get('/files/{public_id:uuid}/download', [FileController::class, 'download'])->name('files.download');
    });

    // Grup Mahasiswa
    $router->group(['prefix' => '/mahasiswa', 'middleware' => ['auth', 'role:mahasiswa', 'period']], static function (Router $r): void {
        $r->get('/dashboard', [MahasiswaDashboardController::class, 'index'])->name('mahasiswa.dashboard');
        $r->get('/grades', [GradeController::class, 'index'])->name('mahasiswa.grades');

        // 18 Form FAIR
        $r->get('/fair/1.1', [FairController::class, 'showProfile'])->name('mahasiswa.fair.profile');
        $r->post('/fair/1.1', [FairController::class, 'saveProfile'])->name('mahasiswa.fair.profile.save');

        $r->get('/fair/7', [FairController::class, 'showStatement'])->name('mahasiswa.fair.statement');
        $r->post('/fair/7', [FairController::class, 'submitStatement'])->name('mahasiswa.fair.submit');

        $r->get('/fair/rekap', [FairController::class, 'showRecap'])->name('mahasiswa.fair.recap');
        $r->get('/fair/lampiran', [FairController::class, 'showAttachments'])->name('mahasiswa.fair.attachments');

        $r->get('/fair/{formCode}', [FairController::class, 'indexForm'])->name('mahasiswa.fair.index');
        $r->get('/fair/{formCode}/create', [FairController::class, 'createForm'])->name('mahasiswa.fair.create');
        $r->post('/fair/{formCode}', [FairController::class, 'storeEntry'])->name('mahasiswa.fair.store');
        $r->get('/fair/{formCode}/{id:int}/edit', [FairController::class, 'editForm'])->name('mahasiswa.fair.edit');
        $r->put('/fair/{formCode}/{id:int}', [FairController::class, 'updateEntry'])->name('mahasiswa.fair.update');
        $r->delete('/fair/{formCode}/{id:int}', [FairController::class, 'deleteEntry'])->name('mahasiswa.fair.delete');
    });

    // Grup Dosen (Pembimbing dan Penilai)
    $router->group(['prefix' => '/dosen', 'middleware' => ['auth', 'role:dosen', 'period']], static function (Router $r): void {
        $r->get('/dashboard', [DosenDashboardController::class, 'index'])->name('dosen.dashboard');
        $r->get('/students', [DosenStudentController::class, 'index'])->name('dosen.students');
        $r->get('/students/{student:int}/fair', [DosenStudentController::class, 'showFair'])->name('dosen.students.fair');
        $r->post('/students/{student:int}/revision-notes', [DosenStudentController::class, 'addRevisionNote'])->name('dosen.students.revision_note');
        $r->post('/students/{student:int}/return-draft', [DosenStudentController::class, 'returnToDraft'])->name('dosen.students.return_draft');

        $r->get('/students/{student:int}/assessment', [AssessmentController::class, 'summary'])->name('dosen.assessment.summary');
        $r->get('/students/{student:int}/courses/{course:slug}', [AssessmentController::class, 'showCourse'])->name('dosen.assessment.course');
        $r->post('/students/{student:int}/courses/{course:slug}/draft', [AssessmentController::class, 'saveDraft'])->name('dosen.assessment.draft');
        $r->post('/students/{student:int}/assessment/submit', [AssessmentController::class, 'submit'])->name('dosen.assessment.submit');
    });

    // Grup Admin & Super Admin (seluruh /admin/* diblokir saat impersonate — SECURITY.md 3)
    $router->group(['prefix' => '/admin', 'middleware' => ['auth', 'no_impersonate', 'role:admin,superadmin', 'period']], static function (Router $r): void {
        $r->get('/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

        // Akademik
        $r->get('/periods', [AcademicController::class, 'periods'])->name('admin.periods');
        $r->post('/periods', [AcademicController::class, 'storePeriod'])->name('admin.periods.store');
        $r->post('/periods/{id:int}/activate', [AcademicController::class, 'activatePeriod'])->name('admin.periods.activate');
        $r->post('/periods/{id:int}/close', [AcademicController::class, 'closePeriod'])->name('admin.periods.close');
        $r->post('/periods/{id:int}/reopen', [AcademicController::class, 'reopenPeriod'])->name('admin.periods.reopen');

        $r->get('/registration-windows', [AcademicController::class, 'windows'])->name('admin.windows');
        $r->post('/registration-windows', [AcademicController::class, 'storeWindow'])->name('admin.windows.store');
        $r->put('/registration-windows/{id:int}', [AcademicController::class, 'updateWindow'])->name('admin.windows.update');

        $r->get('/candidates', [AcademicController::class, 'candidates'])->name('admin.candidates');
        $r->post('/candidates/{student:int}/decide', [AcademicController::class, 'decideCandidate'])->name('admin.candidates.decide');

        // Import Mahasiswa
        $r->get('/imports', [StudentImportController::class, 'index'])->name('admin.imports');
        $r->get('/imports/template', [StudentImportController::class, 'template'])->name('admin.imports.template');
        $r->post('/imports/preview', [StudentImportController::class, 'uploadPreview'])->name('admin.imports.preview');
        $r->get('/imports/{id:int}', [StudentImportController::class, 'show'])->name('admin.imports.show');
        $r->post('/imports/{id:int}/commit', [StudentImportController::class, 'commit'])->name('admin.imports.commit');
        $r->get('/imports/{id:int}/errors', [StudentImportController::class, 'downloadErrors'])->name('admin.imports.errors');

        // Mahasiswa, Dosen, Penugasan, Impersonate
        $r->get('/students', [StudentLecturerController::class, 'students'])->name('admin.students');
        $r->get('/students/create', [StudentLecturerController::class, 'createStudent'])->name('admin.students.create');
        $r->post('/students', [StudentLecturerController::class, 'storeStudent'])->name('admin.students.store');
        $r->get('/students/{student:int}/edit', [StudentLecturerController::class, 'editStudent'])->name('admin.students.edit');
        $r->put('/students/{student:int}', [StudentLecturerController::class, 'updateStudent'])->name('admin.students.update');
        $r->delete('/students/{student:int}', [StudentLecturerController::class, 'deleteStudent'])->name('admin.students.delete');

        $r->get('/lecturers', [StudentLecturerController::class, 'lecturers'])->name('admin.lecturers');
        $r->get('/lecturers/create', [StudentLecturerController::class, 'createLecturer'])->name('admin.lecturers.create');
        $r->post('/lecturers', [StudentLecturerController::class, 'storeLecturer'])->name('admin.lecturers.store');
        $r->get('/lecturers/{user:int}/edit', [StudentLecturerController::class, 'editLecturer'])->name('admin.lecturers.edit');
        $r->put('/lecturers/{user:int}', [StudentLecturerController::class, 'updateLecturer'])->name('admin.lecturers.update');
        $r->delete('/lecturers/{user:int}', [StudentLecturerController::class, 'deleteLecturer'])->name('admin.lecturers.delete');

        $r->get('/assignments', [StudentLecturerController::class, 'assignments'])->name('admin.assignments');
        $r->post('/assignments', [StudentLecturerController::class, 'storeAssignments'])->name('admin.assignments.store');
        $r->post('/impersonate/{user:int}', [StudentLecturerController::class, 'impersonate'])->name('admin.impersonate');

        // Rekap, Konfirmasi, Buka Kunci, Nilai PK
        $r->get('/recap', [RecapController::class, 'index'])->name('admin.recap');
        $r->get('/recap/{student:int}', [RecapController::class, 'show'])->name('admin.recap.show');
        $r->post('/recap/{student:int}/decide', [RecapController::class, 'decide'])->name('admin.recap.decide');
        $r->post('/recap/{student:int}/confirm', [RecapController::class, 'confirm'])->name('admin.recap.confirm');
        $r->post('/recap/{student:int}/reopen-final', [RecapController::class, 'reopenFinal'])->name('admin.recap.reopen_final');
        $r->post('/recap/{student:int}/pk-grade', [RecapController::class, 'savePkGrade'])->name('admin.recap.pk_grade');
        $r->post('/assignments/{assignment:int}/unlock', [RecapController::class, 'unlockAssignment'])->name('admin.assignments.unlock');

        // 5 Laporan Admin
        $r->get('/reports/by-course', [ReportController::class, 'byCourse'])->name('admin.reports.by_course');
        $r->get('/reports/students/{student:int}', [ReportController::class, 'byStudent'])->name('admin.reports.by_student');
        $r->get('/reports/all-students', [ReportController::class, 'allStudents'])->name('admin.reports.all_students');
        $r->get('/reports/progress', [ReportController::class, 'progress'])->name('admin.reports.progress');
        $r->get('/reports/calibration', [ReportController::class, 'calibration'])->name('admin.reports.calibration');

        // Master Data & Sistem
        $r->get('/master/courses', [MasterController::class, 'courses'])->name('admin.master.courses');
        $r->post('/master/courses', [MasterController::class, 'storeCourse'])->name('admin.master.courses.store');
        $r->put('/master/courses/{id:int}', [MasterController::class, 'updateCourse'])->name('admin.master.courses.update');
        $r->delete('/master/courses/{id:int}', [MasterController::class, 'deleteCourse'])->name('admin.master.courses.delete');

        $r->get('/master/mappings', [MasterController::class, 'mappings'])->name('admin.master.mappings');
        $r->post('/master/mappings', [MasterController::class, 'storeMapping'])->name('admin.master.mappings.store');
        $r->put('/master/mappings/{id:int}', [MasterController::class, 'updateMapping'])->name('admin.master.mappings.update');
        $r->delete('/master/mappings/{id:int}', [MasterController::class, 'deleteMapping'])->name('admin.master.mappings.delete');

        $r->get('/master/rubrics', [MasterController::class, 'rubrics'])->name('admin.master.rubrics');
        $r->post('/master/rubrics', [MasterController::class, 'storeRubricRule'])->name('admin.master.rubrics.store');
        $r->put('/master/rubrics/{id:int}', [MasterController::class, 'updateRubricRule'])->name('admin.master.rubrics.update');
        $r->delete('/master/rubrics/{id:int}', [MasterController::class, 'deleteRubricRule'])->name('admin.master.rubrics.delete');

        $r->get('/master/references', [MasterController::class, 'references'])->name('admin.master.references');
        $r->post('/master/references', [MasterController::class, 'storeReference'])->name('admin.master.references.store');
        $r->put('/master/references/{id:int}', [MasterController::class, 'updateReference'])->name('admin.master.references.update');
        $r->delete('/master/references/{id:int}', [MasterController::class, 'deleteReference'])->name('admin.master.references.delete');

        $r->get('/master/grade-scales', [MasterController::class, 'gradeScales'])->name('admin.master.grade_scales');
        $r->post('/master/grade-scales', [MasterController::class, 'saveGradeScales'])->name('admin.master.grade_scales.save');
        $r->post('/master/grade-scales/item', [MasterController::class, 'storeGradeScaleItem'])->name('admin.master.grade_scales.store');
        $r->put('/master/grade-scales/{id:int}', [MasterController::class, 'updateGradeScaleItem'])->name('admin.master.grade_scales.update');
        $r->delete('/master/grade-scales/{id:int}', [MasterController::class, 'deleteGradeScaleItem'])->name('admin.master.grade_scales.delete');

        $r->get('/settings', [MasterController::class, 'settings'])->name('admin.settings');
        $r->post('/settings', [MasterController::class, 'updateSettings'])->name('admin.settings.update');

        $r->get('/users', [MasterController::class, 'users'])->name('admin.users');
        $r->post('/users', [MasterController::class, 'storeUser'])->name('admin.users.store');
        $r->put('/users/{user:int}/roles', [MasterController::class, 'updateUserRoles'])->name('admin.users.roles');

        $r->get('/audit-logs', [MasterController::class, 'auditLogs'])->name('admin.audit_logs');
    });

    // Grup Admin PII (+ Admin/SuperAdmin untuk kirim FAIP, diblokir saat impersonate)
    $router->group(['prefix' => '/pii', 'middleware' => ['auth', 'no_impersonate', 'role:admin_pii,admin,superadmin', 'period']], static function (Router $r): void {
        $r->get('/participants', [FaipController::class, 'index'])->name('pii.participants');
        $r->post('/participants/{student:int}/send-faip', [FaipController::class, 'send'])->name('pii.send');
    });
};
