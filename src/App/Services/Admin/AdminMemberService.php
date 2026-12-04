<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\Role;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Http\HttpException;
use Core\Security\Hasher;

final class AdminMemberService
{
    public function __construct(
        private readonly Connection $db,
        private readonly UserRepository $users,
        private readonly StudentRepository $students,
        private readonly SettingRepository $settings,
        private readonly Hasher $hasher,
        private readonly Auth $auth,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createStudent(array $data, string $ip, string $ua): int
    {
        $password = (string) $data['password'];
        $this->assertStrongPassword($password);

        return $this->db->transaction(function () use ($data, $password, $ip, $ua): int {
            $userId = $this->users->create([
                'name' => (string) $data['name'],
                'username' => (string) $data['username'],
                'email' => strtolower((string) $data['email']),
                'password' => $this->hasher->hash($password),
                'must_change_password' => 1,
                'npm' => (string) $data['npm'],
                'registration_number' => $data['registration_number'] ?? null,
                'phone' => $data['phone'] ?? null,
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $this->users->attachRole($userId, Role::Mahasiswa->value);

            $studentId = $this->students->create([
                'user_id' => $userId,
                'cohort_year' => (int) $data['cohort_year'],
                'track' => (string) $data['track'],
                'admitted_period_id' => is_int($data['admitted_period_id'] ?? null) ? $data['admitted_period_id'] : null,
                'fair_status' => 'draft',
                'faip_id' => $data['faip_id'] ?? null,
                'faip_cert_type' => (string) ($data['faip_cert_type'] ?? 'IPP'),
            ]);

            $this->audit->log(
                'student.created',
                'students',
                $studentId,
                null,
                ['user_id' => $userId, 'npm' => $data['npm'], 'name' => $data['name'], 'track' => $data['track']],
                $ip,
                $ua
            );

            return $studentId;
        });
    }

    /**
     * @param array<string, mixed> $student
     * @param array<string, mixed> $data
     */
    public function updateStudent(array $student, array $data, string $ip, string $ua): void
    {
        $studentId = (int) $student['id'];
        $userId = (int) $student['user_id'];

        $userUpdate = [
            'name' => (string) $data['name'],
            'username' => (string) $data['username'],
            'email' => strtolower((string) $data['email']),
            'npm' => (string) $data['npm'],
            'registration_number' => $data['registration_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'status' => (string) ($data['status'] ?? 'active'),
        ];

        $newPassword = is_string($data['password'] ?? null) ? trim($data['password']) : '';
        if ($newPassword !== '') {
            $this->assertStrongPassword($newPassword);
            $userUpdate['password'] = $this->hasher->hash($newPassword);
        }

        $studentUpdate = [
            'cohort_year' => (int) $data['cohort_year'],
            'track' => (string) $data['track'],
            'admitted_period_id' => is_int($data['admitted_period_id'] ?? null) ? $data['admitted_period_id'] : null,
            'faip_id' => $data['faip_id'] ?? null,
            'faip_cert_type' => (string) ($data['faip_cert_type'] ?? 'IPP'),
        ];

        $before = [
            'name' => $student['name'],
            'email' => $student['email'],
            'npm' => $student['npm'],
            'cohort_year' => $student['cohort_year'],
            'track' => $student['track'],
            'status' => $student['user_status'],
        ];

        $this->db->transaction(function () use ($userId, $studentId, $userUpdate, $studentUpdate, $before, $data, $ip, $ua): void {
            $this->users->update($userId, $userUpdate);
            $this->students->update($studentId, $studentUpdate);

            $this->audit->log(
                'student.updated',
                'students',
                $studentId,
                $before,
                ['name' => $data['name'], 'npm' => $data['npm'], 'cohort_year' => $data['cohort_year'], 'track' => $data['track'], 'status' => $data['status']],
                $ip,
                $ua
            );
        });
    }

    /**
     * Soft-delete mahasiswa dan akun penggunanya dalam satu transaksi.
     *
     * @param array<string, mixed> $student
     */
    public function deleteStudent(array $student, string $ip, string $ua): void
    {
        $studentId = (int) $student['id'];
        $userId = (int) $student['user_id'];

        $this->assertCanDeleteTargetUser($userId);

        $this->db->transaction(function () use ($studentId, $userId, $student, $ip, $ua): void {
            $this->students->softDelete($studentId);
            $this->users->softDelete($userId);

            $this->audit->log(
                'student.deleted',
                'students',
                $studentId,
                ['name' => $student['name'], 'npm' => $student['npm'], 'user_id' => $userId],
                ['deleted' => true],
                $ip,
                $ua
            );
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createLecturer(array $data, string $ip, string $ua): int
    {
        $password = (string) $data['password'];
        $this->assertStrongPassword($password);

        return $this->db->transaction(function () use ($data, $password, $ip, $ua): int {
            $userId = $this->users->create([
                'name' => (string) $data['name'],
                'username' => (string) $data['username'],
                'email' => strtolower((string) $data['email']),
                'password' => $this->hasher->hash($password),
                'must_change_password' => 1,
                'nip' => $data['nip'] ?? null,
                'phone' => $data['phone'] ?? null,
                'unit' => $data['unit'] ?? null,
                'status' => (string) ($data['status'] ?? 'active'),
            ]);
            $this->users->attachRole($userId, Role::Dosen->value);

            $this->audit->log(
                'lecturer.created',
                'users',
                $userId,
                null,
                ['username' => $data['username'], 'name' => $data['name'], 'nip' => $data['nip'] ?? null, 'unit' => $data['unit'] ?? null],
                $ip,
                $ua
            );

            return $userId;
        });
    }

    /**
     * @param array<string, mixed> $lecturer
     * @param array<string, mixed> $data
     */
    public function updateLecturer(array $lecturer, array $data, string $ip, string $ua): void
    {
        $userId = (int) $lecturer['id'];
        $update = [
            'name' => (string) $data['name'],
            'username' => (string) $data['username'],
            'email' => strtolower((string) $data['email']),
            'nip' => $data['nip'] ?? null,
            'phone' => $data['phone'] ?? null,
            'unit' => $data['unit'] ?? null,
            'status' => (string) ($data['status'] ?? 'active'),
        ];

        $newPassword = is_string($data['password'] ?? null) ? trim($data['password']) : '';
        if ($newPassword !== '') {
            $this->assertStrongPassword($newPassword);
            $update['password'] = $this->hasher->hash($newPassword);
        }

        $before = [
            'name' => $lecturer['name'],
            'email' => $lecturer['email'],
            'nip' => $lecturer['nip'],
            'unit' => $lecturer['unit'],
            'status' => $lecturer['status'],
        ];

        $this->users->update($userId, $update);
        $this->audit->log(
            'lecturer.updated',
            'users',
            $userId,
            $before,
            ['name' => $data['name'], 'nip' => $data['nip'] ?? null, 'unit' => $data['unit'] ?? null, 'status' => $data['status']],
            $ip,
            $ua
        );
    }

    /**
     * Soft-delete akun dosen. Menolak penghapusan diri sendiri atau akun Admin/Super Admin oleh Admin biasa.
     *
     * @param array<string, mixed> $lecturer
     */
    public function deleteLecturer(array $lecturer, string $ip, string $ua): void
    {
        $userId = (int) $lecturer['id'];
        $this->assertCanDeleteTargetUser($userId);

        $this->users->softDelete($userId);
        $this->audit->log(
            'lecturer.deleted',
            'users',
            $userId,
            ['name' => $lecturer['name'], 'nip' => $lecturer['nip'] ?? null],
            ['deleted' => true],
            $ip,
            $ua
        );
    }

    private function assertStrongPassword(string $plainPassword): void
    {
        $hibp = $this->settings->getBool('security.hibp_enabled', true);
        $errors = $this->hasher->validatePolicy($plainPassword, $hibp);
        if ($errors !== []) {
            throw new HttpException(422, implode(' ', $errors));
        }
    }

    private function assertCanDeleteTargetUser(int $targetUserId): void
    {
        if ($this->auth->id() === $targetUserId) {
            throw new HttpException(403, 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $targetRoles = $this->users->getRoleSlugs($targetUserId);
        $actorRole = $this->auth->activeRole();
        if ($actorRole !== 'superadmin' && (in_array('superadmin', $targetRoles, true) || in_array('admin', $targetRoles, true))) {
            throw new HttpException(403, 'Hanya Super Admin yang dapat menghapus akun yang memiliki peran Admin atau Super Admin.');
        }
    }
}
