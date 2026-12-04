<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Session\SessionManager;
use Core\Support\Clock;

/**
 * Captcha gambar lokal berbasis GD tanpa layanan pihak ketiga.
 * Jawaban disimpan sebagai hash di sesi server, sekali pakai, dan kedaluwarsa dalam 5 menit.
 */
final class Captcha
{
    private const SESSION_HASH_KEY = '_captcha_hash';
    private const SESSION_EXPIRES_KEY = '_captcha_expires_at';
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 6;
    private const TTL_SECONDS = 300;

    public function __construct(
        private readonly SessionManager $session,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Membuat kode captcha acak baru dan menyimpannya (ter-hash) di sesi server.
     */
    public function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        $this->session->set(self::SESSION_HASH_KEY, hash('sha256', $code));
        $this->session->set(self::SESSION_EXPIRES_KEY, $this->clock->timestamp() + self::TTL_SECONDS);

        return $code;
    }

    /**
     * Menghasilkan gambar PNG captcha menggunakan GD dengan garis dan titik pengacak.
     */
    public function renderPng(): string
    {
        $code = $this->generate();
        $width = 190;
        $height = 54;

        $img = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($img, 241, 245, 249);
        $border = imagecolorallocate($img, 203, 213, 225);
        $textColor = imagecolorallocate($img, 26, 62, 114); // Biru UI #1A3E72
        $accentColor = imagecolorallocate($img, 148, 163, 184);
        $noiseColor = imagecolorallocate($img, 180, 194, 210);

        if ($bg !== false) {
            imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $bg);
        }
        if ($border !== false) {
            imagerectangle($img, 0, 0, $width - 1, $height - 1, $border);
        }

        // Garis pengacak
        if ($accentColor !== false) {
            for ($i = 0; $i < 6; $i++) {
                imageline(
                    $img,
                    random_int(0, $width),
                    random_int(0, $height),
                    random_int(0, $width),
                    random_int(0, $height),
                    $accentColor
                );
            }
        }

        // Titik noise
        if ($noiseColor !== false) {
            for ($i = 0; $i < 120; $i++) {
                imagesetpixel($img, random_int(1, $width - 2), random_int(1, $height - 2), $noiseColor);
            }
        }

        // Gambar karakter dengan perbesaran 2x melalui kanvas per karakter agar jelas dibaca
        if ($textColor !== false && $bg !== false) {
            $x = 16;
            for ($i = 0, $len = strlen($code); $i < $len; $i++) {
                $charImg = imagecreatetruecolor(12, 18);
                $charBg = imagecolorallocate($charImg, 241, 245, 249);
                $charFg = imagecolorallocate($charImg, 26, 62, 114);
                if ($charBg !== false) {
                    imagefilledrectangle($charImg, 0, 0, 11, 17, $charBg);
                    imagecolortransparent($charImg, $charBg);
                }
                if ($charFg !== false) {
                    imagestring($charImg, 5, 1, 1, $code[$i], $charFg);
                }
                $dstY = random_int(8, 16);
                imagecopyresized($img, $charImg, $x, $dstY, 0, 0, 22, 32, 12, 18);
                imagedestroy($charImg);
                $x += 27;
            }
        }

        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return is_string($png) ? $png : '';
    }

    /**
     * Memverifikasi jawaban pengguna (case-insensitive, sekali pakai / langsung dihapus dari sesi).
     */
    public function verify(?string $answer): bool
    {
        $expectedHash = $this->session->get(self::SESSION_HASH_KEY);
        $expiresAt = $this->session->get(self::SESSION_EXPIRES_KEY);

        // Hapus segera agar satu kode captcha tidak dapat dipakai ulang (anti-replay)
        $this->session->remove(self::SESSION_HASH_KEY);
        $this->session->remove(self::SESSION_EXPIRES_KEY);

        if (!is_string($expectedHash) || $expectedHash === '' || !is_int($expiresAt)) {
            return false;
        }

        if ($this->clock->timestamp() > $expiresAt) {
            return false;
        }

        if ($answer === null) {
            return false;
        }

        $normalized = strtoupper(preg_replace('/\s+/', '', trim($answer)) ?? '');
        if ($normalized === '') {
            return false;
        }

        return hash_equals($expectedHash, hash('sha256', $normalized));
    }
}
