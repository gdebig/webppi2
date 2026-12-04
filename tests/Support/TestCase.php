<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use Core\Application;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Http\Client\FakeHttpClient;
use Core\Http\Client\HttpClientInterface;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Csrf;
use Core\Security\Hasher;
use Core\Session\SessionManager;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;
    protected Connection $db;

    protected function setUp(): void
    {
        parent::setUp();

        $bootstrap = require dirname(__DIR__, 2) . '/src/bootstrap.php';
        $this->app = $bootstrap(dirname(__DIR__, 2));
        $this->db = $this->app->make(Connection::class);
        $this->db->beginTransaction();

        $this->app->make(SessionManager::class)->start();
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    /**
     * @param list<string> $roles
     * @return array<string, mixed>
     */
    protected function createUser(
        string $name,
        string $username,
        string $email,
        array $roles = ['mahasiswa'],
        string $status = 'active',
        string $password = 'PasswordKuat123!',
    ): array {
        $users = $this->app->make(UserRepository::class);
        $hasher = $this->app->make(Hasher::class);

        $id = $users->create([
            'name' => $name,
            'username' => $username,
            'email' => strtolower($email),
            'password' => $hasher->hash($password),
            'must_change_password' => 0,
            'status' => $status,
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);
        $users->syncRoles($id, $roles);

        $created = $users->findById($id);
        \assert($created !== null);

        return $created;
    }

    /**
     * @return array<string, mixed>
     */
    protected function createActivePeriod(string $year = '2026/2027', string $semester = 'gasal'): array
    {
        $periods = $this->app->make(AcademicPeriodRepository::class);
        $existing = $periods->findByYearAndSemester($year, $semester);
        if ($existing !== null) {
            $periods->activate((int) $existing['id']);
            $reloaded = $periods->findById((int) $existing['id']);
            \assert($reloaded !== null);

            return $reloaded;
        }

        $id = $periods->create([
            'academic_year' => $year,
            'semester' => $semester,
            'starts_on' => '2026-09-01',
            'ends_on' => '2027-02-28',
            'is_active' => 0,
            'is_closed' => 0,
        ]);
        $periods->activate($id);
        $created = $periods->findById($id);
        \assert($created !== null);

        return $created;
    }

    /**
     * @return array{user: array<string, mixed>, student: array<string, mixed>}
     */
    protected function createStudent(
        string $name,
        string $username,
        string $email,
        int $periodId,
        string $fairStatus = 'draft',
    ): array {
        $user = $this->createUser($name, $username, $email, ['mahasiswa']);
        $students = $this->app->make(StudentRepository::class);
        $sid = $students->create([
            'user_id' => (int) $user['id'],
            'cohort_year' => 2026,
            'track' => 'rpl',
            'admitted_period_id' => $periodId,
            'fair_status' => $fairStatus,
            'faip_id' => 'FAIP-' . $user['id'],
            'faip_cert_type' => 'IPP',
        ]);
        $student = $students->findById($sid);
        \assert($student !== null);

        return ['user' => $user, 'student' => $student];
    }

    protected function actingAs(int $userId, string $role): void
    {
        $this->app->make(Auth::class)->login($userId, $role);
    }

    protected function csrfToken(): string
    {
        return $this->app->make(Csrf::class)->token();
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    protected function postWithCsrf(string $uri, array $post = [], array $headers = []): Response
    {
        $post['_token'] = $this->csrfToken();
        $req = Request::create('POST', $uri, [], $post, $headers);

        return $this->app->handle($req);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     */
    protected function getRequest(string $uri, array $query = [], array $headers = []): Response
    {
        return $this->app->handle(Request::create('GET', $uri, $query, [], $headers));
    }

    protected function fakeHttp(): FakeHttpClient
    {
        $client = $this->app->make(HttpClientInterface::class);
        \assert($client instanceof FakeHttpClient);

        return $client;
    }
}
