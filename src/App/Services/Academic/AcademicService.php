<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\Role;
use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\Audit\AuditLogger;
use Core\Database\Connection;
use Core\Http\HttpException;

final class AcademicService
{
    public function __construct(
        private readonly Connection $db,
        private readonly AcademicPeriodRepository $periods,
        private readonly StudentRepository $students,
        private readonly UserRepository $users,
        private readonly AssignmentRepository $assignments,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createPeriod(array $data, string $ip, string $ua): int
    {
        $id = $this->periods->create([
            'academic_year' => (string) $data['academic_year'],
            'semester' => (string) $data['semester'],
            'starts_on' => (string) $data['starts_on'],
            'ends_on' => (string) $data['ends_on'],
            'is_active' => 0,
            'is_closed' => 0,
        ]);

        $this->audit->log('period.created', 'academic_periods', $id, null, $data, $ip, $ua);

        return $id;
    }

    public function activatePeriod(int $periodId, string $ip, string $ua): void
    {
        $period = $this->periods->findById($periodId);
        if ($period === null) {
            throw new HttpException(404, 'Periode akademik tidak ditemukan.');
        }

        $previous = $this->periods->findActive();
        $this->periods->activate($periodId);

        $this->audit->log(
            'period.activated',
            'academic_periods',
            $periodId,
            $previous !== null ? ['previous_active_id' => $previous['id']] : null,
            ['active_id' => $periodId],
            $ip,
            $ua
        );
    }

    public function closePeriod(int $periodId, string $ip, string $ua): void
    {
        $period = $this->periods->findById($periodId);
        if ($period === null) {
            throw new HttpException(404, 'Periode akademik tidak ditemukan.');
        }

        $this->periods->close($periodId);
        $this->audit->log('period.closed', 'academic_periods', $periodId, ['is_closed' => 0], ['is_closed' => 1], $ip, $ua);
    }

    public function reopenPeriod(int $periodId, string $reason, string $ip, string $ua): void
    {
        $period = $this->periods->findById($periodId);
        if ($period === null) {
            throw new HttpException(404, 'Periode akademik tidak ditemukan.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new HttpException(422, 'Alasan pembukaan kembali periode wajib diisi.');
        }

        $this->periods->reopen($periodId, $reason);
        $this->audit->log('period.reopened', 'academic_periods', $periodId, ['is_closed' => 1], ['is_closed' => 0, 'reason' => $reason], $ip, $ua);
    }

    /**
     * Seleksi calon peserta: accepted (Diterima), rejected (Ditolak), moved_reguler (Pindah ke Reguler) — FR-ACAD-09.
     */
    public function decideCandidate(int $studentId, string $decision, string $ip, string $ua): void
    {
        $student = $this->students->findById($studentId);
        if ($student === null) {
            throw new HttpException(404, 'Calon peserta tidak ditemukan.');
        }

        $userId = (int) $student['user_id'];
        $before = ['user_status' => $student['user_status'], 'track' => $student['track']];

        $this->db->transaction(function () use ($studentId, $userId, $decision): void {
            if ($decision === 'accepted') {
                $this->users->update($userId, ['status' => 'active']);
                $this->users->syncRoles($userId, [Role::Mahasiswa->value]);
            } elseif ($decision === 'moved_reguler') {
                $this->users->update($userId, ['status' => 'active']);
                $this->users->syncRoles($userId, [Role::Mahasiswa->value]);
                $this->students->update($studentId, ['track' => 'reguler']);
            } elseif ($decision === 'rejected') {
                $this->users->update($userId, ['status' => 'rejected']);
            } else {
                throw new HttpException(422, 'Keputusan seleksi tidak valid.');
            }
        });

        $this->audit->log('candidate.selected', 'students', $studentId, $before, ['decision' => $decision], $ip, $ua);
    }

    /**
     * Penugasan dosen Pembimbing dan/atau Penilai (FR-ACAD-07, FR-ACAD-08, FR-AUTH-08).
     * Menolak: Pembimbing == Penilai, penugasan ke diri sendiri (Dosen juga Mahasiswa),
     * dan meminta konfirmasi saat mengganti dosen yang sudah memberi nilai.
     *
     * @return array{ok: bool, error?: string, requires_confirmation?: bool}
     */
    public function assignLecturer(
        int $studentId,
        int $periodId,
        ?int $pembimbingId,
        ?int $penilaiId,
        bool $confirmReplace = false,
        string $reason = '',
        string $ip = '127.0.0.1',
        string $ua = '',
    ): array {
        $student = $this->students->findById($studentId);
        if ($student === null) {
            return ['ok' => false, 'error' => 'Mahasiswa tidak ditemukan.'];
        }

        $period = $this->periods->findById($periodId);
        if ($period === null || (int) $period['is_closed'] === 1) {
            return ['ok' => false, 'error' => 'Periode akademik tidak ditemukan atau sudah ditutup.'];
        }

        $studentUserId = (int) $student['user_id'];

        // Cek FR-AUTH-08: dosen tidak boleh membimbing/menilai data mahasiswanya sendiri
        if (($pembimbingId !== null && $pembimbingId === $studentUserId) || ($penilaiId !== null && $penilaiId === $studentUserId)) {
            return ['ok' => false, 'error' => 'Dosen tidak dapat ditugaskan sebagai Pembimbing atau Penilai untuk data mahasiswanya sendiri.'];
        }

        $currentPembimbing = $this->assignments->findActiveByRole($studentId, $periodId, 'pembimbing');
        $currentPenilai = $this->assignments->findActiveByRole($studentId, $periodId, 'penilai');

        $effectivePembimbing = $pembimbingId ?? ($currentPembimbing !== null ? (int) $currentPembimbing['dosen_id'] : null);
        $effectivePenilai = $penilaiId ?? ($currentPenilai !== null ? (int) $currentPenilai['dosen_id'] : null);

        // Aturan keras #8: Pembimbing != Penilai
        if ($effectivePembimbing !== null && $effectivePenilai !== null && $effectivePembimbing === $effectivePenilai) {
            return ['ok' => false, 'error' => 'Dosen Pembimbing dan Dosen Penilai harus orang yang berbeda.'];
        }

        foreach (['pembimbing' => $pembimbingId, 'penilai' => $penilaiId] as $role => $dosenId) {
            if ($dosenId === null) {
                continue;
            }
            $user = $this->users->findById($dosenId);
            $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
            if ($user === null || (string) $user['status'] !== 'active' || !in_array('dosen', $roles, true)) {
                return ['ok' => false, 'error' => 'Pengguna yang dipilih bukan dosen aktif.'];
            }

            $existing = $role === 'pembimbing' ? $currentPembimbing : $currentPenilai;
            if ($existing !== null && (int) $existing['dosen_id'] !== $dosenId) {
                if ($this->assignments->hasAnyScores((int) $existing['id']) && !$confirmReplace) {
                    return [
                        'ok' => false,
                        'requires_confirmation' => true,
                        'error' => 'Dosen sebelumnya sudah memberi nilai. Konfirmasi diperlukan agar nilai lama dipindah ke riwayat.',
                    ];
                }
            }
        }

        $this->db->transaction(function () use ($studentId, $periodId, $pembimbingId, $penilaiId, $currentPembimbing, $currentPenilai, $reason): void {
            if ($pembimbingId !== null && ($currentPembimbing === null || (int) $currentPembimbing['dosen_id'] !== $pembimbingId)) {
                if ($currentPembimbing !== null) {
                    $this->assignments->deactivate((int) $currentPembimbing['id'], $reason !== '' ? $reason : 'Diganti oleh Admin');
                }
                $this->assignments->create($studentId, $periodId, $pembimbingId, 'pembimbing');
            }

            if ($penilaiId !== null && ($currentPenilai === null || (int) $currentPenilai['dosen_id'] !== $penilaiId)) {
                if ($currentPenilai !== null) {
                    $this->assignments->deactivate((int) $currentPenilai['id'], $reason !== '' ? $reason : 'Diganti oleh Admin');
                }
                $this->assignments->create($studentId, $periodId, $penilaiId, 'penilai');
            }
        });

        $this->audit->log(
            'assignment.updated',
            'students',
            $studentId,
            [
                'pembimbing_id' => $currentPembimbing['dosen_id'] ?? null,
                'penilai_id' => $currentPenilai['dosen_id'] ?? null,
            ],
            [
                'period_id' => $periodId,
                'pembimbing_id' => $effectivePembimbing,
                'penilai_id' => $effectivePenilai,
                'reason' => $reason,
            ],
            $ip,
            $ua
        );

        return ['ok' => true];
    }
}
