<?php

declare(strict_types=1);

namespace Core\Console;

use Core\Database\Connection;
use Core\Security\Hasher;
use Core\Support\Clock;
use RuntimeException;

final class AdminCreator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Hasher $hasher,
        private readonly Clock $clock,
        private readonly ?string $sapiOverride = null,
    ) {
    }

    /**
     * Membuat akun Super Admin pertama (hanya dari CLI, sesuai SECURITY.md 9.2).
     *
     * @return int ID pengguna yang dibuat
     */
    public function create(
        string $name,
        string $username,
        string $email,
        string $plainPassword,
        bool $allowAdditional = false,
    ): int {
        $sapi = $this->sapiOverride ?? PHP_SAPI;
        if ($sapi !== 'cli') {
            throw new RuntimeException('Perintah admin:create hanya boleh dijalankan dari command line (CLI).');
        }

        $name = trim($name);
        $username = trim($username);
        $email = strtolower(trim($email));

        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            throw new RuntimeException('Nama tidak valid.');
        }
        if ($username === '' || preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username) !== 1) {
            throw new RuntimeException('Username harus 3-50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Format email tidak valid.');
        }

        $pwErrors = $this->hasher->validatePolicy($plainPassword);
        if ($pwErrors !== []) {
            throw new RuntimeException(implode(' ', $pwErrors));
        }

        return $this->connection->transaction(function (Connection $conn) use ($name, $username, $email, $plainPassword, $allowAdditional): int {
            $role = $conn->fetchOne('SELECT id FROM roles WHERE slug = ?', ['superadmin']);
            if ($role === null) {
                throw new RuntimeException('Peran superadmin belum tersedia. Jalankan `php bin/console db:seed` terlebih dahulu.');
            }
            $roleId = (int) $role['id'];

            if (!$allowAdditional) {
                $existingCount = (int) $conn->fetchColumn(
                    'SELECT COUNT(*) FROM role_user ru
                     INNER JOIN users u ON u.id = ru.user_id
                     WHERE ru.role_id = ? AND u.status = ? AND u.deleted_at IS NULL',
                    [$roleId, 'active']
                );
                if ($existingCount > 0) {
                    throw new RuntimeException('Akun Super Admin aktif sudah ada. Gunakan opsi --additional untuk menambah lagi.');
                }
            }

            $dup = $conn->fetchColumn(
                'SELECT COUNT(*) FROM users WHERE (username = ? OR email = ?) AND deleted_at IS NULL',
                [$username, $email]
            );
            if ((int) $dup > 0) {
                throw new RuntimeException('Username atau email sudah terdaftar.');
            }

            $now = $this->clock->nowSql();
            $hash = $this->hasher->hash($plainPassword);

            $userId = $conn->table('users')->insert([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $hash,
                'must_change_password' => 1,
                'status' => 'active',
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $conn->table('role_user')->insert([
                'user_id' => $userId,
                'role_id' => $roleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $conn->table('audit_logs')->insert([
                'user_id' => $userId,
                'actor_id' => null,
                'actor_label' => 'system:cli',
                'action' => 'superadmin.created',
                'subject_type' => 'users',
                'subject_id' => $userId,
                'before_json' => null,
                'after_json' => json_encode(['username' => $username, 'email' => $email, 'role' => 'superadmin'], JSON_THROW_ON_ERROR),
                'ip' => '127.0.0.1',
                'user_agent' => 'cli',
                'created_at' => $now,
            ]);

            return $userId;
        });
    }
}
