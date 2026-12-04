<?php

declare(strict_types=1);

namespace Core\Storage;

use Core\Http\UploadedFile;
use Core\Support\Str;
use RuntimeException;

final class PrivateStorage
{
    private const ALLOWED_EVIDENCE_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
    ];

    public function __construct(
        private readonly string $basePath,
    ) {
        if (!is_dir($this->basePath)) {
            mkdir($this->basePath, 0750, true);
        }
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * Memvalidasi & menyimpan berkas bukti FAIR sesuai SECURITY.md 8.1 dan 8.2:
     * - Cek MIME asli (finfo) + magic bytes
     * - Tolak PDF ber-JavaScript (/JS, /JavaScript, /Launch, /EmbeddedFile)
     * - Re-encode gambar JPG/PNG lewat GD (buang metadata/payload tersisip)
     * - Simpan di storage/private/fair/{student_id}/{uuid} TANPA ekstensi
     *
     * @return array{public_id: string, stored_path: string, original_name: string, mime: string, size: int, sha256: string}
     */
    public function storeEvidence(UploadedFile $file, int $studentId, int $maxKb = 2048): array
    {
        if (!$file->isValid()) {
            throw new RuntimeException('Berkas unggahan tidak valid.');
        }

        if ($file->getSize() <= 0 || $file->getSize() > ($maxKb * 1024)) {
            throw new RuntimeException('Ukuran berkas melebihi batas maksimal ' . $maxKb . ' KB.');
        }

        $mime = $file->getRealMime();
        if (!in_array($mime, self::ALLOWED_EVIDENCE_MIMES, true)) {
            throw new RuntimeException('Tipe berkas tidak diizinkan. Hanya PDF, JPG, atau PNG.');
        }

        $rawBytes = $file->getContents();
        $this->assertMagicBytes($rawBytes, $mime);

        if ($mime === 'application/pdf') {
            $this->assertSafePdf($rawBytes);
            $finalBytes = $rawBytes;
        } else {
            $finalBytes = $this->reencodeImage($rawBytes, $mime);
        }

        $publicId = Str::uuid4();
        $fileUuid = Str::uuid4();
        $relDir = 'fair' . DIRECTORY_SEPARATOR . $studentId;
        $fullDir = $this->basePath . DIRECTORY_SEPARATOR . $relDir;
        if (!is_dir($fullDir)) {
            mkdir($fullDir, 0750, true);
        }

        $relativePath = 'fair/' . $studentId . '/' . $fileUuid;
        $targetPath = $fullDir . DIRECTORY_SEPARATOR . $fileUuid;

        if (file_put_contents($targetPath, $finalBytes, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menyimpan berkas ke penyimpanan privat.');
        }

        return [
            'public_id' => $publicId,
            'stored_path' => $relativePath,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $mime,
            'size' => strlen($finalBytes),
            'sha256' => hash('sha256', $finalBytes),
        ];
    }

    /**
     * Menyimpan berkas import XLSX/CSV ke storage/private/imports/{uuid} tanpa ekstensi.
     *
     * @return array{stored_path: string, original_name: string, mime: string, size: int, sha256: string}
     */
    public function storeImport(UploadedFile $file, int $maxKb = 5120): array
    {
        if (!$file->isValid()) {
            throw new RuntimeException('Berkas import tidak valid.');
        }
        if ($file->getSize() <= 0 || $file->getSize() > ($maxKb * 1024)) {
            throw new RuntimeException('Ukuran berkas import melebihi batas ' . $maxKb . ' KB.');
        }

        $mime = $file->getRealMime();
        $allowed = [
            'text/plain',
            'text/csv',
            'application/csv',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
        ];
        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException('Format berkas import harus XLSX atau CSV.');
        }

        $bytes = $file->getContents();
        $uuid = Str::uuid4();
        $dir = $this->basePath . DIRECTORY_SEPARATOR . 'imports';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        $relativePath = 'imports/' . $uuid;
        $targetPath = $dir . DIRECTORY_SEPARATOR . $uuid;
        if (file_put_contents($targetPath, $bytes, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menyimpan berkas import.');
        }

        return [
            'stored_path' => $relativePath,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $mime,
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ];
    }

    /**
     * Menyimpan salinan byte mentah langsung (mis. saat legacy:import atau laporan).
     */
    public function putRaw(string $subFolder, string $bytes): string
    {
        $cleanFolder = trim(str_replace(['..', '\\'], ['', '/'], $subFolder), '/');
        $uuid = Str::uuid4();
        $dir = $this->basePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanFolder);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        $target = $dir . DIRECTORY_SEPARATOR . $uuid;
        if (file_put_contents($target, $bytes, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menulis berkas privat.');
        }

        return $cleanFolder . '/' . $uuid;
    }

    /**
     * Memastikan path tetap berada di dalam storage/private lewat realpath() (SECURITY.md 8.3).
     */
    public function resolveSafePath(string $relativePath): ?string
    {
        $baseReal = realpath($this->basePath);
        if ($baseReal === false) {
            return null;
        }

        $candidate = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
        $resolved = realpath($candidate);
        if ($resolved === false || !is_file($resolved)) {
            return null;
        }

        $normalizedBase = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolved, $normalizedBase)) {
            return null;
        }

        return $resolved;
    }

    public function delete(string $relativePath): void
    {
        $resolved = $this->resolveSafePath($relativePath);
        if ($resolved !== null && is_file($resolved)) {
            @unlink($resolved);
        }
    }

    private function assertMagicBytes(string $bytes, string $mime): void
    {
        if ($mime === 'application/pdf') {
            if (!str_starts_with($bytes, '%PDF-')) {
                throw new RuntimeException('Header berkas PDF tidak valid.');
            }
        } elseif ($mime === 'image/jpeg') {
            if (strlen($bytes) < 3 || substr($bytes, 0, 3) !== "\xFF\xD8\xFF") {
                throw new RuntimeException('Header berkas JPG tidak valid.');
            }
        } elseif ($mime === 'image/png') {
            if (strlen($bytes) < 8 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1A\n") {
                throw new RuntimeException('Header berkas PNG tidak valid.');
            }
        }
    }

    private function assertSafePdf(string $bytes): void
    {
        // Tolak PDF dengan fitur berbahaya sesuai SECURITY.md 8.1
        if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|OpenAction|AA)\b#i', $bytes) === 1) {
            throw new RuntimeException('Berkas PDF mengandung skrip atau lampiran berbahaya yang ditolak.');
        }
    }

    private function reencodeImage(string $bytes, string $mime): string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw new RuntimeException('Gambar tidak dapat dibaca atau rusak.');
        }

        ob_start();
        if ($mime === 'image/jpeg') {
            imagejpeg($img, null, 85);
        } else {
            imagesavealpha($img, true);
            imagepng($img, null, 6);
        }
        $cleanBytes = ob_get_clean();
        imagedestroy($img);

        if (!is_string($cleanBytes) || $cleanBytes === '') {
            throw new RuntimeException('Gagal memproses ulang gambar.');
        }

        return $cleanBytes;
    }
}
