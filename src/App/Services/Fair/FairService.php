<?php

declare(strict_types=1);

namespace App\Services\Fair;

use App\Enums\FairStatus;
use App\Repositories\FairEntryRepository;
use App\Repositories\FileRepository;
use App\Repositories\ReferenceRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Scoring\RubricResolver;
use Core\Auth\Auth;
use Core\Database\Connection;
use Core\Http\HttpException;
use Core\Http\UploadedFile;
use Core\Security\HtmlSanitizer;
use Core\Storage\PrivateStorage;
use Core\Support\Clock;

final class FairService
{
    /** Batas minimum per unit kompetensi (Bakuan PII / SDD bagian 4.4) */
    public const CERT_THRESHOLDS = [
        'IPP' => ['W1' => 60, 'W2' => 180, 'W3' => 120, 'W4' => 60, 'P' => 180, 'total' => 600],
        'IPM' => ['W1' => 300, 'W2' => 900, 'W3' => 600, 'W4' => 300, 'P' => 900, 'total' => 3000],
        'IPU' => ['W1' => 600, 'W2' => 1800, 'W3' => 1200, 'W4' => 600, 'P' => 1800, 'total' => 6000],
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly FairEntryRepository $entries,
        private readonly StudentRepository $students,
        private readonly ReferenceRepository $refs,
        private readonly FileRepository $files,
        private readonly SettingRepository $settings,
        private readonly RubricResolver $rubricResolver,
        private readonly HtmlSanitizer $sanitizer,
        private readonly PrivateStorage $storage,
        private readonly Auth $auth,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Menyimpan profil I.1 Data Pribadi dengan sanitasi Summernote.
     *
     * @param array<string, mixed> $student
     * @param array<string, mixed> $validated
     */
    public function saveProfile(array $student, array $validated, string $ip, string $ua): void
    {
        $address = $this->sanitizer->sanitize(is_string($validated['address'] ?? null) ? $validated['address'] : '');
        $bio = $this->sanitizer->sanitize(is_string($validated['bio_html'] ?? null) ? $validated['bio_html'] : '');
        $data = [
            'birth_place' => $validated['birth_place'] ?? null,
            'birth_date' => $validated['birth_date'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'nik' => $validated['nik'] ?? null,
            'address' => $address['html'] !== '' ? $address['html'] : null,
            'city' => $validated['city'] ?? null,
            'province' => $validated['province'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'work_institution' => $validated['work_institution'] ?? null,
            'work_position' => $validated['work_position'] ?? null,
            'work_address' => $validated['work_address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'bio_html' => $bio['html'],
            'bio_text' => $bio['text'],
        ];

        $this->entries->saveProfile((int) $student['id'], $data);
        $this->audit->log('fair.profile_saved', 'student_profiles', (int) $student['id'], null, null, $ip, $ua);
    }

    /**
     * Membuat atau memperbarui entri form 1.2–6, sanitasi Summernote, sinkronisasi kompetensi,
     * dan simpan bukti unggahan ke PrivateStorage (FR-FAIR-01 s.d. FR-FAIR-05).
     *
     * @param array<string, mixed> $student
     * @param array<string, mixed> $validated
     * @param list<int> $competencyIds
     */
    public function saveEntry(
        string $formCode,
        array $student,
        array $validated,
        array $competencyIds = [],
        ?UploadedFile $evidenceFile = null,
        ?int $entryId = null,
        string $ip = '127.0.0.1',
        string $ua = '',
    ): int {
        $meta = $this->entries->meta($formCode);
        $studentId = (int) $student['id'];

        $payload = $validated;
        unset($payload['competency_ids'], $payload['evidence']);

        if (array_key_exists('country', $payload) && ($payload['country'] === null || $payload['country'] === '')) {
            $payload['country'] = 'Indonesia';
        }
        if (array_key_exists('is_current', $payload)) {
            $payload['is_current'] = $payload['is_current'] ? 1 : 0;
        }
        if (array_key_exists('role_code', $payload) && ($payload['role_code'] === null || $payload['role_code'] === '')) {
            $payload['role_code'] = 'peserta';
        }

        // Sanitasi kolom Summernote (AGENTS.md aturan keras #5)
        if ($meta['rich_field'] !== null) {
            $htmlCol = $meta['rich_field'] . '_html';
            $textCol = $meta['rich_field'] . '_text';
            $rawHtml = is_string($payload[$htmlCol] ?? null) ? $payload[$htmlCol] : '';
            $maxChars = $this->settings->getInt('summernote.max_plain_chars', 5000);
            $clean = $this->sanitizer->sanitize($rawHtml);
            if (mb_strlen($clean['text'], 'UTF-8') > $maxChars) {
                throw new HttpException(422, 'Panjang uraian melebihi batas ' . $maxChars . ' karakter.');
            }
            $payload[$htmlCol] = $clean['html'];
            $payload[$textCol] = $clean['text'];
        }

        $validCompIds = $meta['has_competencies'] ? $this->refs->validCompetencyIds($competencyIds) : [];

        return $this->db->transaction(function () use ($formCode, $meta, $studentId, $payload, $validCompIds, $evidenceFile, $entryId, $ip, $ua): int {
            if ($entryId === null) {
                $savedId = $this->entries->createEntry($formCode, $studentId, $payload, $validCompIds);
                $action = 'fair.entry_created';
            } else {
                $this->entries->updateEntry($formCode, $entryId, $payload, $validCompIds);
                $savedId = $entryId;
                $action = 'fair.entry_updated';
            }

            if ($meta['has_evidence'] && $evidenceFile !== null && $evidenceFile->getError() === UPLOAD_ERR_OK) {
                $maxKb = $this->settings->getInt('upload.max_kb', 2048);
                $stored = $this->storage->storeEvidence($evidenceFile, $studentId, $maxKb);
                $this->files->create([
                    'public_id' => $stored['public_id'],
                    'student_id' => $studentId,
                    'entry_type' => $meta['table'],
                    'entry_id' => $savedId,
                    'stored_path' => $stored['stored_path'],
                    'original_name' => $stored['original_name'],
                    'mime' => $stored['mime'],
                    'size' => $stored['size'],
                    'sha256' => $stored['sha256'],
                    'uploaded_by' => $this->auth->actorId() ?? (int) $this->auth->id(),
                ]);
            }

            $this->audit->log($action, $meta['table'], $savedId, null, ['form' => $formCode], $ip, $ua);

            return $savedId;
        });
    }

    public function deleteEntry(string $formCode, int $entryId, string $ip, string $ua): void
    {
        $meta = $this->entries->meta($formCode);
        $this->entries->softDeleteEntry($formCode, $entryId);
        $this->audit->log('fair.entry_deleted', $meta['table'], $entryId, null, ['form' => $formCode], $ip, $ua);
    }

    /**
     * Form VII Pernyataan: simpan persetujuan & waktu, ubah status ke Diajukan, kunci semua entri (FR-FAIR-06).
     *
     * @param array<string, mixed> $student
     */
    public function submitFair(array $student, bool $agreed, string $ip, string $ua): void
    {
        if (!$agreed) {
            throw new HttpException(422, 'Anda wajib mencentang pernyataan kebenaran data sebelum mengajukan FAIR.');
        }

        $studentId = (int) $student['id'];
        $summary = $this->entries->completenessSummary($studentId);
        if (($summary['1.1']['entries'] ?? 0) === 0 || ($summary['1.2']['entries'] ?? 0) === 0) {
            throw new HttpException(422, 'Lengkapi minimal I.1 Data Pribadi dan I.2 Pendidikan Formal sebelum mengajukan FAIR.');
        }

        $now = $this->clock->nowSql();
        $this->students->update($studentId, [
            'fair_status' => FairStatus::Submitted->value,
            'submitted_at' => $now,
            'revision_note' => null,
        ]);

        $this->audit->log(
            'fair.submitted',
            'students',
            $studentId,
            ['fair_status' => $student['fair_status']],
            ['fair_status' => FairStatus::Submitted->value, 'submitted_at' => $now],
            $ip,
            $ua
        );
    }

    /**
     * Pembimbing menambahkan catatan revisi pada butir FAIR dengan sanitasi HTMLPurifier.
     */
    public function addRevisionNote(int $studentId, string $entryType, ?int $entryId, int $dosenId, string $rawNote, string $ip, string $ua): int
    {
        $clean = $this->sanitizer->sanitize($rawNote);
        if (mb_strlen($clean['text'], 'UTF-8') < 3) {
            throw new HttpException(422, 'Catatan revisi minimal 3 karakter.');
        }

        $noteId = $this->entries->addRevisionNote($studentId, $entryType, $entryId, $dosenId, $clean['html']);
        $this->audit->log('fair.revision_note_added', $entryType, $entryId ?? $studentId, null, ['note_id' => $noteId], $ip, $ua);

        return $noteId;
    }

    /**
     * Pembimbing mengembalikan FAIR ke Draf dengan catatan revisi (FR-FAIR-07).
     */
    public function returnToDraft(int $studentId, int $dosenId, string $note, string $ip, string $ua): void
    {
        $clean = $this->sanitizer->sanitize($note);
        if (mb_strlen($clean['text'], 'UTF-8') < 5) {
            throw new HttpException(422, 'Catatan revisi wajib diisi minimal 5 karakter.');
        }

        $student = $this->students->findById($studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $safeHtml = $clean['html'];
        $this->db->transaction(function () use ($studentId, $dosenId, $safeHtml): void {
            $this->students->update($studentId, [
                'fair_status' => FairStatus::Revision->value,
                'revision_note' => $safeHtml,
            ]);
            $this->entries->addRevisionNote($studentId, 'students', $studentId, $dosenId, $safeHtml);
        });

        $this->audit->log(
            'fair.returned_to_draft',
            'students',
            $studentId,
            ['fair_status' => $student['fair_status']],
            ['fair_status' => FairStatus::Revision->value, 'note' => $clean['text']],
            $ip,
            $ua
        );
    }

    /**
     * Rekapitulasi skor mandiri (FR-FAIR-08):
     * - Menghitung T = P × Q × R SEKALI per entri (memperbaiki bug lama B9/M7).
     * - Estimasi IPP/IPM/IPU memeriksa batas TIAP unit (W1–W4 & Pilihan), bukan hanya total.
     *
     * @return array{units: array<string, int>, total: int, estimation: string, thresholds: array<string, array<string, int>>}
     */
    public function calculateSelfRecap(int $studentId): array
    {
        $units = ['W1' => 0, 'W2' => 0, 'W3' => 0, 'W4' => 0, 'P' => 0];
        $context = $this->entries->studentRubricContext($studentId);

        foreach (FairEntryRepository::formCodes() as $formCode) {
            if ($formCode === '2.1' || $formCode === '2.2') {
                // II.1 & II.2 masuk W1 dengan skor usulan standar Sedang (42) pada estimasi mandiri
                $items = $this->entries->allEntriesForStudent($formCode, $studentId);
                $units['W1'] += count($items) * 42;
                continue;
            }

            $items = $this->entries->allEntriesForStudent($formCode, $studentId);
            foreach ($items as $entry) {
                $suggested = $this->rubricResolver->suggest($formCode, $entry, $context);
                $t = $suggested['p'] * $suggested['q'] * $suggested['r'];

                /** @var list<array<string, mixed>> $comps */
                $comps = is_array($entry['competencies'] ?? null) ? $entry['competencies'] : [];
                if ($comps === []) {
                    // Fallback unit sesuai form bila belum ada klaim kompetensi
                    $defaultUnit = match ($formCode) {
                        '1.3', '1.4', '1.6' => 'W1',
                        '1.2', '1.5', '3', '4', '5.3' => 'W2',
                        '5.1', '5.2', '6' => 'W4',
                        '5.4' => 'P',
                        default => 'W2',
                    };
                    $units[$defaultUnit] += $t;
                    continue;
                }

                // T dihitung SEKALI per entri, dibagi ke unit unik pertama yang diklaim (atau dibagi rata proporsional agar total = T)
                $distinctUnits = [];
                foreach ($comps as $c) {
                    $u = (string) ($c['unit'] ?? '');
                    if (isset($units[$u])) {
                        $distinctUnits[$u] = true;
                    }
                }
                $unitKeys = array_keys($distinctUnits);
                if ($unitKeys === []) {
                    $units['W2'] += $t;
                } else {
                    $perUnit = (int) round($t / count($unitKeys));
                    foreach ($unitKeys as $uk) {
                        $units[$uk] += $perUnit;
                    }
                }
            }
        }

        $total = array_sum($units);

        // Cek batas TIAP unit untuk estimasi IPP/IPM/IPU (FR-FAIR-08)
        $estimation = 'Belum memenuhi syarat IPP';
        foreach (['IPU', 'IPM', 'IPP'] as $tier) {
            $req = self::CERT_THRESHOLDS[$tier];
            if (
                $units['W1'] >= $req['W1']
                && $units['W2'] >= $req['W2']
                && $units['W3'] >= $req['W3']
                && $units['W4'] >= $req['W4']
                && $units['P'] >= $req['P']
                && $total >= $req['total']
            ) {
                $estimation = 'Memenuhi estimasi ' . $tier;
                break;
            }
        }

        return [
            'units' => $units,
            'total' => $total,
            'estimation' => $estimation,
            'thresholds' => self::CERT_THRESHOLDS,
        ];
    }
}
