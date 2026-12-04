<?php

declare(strict_types=1);

namespace App\Services\Faip;

use App\Repositories\FairEntryRepository;
use App\Repositories\SettingRepository;
use App\Repositories\StudentRepository;
use App\Services\Audit\AuditLogger;
use Core\Http\Client\HttpClientInterface;
use Core\Http\HttpException;
use Core\Support\Clock;

final class FaipService
{
    public function __construct(
        private readonly StudentRepository $students,
        private readonly FairEntryRepository $entries,
        private readonly SettingRepository $settings,
        private readonly HttpClientInterface $http,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
        private readonly string $apiUrl,
        private readonly string $apiKey,
        private readonly string $apiSecret,
    ) {
    }

    /**
     * Membangun payload FAIP berdasarkan data peserta (periode & jenis sertifikat dinamis, bukan hard-coded — FR-FAIP-01).
     *
     * @return array<string, mixed>
     */
    public function buildPayload(int $studentId): array
    {
        $student = $this->students->findById($studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $profile = $this->entries->findProfile($studentId);
        $sections = [];
        foreach (FairEntryRepository::formCodes() as $code) {
            $sections[$code] = $this->entries->allEntriesForStudent($code, $studentId);
        }

        return [
            'faip_id' => $student['faip_id'],
            'certificate_type' => $student['faip_cert_type'] ?? 'IPP',
            'academic_period' => trim(($student['admitted_year'] ?? '') . ' ' . ($student['admitted_semester'] ?? '')),
            'cohort_year' => (int) $student['cohort_year'],
            'participant' => [
                'name' => $student['name'],
                'npm' => $student['npm'],
                'email' => $student['email'],
                'profile' => $profile,
            ],
            'sections' => $sections,
        ];
    }

    /**
     * Mengirim data FAIP ke API PII wajib melalui HTTPS (SECURITY.md 9.3, FR-FAIP-01).
     *
     * @return array{ok: bool, status_code: int, message: string}
     */
    public function send(int $studentId, string $ip = '127.0.0.1', string $ua = ''): array
    {
        if (!$this->settings->getBool('faip.enabled', false)) {
            throw new HttpException(403, 'Integrasi FAIP PII sedang dinonaktifkan di Pengaturan.');
        }

        if (!str_starts_with(strtolower($this->apiUrl), 'https://')) {
            throw new HttpException(422, 'Endpoint API PII wajib menggunakan HTTPS.');
        }

        $payload = $this->buildPayload($studentId);
        $faipId = $payload['faip_id'] ?? null;
        if (!is_string($faipId) || trim($faipId) === '') {
            throw new HttpException(422, 'ID FAIP peserta belum diisi.');
        }

        $endpoint = rtrim($this->apiUrl, '/') . '/faip/submit';
        $headers = [
            'X-API-Key' => $this->apiKey,
            'X-API-Signature' => hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), $this->apiSecret),
        ];

        $response = $this->http->postJson($endpoint, $payload, $headers, 15);
        $ok = $response->isSuccessful();

        if ($ok) {
            $this->students->update($studentId, ['faip_sent_at' => $this->clock->nowSql()]);
        }

        $this->audit->log('faip.sent', 'students', $studentId, null, [
            'faip_id' => $payload['faip_id'],
            'certificate_type' => $payload['certificate_type'],
            'academic_period' => $payload['academic_period'],
            'http_status' => $response->statusCode,
            'ok' => $ok,
        ], $ip, $ua);

        return [
            'ok' => $ok,
            'status_code' => $response->statusCode,
            'message' => $ok ? 'Data FAIP berhasil dikirim ke PII.' : 'Pengiriman FAIP gagal (HTTP ' . $response->statusCode . ').',
        ];
    }
}
