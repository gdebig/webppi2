<?php

declare(strict_types=1);

namespace Core\Validation;

use Core\Database\Connection;
use Core\Http\UploadedFile;
use Core\Support\Str;

final class Validator
{
    public function __construct(
        private readonly ?Connection $connection = null,
    ) {
    }

    /**
     * Memvalidasi input dan hanya mengembalikan field yang ada di daftar aturan (allowlist).
     *
     * @param array<string, mixed> $input
     * @param array<string, string|list<string>> $rules
     * @param array<string, UploadedFile> $files
     * @return array<string, mixed>
     */
    public function validate(array $input, array $rules, array $files = []): array
    {
        $errors = [];
        $validated = [];

        foreach ($rules as $field => $ruleSpec) {
            $ruleList = is_array($ruleSpec) ? $ruleSpec : explode('|', $ruleSpec);
            $isNullable = in_array('nullable', $ruleList, true);
            $isRequired = in_array('required', $ruleList, true);
            $isFileField = in_array('file', $ruleList, true);

            $value = $isFileField ? ($files[$field] ?? null) : ($input[$field] ?? null);

            if ($isFileField) {
                if (!$value instanceof UploadedFile || $value->getError() === UPLOAD_ERR_NO_FILE) {
                    if ($isRequired) {
                        $errors[$field][] = 'Berkas wajib diunggah.';
                    } else {
                        $validated[$field] = null;
                    }
                    continue;
                }
            } else {
                $isEmpty = $value === null || $value === '' || $value === [];
                if ($isEmpty) {
                    if ($isRequired) {
                        $errors[$field][] = 'Kolom ini wajib diisi.';
                    } else {
                        $validated[$field] = $value === [] ? [] : null;
                    }
                    continue;
                }
            }

            foreach ($ruleList as $rule) {
                if ($rule === '' || $rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                $parts = explode(':', $rule, 2);
                $name = $parts[0];
                $param = $parts[1] ?? '';

                $error = $this->checkRule($field, $value, $name, $param, $input);
                if ($error !== null) {
                    $errors[$field][] = $error;
                }
            }

            if (!isset($errors[$field])) {
                $validated[$field] = $this->castValue($value, $ruleList);
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors, $input);
        }

        return $validated;
    }

    /**
     * @param array<string, mixed> $allInput
     */
    private function checkRule(string $field, mixed $value, string $name, string $param, array $allInput): ?string
    {
        return match ($name) {
            'string' => is_string($value) ? null : 'Harus berupa teks.',
            'int', 'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : 'Harus berupa bilangan bulat.',
            'numeric' => is_numeric($value) ? null : 'Harus berupa angka.',
            'bool', 'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false', 'on'], true) ? null : 'Harus berupa nilai benar/salah.',
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : 'Format email tidak valid.',
            'array' => is_array($value) ? null : 'Harus berupa daftar pilihan.',
            'date' => is_string($value) && strtotime($value) !== false ? null : 'Format tanggal tidak valid.',
            'min' => $this->checkMin($value, (float) $param),
            'max' => $this->checkMax($value, (float) $param),
            'plain_max' => is_string($value) && Str::plainLength(strip_tags($value)) > (int) $param
                ? 'Panjang teks melebihi batas ' . $param . ' karakter.'
                : null,
            'between' => $this->checkBetween($value, $param),
            'in' => in_array((string) $value, explode(',', $param), true) ? null : 'Pilihan tidak valid.',
            'regex' => is_string($value) && preg_match($param, $value) === 1 ? null : 'Format tidak sesuai.',
            'confirmed' => ($allInput[$field . '_confirmation'] ?? null) === $value ? null : 'Konfirmasi tidak cocok.',
            'file' => $value instanceof UploadedFile && $value->isValid() ? null : 'Berkas unggahan tidak valid.',
            'mimetypes' => $this->checkMimetypes($value, $param),
            'max_kb' => $value instanceof UploadedFile && $value->getSize() > ((int) $param * 1024)
                ? 'Ukuran berkas melebihi batas ' . $param . ' KB.'
                : null,
            'unique' => $this->checkUnique($value, $param),
            'exists' => $this->checkExists($value, $param),
            default => null,
        };
    }

    private function checkMin(mixed $value, float $min): ?string
    {
        if (is_array($value)) {
            return count($value) < (int) $min ? 'Minimal ' . (int) $min . ' pilihan.' : null;
        }
        if (is_numeric($value) && !is_string($value)) {
            return (float) $value < $min ? 'Nilai minimal ' . $min . '.' : null;
        }
        if (is_string($value)) {
            return mb_strlen($value, 'UTF-8') < (int) $min ? 'Minimal ' . (int) $min . ' karakter.' : null;
        }

        return null;
    }

    private function checkMax(mixed $value, float $max): ?string
    {
        if (is_array($value)) {
            return count($value) > (int) $max ? 'Maksimal ' . (int) $max . ' pilihan.' : null;
        }
        if (is_numeric($value) && !is_string($value)) {
            return (float) $value > $max ? 'Nilai maksimal ' . $max . '.' : null;
        }
        if (is_string($value)) {
            return mb_strlen($value, 'UTF-8') > (int) $max ? 'Maksimal ' . (int) $max . ' karakter.' : null;
        }

        return null;
    }

    private function checkBetween(mixed $value, string $param): ?string
    {
        $bounds = explode(',', $param);
        if (count($bounds) !== 2 || !is_numeric($value)) {
            return 'Nilai di luar rentang yang diizinkan.';
        }
        $num = (float) $value;

        return ($num >= (float) $bounds[0] && $num <= (float) $bounds[1])
            ? null
            : 'Nilai harus antara ' . $bounds[0] . ' dan ' . $bounds[1] . '.';
    }

    private function checkMimetypes(mixed $value, string $param): ?string
    {
        if (!$value instanceof UploadedFile || !$value->isValid()) {
            return 'Berkas tidak valid.';
        }
        $allowed = array_map('trim', explode(',', $param));

        return in_array($value->getRealMime(), $allowed, true)
            ? null
            : 'Tipe berkas tidak diizinkan.';
    }

    private function checkUnique(mixed $value, string $param): ?string
    {
        if ($this->connection === null) {
            return null;
        }

        $parts = explode(',', $param);
        $table = $parts[0] ?? '';
        $column = $parts[1] ?? '';
        $ignoreId = isset($parts[2]) && $parts[2] !== '' ? (int) $parts[2] : null;

        $qb = $this->connection->table($table)->where($column, '=', $value);
        if ($ignoreId !== null) {
            $qb->where('id', '!=', $ignoreId);
        }

        return $qb->count() > 0 ? 'Nilai sudah digunakan.' : null;
    }

    private function checkExists(mixed $value, string $param): ?string
    {
        if ($this->connection === null) {
            return null;
        }

        $parts = explode(',', $param);
        $table = $parts[0] ?? '';
        $column = $parts[1] ?? 'id';
        $extraCol = $parts[2] ?? null;
        $extraVal = $parts[3] ?? null;

        $qb = $this->connection->table($table)->where($column, '=', $value);
        if ($extraCol !== null && $extraVal !== null) {
            $qb->where($extraCol, '=', $extraVal);
        }

        return $qb->count() === 0 ? 'Pilihan tidak ditemukan di sistem.' : null;
    }

    /**
     * @param list<string> $ruleList
     */
    private function castValue(mixed $value, array $ruleList): mixed
    {
        if ($value instanceof UploadedFile) {
            return $value;
        }
        if (in_array('int', $ruleList, true) || in_array('integer', $ruleList, true)) {
            return (int) $value;
        }
        if (in_array('numeric', $ruleList, true)) {
            return (float) $value;
        }
        if (in_array('bool', $ruleList, true) || in_array('boolean', $ruleList, true)) {
            return in_array($value, [true, 1, '1', 'true', 'on'], true);
        }
        if (is_string($value)) {
            return trim($value);
        }

        return $value;
    }
}
