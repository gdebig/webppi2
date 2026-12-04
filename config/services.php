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
use App\Jobs\ImportStudentsJob;
use App\Middleware\Authenticate;
use App\Middleware\BlockWhileImpersonating;
use App\Middleware\EnsureActivePeriod;
use App\Middleware\RequireRole;
use App\Middleware\SecurityHeaders;
use App\Middleware\StartSession;
use App\Middleware\VerifyCsrf;
use App\Policies\AssessmentPolicy;
use App\Policies\FairEntryPolicy;
use App\Policies\FilePolicy;
use App\Policies\ReportPolicy;
use App\Policies\StudentPolicy;
use App\Policies\UserPolicy;
use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CourseRepository;
use App\Repositories\FairEntryRepository;
use App\Repositories\FileRepository;
use App\Repositories\RecapRepository;
use App\Repositories\ReferenceRepository;
use App\Repositories\RubricRepository;
use App\Repositories\ScoringRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentImportRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Academic\AcademicService;
use App\Services\Admin\AdminMemberService;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthService;
use App\Services\Auth\ImpersonationService;
use App\Services\Auth\RoleSwitchService;
use App\Services\Courses\CourseMappingService;
use App\Services\Faip\FaipService;
use App\Services\Fair\FairService;
use App\Services\Import\StudentImportService;
use App\Services\Legacy\LegacyImportService;
use App\Services\Recap\RecapService;
use App\Services\Recap\StudiKasusCalculator;
use App\Services\Report\ReportExportService;
use App\Services\Scoring\RubricResolver;
use App\Services\Scoring\ScoringService;
use Core\Application;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Database\Connection;
use Core\Http\Client\CurlHttpClient;
use Core\Http\Client\FakeHttpClient;
use Core\Http\Client\HttpClientInterface;
use Core\Log\Logger;
use Core\Mail\FakeMailer;
use Core\Mail\Mailer;
use Core\Mail\MailerInterface;
use Core\Queue\JobRepository;
use Core\Queue\Worker;
use Core\Routing\Router;
use Core\Security\Captcha;
use Core\Security\Csrf;
use Core\Security\Hasher;
use Core\Security\HtmlSanitizer;
use Core\Security\RateLimiter;
use Core\Session\Flash;
use Core\Session\SessionManager;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;
use Core\Validation\Validator;
use Core\View\View;

return static function (Application $app): void {
    $appCfg = require $app->basePath('config/app.php');
    $dbCfg = require $app->basePath('config/database.php');
    $sessCfg = require $app->basePath('config/session.php');
    $secCfg = require $app->basePath('config/security.php');
    $mailCfg = require $app->basePath('config/mail.php');

    $isTesting = ($appCfg['env'] ?? '') === 'testing';

    // Core singletons
    $app->singleton(Clock::class, static fn (): Clock => new Clock((string) ($appCfg['timezone'] ?? 'Asia/Jakarta')));

    $app->singleton(Connection::class, static fn (): Connection => Connection::fromConfig($dbCfg['default']));

    $app->singleton(Logger::class, static fn (Application $a): Logger => new Logger(
        $a->basePath('storage/logs'),
        $a->make(Clock::class)
    ));

    $app->singleton(PrivateStorage::class, static fn (Application $a): PrivateStorage => new PrivateStorage(
        $a->basePath('storage/private')
    ));

    $app->singleton(HttpClientInterface::class, static fn (): HttpClientInterface => $isTesting ? new FakeHttpClient() : new CurlHttpClient());

    $app->singleton(MailerInterface::class, static function (Application $a) use ($mailCfg, $isTesting): MailerInterface {
        $driver = strtolower((string) ($mailCfg['driver'] ?? 'log'));
        if ($isTesting || $driver === 'fake') {
            return new FakeMailer();
        }
        if ($driver === 'log') {
            return new FakeMailer($a->basePath('storage/logs/mail.log'));
        }

        return new Mailer($mailCfg);
    });

    $app->singleton(SessionManager::class, static fn (Application $a): SessionManager => new SessionManager(
        $isTesting ? null : $a->make(Connection::class),
        $a->make(Clock::class),
        (string) ($sessCfg['cookie_name'] ?? '__Host-webppi'),
        (bool) ($sessCfg['secure'] ?? true),
        (int) ($sessCfg['idle_seconds'] ?? 1800),
        $isTesting
    ));

    $app->singleton(Flash::class, static fn (Application $a): Flash => new Flash($a->make(SessionManager::class)));
    $app->singleton(Csrf::class, static fn (Application $a): Csrf => new Csrf($a->make(SessionManager::class)));

    $app->singleton(Hasher::class, static fn (Application $a): Hasher => new Hasher(
        $a->make(HttpClientInterface::class),
        (bool) ($secCfg['hibp_check_enabled'] ?? true)
    ));

    $app->singleton(RateLimiter::class, static fn (Application $a): RateLimiter => new RateLimiter(
        $a->make(Connection::class),
        $a->make(Clock::class)
    ));

    $app->singleton(Captcha::class, static fn (Application $a): Captcha => new Captcha(
        $a->make(SessionManager::class),
        $a->make(Clock::class)
    ));

    $app->singleton(HtmlSanitizer::class, static fn (Application $a): HtmlSanitizer => new HtmlSanitizer(
        $isTesting ? null : $a->basePath('storage/cache/htmlpurifier')
    ));

    $app->singleton(Validator::class, static fn (Application $a): Validator => new Validator($a->make(Connection::class)));

    $app->singleton(View::class, static fn (Application $a): View => new View(
        $a->basePath('views'),
        $a->basePath('lang/id'),
        $a->basePath('public')
    ));

    $app->singleton(JobRepository::class, static fn (Application $a): JobRepository => new JobRepository(
        $a->make(Connection::class),
        $a->make(Clock::class)
    ));

    // Repositories
    $app->singleton(UserRepository::class, static fn (Application $a): UserRepository => new UserRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(AuditLogRepository::class, static fn (Application $a): AuditLogRepository => new AuditLogRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(SettingRepository::class, static fn (Application $a): SettingRepository => new SettingRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(AcademicPeriodRepository::class, static fn (Application $a): AcademicPeriodRepository => new AcademicPeriodRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(StudentRepository::class, static fn (Application $a): StudentRepository => new StudentRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(AssignmentRepository::class, static fn (Application $a): AssignmentRepository => new AssignmentRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(ReferenceRepository::class, static fn (Application $a): ReferenceRepository => new ReferenceRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(FairEntryRepository::class, static fn (Application $a): FairEntryRepository => new FairEntryRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(FileRepository::class, static fn (Application $a): FileRepository => new FileRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(CourseRepository::class, static fn (Application $a): CourseRepository => new CourseRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(RubricRepository::class, static fn (Application $a): RubricRepository => new RubricRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(ScoringRepository::class, static fn (Application $a): ScoringRepository => new ScoringRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(RecapRepository::class, static fn (Application $a): RecapRepository => new RecapRepository($a->make(Connection::class), $a->make(Clock::class)));
    $app->singleton(StudentImportRepository::class, static fn (Application $a): StudentImportRepository => new StudentImportRepository($a->make(Connection::class), $a->make(Clock::class)));

    // Auth & Gate + Policies
    $app->singleton(Auth::class, static function (Application $a): Auth {
        $users = $a->make(UserRepository::class);

        return new Auth(
            $a->make(SessionManager::class),
            static fn (int $id): ?array => $users->findById($id)
        );
    });

    $app->singleton(Gate::class, static function (Application $a): Gate {
        $gate = new Gate($a->make(Auth::class));
        $gate->registerPolicy('student', new StudentPolicy($a->make(AssignmentRepository::class)));
        $gate->registerPolicy('fair', new FairEntryPolicy($a->make(AssignmentRepository::class)));
        $gate->registerPolicy('assessment', new AssessmentPolicy());
        $gate->registerPolicy('file', new FilePolicy($a->make(StudentRepository::class), $a->make(AssignmentRepository::class)));
        $gate->registerPolicy('report', new ReportPolicy());
        $gate->registerPolicy('user', new UserPolicy());

        return $gate;
    });

    // Domain Services
    $app->singleton(AuditLogger::class, static fn (Application $a): AuditLogger => new AuditLogger(
        $a->make(AuditLogRepository::class),
        $a->make(Auth::class)
    ));

    $app->singleton(RoleSwitchService::class, static fn (Application $a): RoleSwitchService => new RoleSwitchService(
        $a->make(UserRepository::class),
        $a->make(Auth::class),
        $a->make(SessionManager::class),
        $a->make(Csrf::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(ImpersonationService::class, static fn (Application $a): ImpersonationService => new ImpersonationService(
        $a->make(Connection::class),
        $a->make(UserRepository::class),
        $a->make(Auth::class),
        $a->make(Csrf::class),
        $a->make(Clock::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(AuthService::class, static fn (Application $a): AuthService => new AuthService(
        $a->make(Connection::class),
        $a->make(UserRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(SettingRepository::class),
        $a->make(Auth::class),
        $a->make(Csrf::class),
        $a->make(Hasher::class),
        $a->make(RateLimiter::class),
        $a->make(Captcha::class),
        $a->make(MailerInterface::class),
        $a->make(AuditLogger::class),
        $a->make(Clock::class),
        (string) ($appCfg['url'] ?? 'http://webppi.test')
    ));

    $app->singleton(AcademicService::class, static fn (Application $a): AcademicService => new AcademicService(
        $a->make(Connection::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(StudentRepository::class),
        $a->make(UserRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(AdminMemberService::class, static fn (Application $a): AdminMemberService => new AdminMemberService(
        $a->make(Connection::class),
        $a->make(UserRepository::class),
        $a->make(StudentRepository::class),
        $a->make(SettingRepository::class),
        $a->make(Hasher::class),
        $a->make(Auth::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(RubricResolver::class, static fn (Application $a): RubricResolver => new RubricResolver($a->make(RubricRepository::class)));

    $app->singleton(CourseMappingService::class, static fn (Application $a): CourseMappingService => new CourseMappingService(
        $a->make(CourseRepository::class),
        $a->make(FairEntryRepository::class)
    ));

    $app->singleton(FairService::class, static fn (Application $a): FairService => new FairService(
        $a->make(Connection::class),
        $a->make(FairEntryRepository::class),
        $a->make(StudentRepository::class),
        $a->make(ReferenceRepository::class),
        $a->make(FileRepository::class),
        $a->make(SettingRepository::class),
        $a->make(RubricResolver::class),
        $a->make(HtmlSanitizer::class),
        $a->make(PrivateStorage::class),
        $a->make(Auth::class),
        $a->make(AuditLogger::class),
        $a->make(Clock::class)
    ));

    $app->singleton(ScoringService::class, static fn (Application $a): ScoringService => new ScoringService(
        $a->make(Connection::class),
        $a->make(CourseRepository::class),
        $a->make(CourseMappingService::class),
        $a->make(FairEntryRepository::class),
        $a->make(ScoringRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(RubricResolver::class),
        $a->make(Auth::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(StudiKasusCalculator::class, static fn (Application $a): StudiKasusCalculator => new StudiKasusCalculator($a->make(SettingRepository::class)));

    $app->singleton(RecapService::class, static fn (Application $a): RecapService => new RecapService(
        $a->make(Connection::class),
        $a->make(CourseRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(CourseMappingService::class),
        $a->make(ScoringService::class),
        $a->make(ScoringRepository::class),
        $a->make(RecapRepository::class),
        $a->make(SettingRepository::class),
        $a->make(StudiKasusCalculator::class),
        $a->make(RubricResolver::class),
        $a->make(AuditLogger::class),
        $a->make(Clock::class)
    ));

    $app->singleton(ReportExportService::class, static fn (Application $a): ReportExportService => new ReportExportService(
        $a->make(AuditLogger::class),
        $a->make(Clock::class)
    ));

    $app->singleton(StudentImportService::class, static fn (Application $a): StudentImportService => new StudentImportService(
        $a->make(Connection::class),
        $a->make(StudentImportRepository::class),
        $a->make(UserRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(PrivateStorage::class),
        $a->make(JobRepository::class),
        $a->make(Hasher::class),
        $a->make(MailerInterface::class),
        $a->make(AuditLogger::class),
        $a->make(Clock::class),
        (string) ($appCfg['url'] ?? 'http://webppi.test')
    ));

    $app->singleton(FaipService::class, static fn (Application $a): FaipService => new FaipService(
        $a->make(StudentRepository::class),
        $a->make(FairEntryRepository::class),
        $a->make(SettingRepository::class),
        $a->make(HttpClientInterface::class),
        $a->make(AuditLogger::class),
        $a->make(Clock::class),
        (string) ($secCfg['faip']['api_url'] ?? ''),
        (string) ($secCfg['faip']['api_key'] ?? ''),
        (string) ($secCfg['faip']['api_secret'] ?? '')
    ));

    $app->singleton(LegacyImportService::class, static fn (Application $a): LegacyImportService => new LegacyImportService(
        $a->make(Connection::class),
        $a->make(PrivateStorage::class),
        $a->make(Clock::class)
    ));

    $app->singleton(Worker::class, static function (Application $a): Worker {
        $worker = new Worker($a->make(JobRepository::class), $a->make(Logger::class));
        $worker->register(ImportStudentsJob::class, new ImportStudentsJob($a->make(StudentImportService::class)));

        return $worker;
    });

    // Controllers
    $app->singleton(FileController::class, static fn (Application $a): FileController => new FileController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(FileRepository::class),
        $a->make(PrivateStorage::class),
        $a->make(RateLimiter::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(CaptchaController::class, static fn (Application $a): CaptchaController => new CaptchaController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(Captcha::class)
    ));

    $app->singleton(LoginController::class, static fn (Application $a): LoginController => new LoginController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AuthService::class),
        (bool) ($secCfg['sso']['enabled'] ?? false)
    ));

    $app->singleton(RegisterController::class, static fn (Application $a): RegisterController => new RegisterController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(AuthService::class)
    ));

    $app->singleton(PasswordController::class, static fn (Application $a): PasswordController => new PasswordController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AuthService::class),
        $a->make(UserRepository::class),
        $a->make(SettingRepository::class),
        $a->make(Hasher::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(SsoController::class, static fn (Application $a): SsoController => new SsoController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AuthService::class),
        $a->make(HttpClientInterface::class),
        (bool) ($secCfg['sso']['enabled'] ?? false),
        (string) ($secCfg['sso']['base_url'] ?? ''),
        (string) ($secCfg['sso']['service_url'] ?? '')
    ));

    $app->singleton(RoleSwitchController::class, static fn (Application $a): RoleSwitchController => new RoleSwitchController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(RoleSwitchService::class),
        $a->make(ImpersonationService::class)
    ));

    $app->singleton(MahasiswaDashboardController::class, static fn (Application $a): MahasiswaDashboardController => new MahasiswaDashboardController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentRepository::class),
        $a->make(FairEntryRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(AcademicPeriodRepository::class)
    ));

    $app->singleton(FairController::class, static fn (Application $a): FairController => new FairController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentRepository::class),
        $a->make(FairEntryRepository::class),
        $a->make(ReferenceRepository::class),
        $a->make(FileRepository::class),
        $a->make(SettingRepository::class),
        $a->make(FairService::class)
    ));

    $app->singleton(GradeController::class, static fn (Application $a): GradeController => new GradeController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentRepository::class),
        $a->make(RecapRepository::class)
    ));

    $app->singleton(DosenDashboardController::class, static fn (Application $a): DosenDashboardController => new DosenDashboardController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(AssignmentRepository::class)
    ));

    $app->singleton(DosenStudentController::class, static fn (Application $a): DosenStudentController => new DosenStudentController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(FairEntryRepository::class),
        $a->make(FairService::class)
    ));

    $app->singleton(AssessmentController::class, static fn (Application $a): AssessmentController => new AssessmentController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(CourseRepository::class),
        $a->make(ScoringService::class)
    ));

    $app->singleton(AdminDashboardController::class, static fn (Application $a): AdminDashboardController => new AdminDashboardController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(Connection::class),
        $a->make(AcademicPeriodRepository::class)
    ));

    $app->singleton(AcademicController::class, static fn (Application $a): AcademicController => new AcademicController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AcademicService::class),
        $a->make(AuditLogger::class),
        $a->make(HtmlSanitizer::class)
    ));

    $app->singleton(StudentImportController::class, static fn (Application $a): StudentImportController => new StudentImportController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentImportRepository::class),
        $a->make(StudentImportService::class),
        $a->make(PrivateStorage::class)
    ));

    $app->singleton(StudentLecturerController::class, static fn (Application $a): StudentLecturerController => new StudentLecturerController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentRepository::class),
        $a->make(UserRepository::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(AcademicService::class),
        $a->make(AdminMemberService::class),
        $a->make(ImpersonationService::class),
        $a->make(ReportExportService::class)
    ));

    $app->singleton(RecapController::class, static fn (Application $a): RecapController => new RecapController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(StudentRepository::class),
        $a->make(CourseRepository::class),
        $a->make(ScoringRepository::class),
        $a->make(ScoringService::class),
        $a->make(RecapService::class),
        $a->make(AuditLogger::class),
        $a->make(HtmlSanitizer::class)
    ));

    $app->singleton(ReportController::class, static fn (Application $a): ReportController => new ReportController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(CourseRepository::class),
        $a->make(StudentRepository::class),
        $a->make(AssignmentRepository::class),
        $a->make(RecapRepository::class),
        $a->make(ReportExportService::class)
    ));

    $app->singleton(MasterController::class, static fn (Application $a): MasterController => new MasterController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(CourseRepository::class),
        $a->make(RubricRepository::class),
        $a->make(ReferenceRepository::class),
        $a->make(SettingRepository::class),
        $a->make(UserRepository::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(AuditLogRepository::class),
        $a->make(Hasher::class),
        $a->make(AuditLogger::class)
    ));

    $app->singleton(FaipController::class, static fn (Application $a): FaipController => new FaipController(
        $a->make(View::class),
        $a->make(Auth::class),
        $a->make(Gate::class),
        $a->make(Validator::class),
        $a->make(Flash::class),
        $a->make(StudentRepository::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(SettingRepository::class),
        $a->make(FaipService::class)
    ));

    // Middleware aliases & global pipeline
    $app->registerMiddlewareAlias('headers', static fn (Application $a): SecurityHeaders => new SecurityHeaders($a->make(Auth::class)));
    $app->registerMiddlewareAlias('session', static fn (Application $a): StartSession => new StartSession(
        $a->make(SessionManager::class),
        $a->make(Csrf::class),
        $a->make(Auth::class),
        $a->make(Flash::class),
        $a->make(View::class),
        $a->make(AcademicPeriodRepository::class),
        $a->make(RoleSwitchService::class),
        $a->make(ImpersonationService::class)
    ));
    $app->registerMiddlewareAlias('csrf', static fn (Application $a): VerifyCsrf => new VerifyCsrf($a->make(Csrf::class)));
    $app->registerMiddlewareAlias('auth', static fn (Application $a): Authenticate => new Authenticate($a->make(Auth::class)));
    $app->registerMiddlewareAlias('role', static fn (Application $a, string $param): RequireRole => new RequireRole(
        $a->make(Auth::class),
        array_values(array_filter(array_map('trim', explode(',', $param))))
    ));
    $app->registerMiddlewareAlias('period', static fn (Application $a): EnsureActivePeriod => new EnsureActivePeriod($a->make(AcademicPeriodRepository::class)));
    $app->registerMiddlewareAlias('no_impersonate', static fn (Application $a): BlockWhileImpersonating => new BlockWhileImpersonating($a->make(Auth::class)));

    $app->setGlobalMiddlewares(['headers', 'session', 'csrf']);

    // Router
    $app->singleton(Router::class, static function () use ($app): Router {
        $router = new Router();
        $registerRoutes = require $app->basePath('config/routes.php');
        $registerRoutes($router);

        return $router;
    });
};
