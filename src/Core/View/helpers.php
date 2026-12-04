<?php

declare(strict_types=1);

use Core\View\View;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_scalar($value) || $value instanceof Stringable) {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return '';
    }
}

if (!function_exists('sanitized_html')) {
    /**
     * Hanya digunakan untuk kolom *_html yang sudah disanitasi HTMLPurifier.
     * Wajib disertai komentar PHP: /* SANITIZED: <kolom> *\/
     */
    function sanitized_html(?string $html): string
    {
        return $html ?? '';
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return View::getCsrfToken();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        $upper = strtoupper($method);
        if (!in_array($upper, ['PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('Metode HTTP override tidak valid: ' . $method);
        }

        return '<input type="hidden" name="_method" value="' . e($upper) . '">';
    }
}

if (!function_exists('vite')) {
    /**
     * Memuat aset Vite dari public/build/manifest.json atau fallback aset lokal.
     */
    function vite(string $entry): string
    {
        return View::viteTag($entry);
    }
}

if (!function_exists('partial')) {
    /**
     * @param array<string, mixed> $data
     */
    function partial(string $template, array $data = []): string
    {
        return View::renderPartial($template, $data);
    }
}

if (!function_exists('__')) {
    /**
     * @param array<string, scalar> $replace
     */
    function __(string $key, array $replace = []): string
    {
        return View::translate($key, $replace);
    }
}

if (!function_exists('json_attr')) {
    /**
     * Encode JSON aman untuk atribut HTML data-*.
     */
    function json_attr(mixed $value): string
    {
        $json = json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );

        return e($json);
    }
}

if (!function_exists('format_number_id')) {
    function format_number_id(?float $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '—';
        }

        return number_format($value, $decimals, ',', '.');
    }
}

if (!function_exists('format_date_id')) {
    function format_date_id(?string $dateTime, bool $withTime = false): string
    {
        if ($dateTime === null || $dateTime === '') {
            return '—';
        }

        try {
            $dt = new DateTimeImmutable($dateTime, new DateTimeZone('Asia/Jakarta'));
        } catch (Throwable) {
            return e($dateTime);
        }

        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $month = $months[(int) $dt->format('n')] ?? $dt->format('M');
        $formatted = $dt->format('j') . ' ' . $month . ' ' . $dt->format('Y');

        if ($withTime) {
            $formatted .= ' ' . $dt->format('H.i') . ' WIB';
        }

        return $formatted;
    }
}
