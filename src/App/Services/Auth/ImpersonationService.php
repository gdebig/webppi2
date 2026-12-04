<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Http\HttpException;
use Core\Security\Csrf;
use Core\Support\Clock;

final class ImpersonationService
{
    private const MAX_DURATION_SECONDS = 1800; // 30 menit sesuai PRD FR-AUTH-09

    public function __construct(
        private readonly Connection $db,
        private readonly UserRepository $users,
        private readonly Auth $auth,
        private readonly Csrf $csrf,
        private readonly Clock $clock,
        private readonly AuditLogger $audit,
    ) {
    }

    public function start(int $targetUserId, string $reason, string $ip, string $userAgent, ?string $requestedRole = null): string
    {
        if ($this->auth->isImpersonating()) {
            throw new HttpException(403, 'Impersonate tidak dapat dilakukan secara bertingkat.');
        }

        $adminId = $this->auth->id();
        $adminRole = $this->auth->activeRole();
        if ($adminId === null || !in_array($adminRole, ['superadmin', 'admin'], true)) {
            throw new HttpException(403, 'Hanya Admin atau Super Admin yang dapat masuk sebagai pengguna lain.');
        }

        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new HttpException(422, 'Alasan wajib diisi minimal 5 karakter.');
        }

        $target = $this->users->findById($targetUserId);
        if ($target === null || (string) $target['status'] !== 'active') {
            throw new HttpException(403, 'Akun tujuan tidak aktif atau tidak ditemukan.');
        }

        /** @var list<string> $targetRoles */
        $targetRoles = is_array($target['roles'] ?? null) ? $target['roles'] : [];
        foreach (['superadmin', 'admin', 'admin_pii'] as $blocked) {
            if (in_array($blocked, $targetRoles, true)) {
                throw new HttpException(403, 'Tidak diizinkan masuk sebagai Admin, Super Admin, atau Admin PII.');
            }
        }

        if ($requestedRole !== null && in_array($requestedRole, ['mahasiswa', 'dosen'], true) && in_array($requestedRole, $targetRoles, true)) {
            $targetRole = $requestedRole;
        } else {
            $targetRole = in_array('dosen', $targetRoles, true)
                ? 'dosen'
                : (in_array('mahasiswa', $targetRoles, true) ? 'mahasiswa' : null);
        }

        if ($targetRole === null) {
            throw new HttpException(403, 'Hanya akun berperan Mahasiswa atau Dosen yang dapat ditiru.');
        }

        $now = $this->clock->nowSql();
        $logId = $this->db->table('impersonations')->insert([
            'impersonator_id' => $adminId,
            'impersonated_id' => $targetUserId,
            'reason' => mb_substr($reason, 0, 500),
            'started_at' => $now,
            'ip' => $ip,
        ]);

        $this->auth->startImpersonation($adminId, $targetUserId, $targetRole, $this->clock->timestamp(), $logId);
        $this->csrf->rotate();

        $this->audit->log(
            'impersonation.started',
            'users',
            $targetUserId,
            null,
            ['target_role' => $targetRole, 'reason' => $reason, 'impersonation_id' => $logId],
            $ip,
            $userAgent,
            $targetUserId,
            $adminId
        );

        return $targetRole;
    }

    public function leave(string $ip, string $userAgent): bool
    {
        if (!$this->auth->isImpersonating()) {
            return false;
        }

        $adminId = $this->auth->impersonatorId();
        $targetId = $this->auth->id();
        $logId = $this->auth->impersonationLogId();

        if ($adminId === null) {
            return false;
        }

        if ($logId !== null) {
            $this->db->execute(
                'UPDATE impersonations SET ended_at = ? WHERE id = ? AND ended_at IS NULL',
                [$this->clock->nowSql(), $logId]
            );
        }

        $adminRoles = $this->users->getRoleSlugs($adminId);
        $restoreRole = in_array('superadmin', $adminRoles, true) ? 'superadmin' : 'admin';

        $this->auth->stopImpersonation($restoreRole);
        $this->csrf->rotate();

        $this->audit->log(
            'impersonation.ended',
            'users',
            $targetId,
            null,
            ['restored_role' => $restoreRole, 'impersonation_id' => $logId],
            $ip,
            $userAgent,
            $targetId,
            $adminId
        );

        return true;
    }

    public function expireIfTimedOut(string $ip, string $userAgent): bool
    {
        if (!$this->auth->isImpersonating()) {
            return false;
        }

        $startedAt = $this->auth->impersonatedAt() ?? 0;
        if (($this->clock->timestamp() - $startedAt) > self::MAX_DURATION_SECONDS) {
            return $this->leave($ip, $userAgent);
        }

        return false;
    }
}
