<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Support\Str;

final class UploadedFile
{
    public function __construct(
        private readonly string $tmpPath,
        private readonly string $originalName,
        private readonly int $size,
        private readonly int $error,
        private readonly bool $testMode = false,
    ) {
    }

    public function isValid(): bool
    {
        if ($this->error !== UPLOAD_ERR_OK || $this->tmpPath === '' || !is_file($this->tmpPath)) {
            return false;
        }

        if ($this->testMode) {
            return true;
        }

        return is_uploaded_file($this->tmpPath);
    }

    public function getTmpPath(): string
    {
        return $this->tmpPath;
    }

    public function getClientOriginalName(): string
    {
        return Str::sanitizeFilename($this->originalName);
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function getRealMime(): string
    {
        if (!$this->isValid()) {
            return 'application/octet-stream';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($this->tmpPath);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    public function getContents(): string
    {
        if (!$this->isValid()) {
            return '';
        }

        $data = file_get_contents($this->tmpPath);

        return is_string($data) ? $data : '';
    }
}
