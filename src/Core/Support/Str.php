<?php

declare(strict_types=1);

namespace Core\Support;

final class Str
{
    public static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function randomHex(int $bytes = 32): string
    {
        if ($bytes < 1) {
            throw new \InvalidArgumentException('Jumlah byte minimal 1.');
        }

        return bin2hex(random_bytes($bytes));
    }

    public static function randomPassword(int $length = 20): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*-_+=';
        $max = strlen($alphabet) - 1;
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $alphabet[random_int(0, $max)];
        }

        return $result;
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public static function sanitizeFilename(string $filename): string
    {
        $base = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $filename));
        $cleaned = preg_replace('/[\x00-\x1F\x7F"<>|:*?]/', '', $base);
        $cleaned = trim((string) $cleaned);

        return $cleaned !== '' ? mb_substr($cleaned, 0, 200) : 'berkas';
    }

    public static function slug(string $value): string
    {
        $lower = strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $lower);

        return trim((string) $slug, '-');
    }

    public static function plainLength(string $text): int
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($text));

        return mb_strlen((string) $normalized, 'UTF-8');
    }
}
