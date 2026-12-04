<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Http\Client\HttpClientInterface;

final class Hasher
{
    private const MIN_LENGTH = 10;

    public function __construct(
        private readonly ?HttpClientInterface $httpClient = null,
        private readonly bool $hibpEnabled = false,
    ) {
    }

    public function hash(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_ARGON2ID);
    }

    public function verify(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    /**
     * Memvalidasi kekuatan password sesuai SECURITY.md bagian 2:
     * minimal 10 karakter dan (bila aktif) tidak ada di daftar bocor HIBP (k-anonymity).
     *
     * @return list<string>
     */
    public function validatePolicy(string $plainPassword, ?bool $checkHibpOverride = null): array
    {
        $errors = [];

        if (mb_strlen($plainPassword, 'UTF-8') < self::MIN_LENGTH) {
            $errors[] = 'Password minimal ' . self::MIN_LENGTH . ' karakter.';
        }

        $shouldCheckHibp = $checkHibpOverride ?? $this->hibpEnabled;
        if ($shouldCheckHibp && $this->httpClient !== null && $errors === []) {
            if ($this->isPwned($plainPassword)) {
                $errors[] = 'Password ini pernah muncul dalam kebocoran data. Gunakan password lain.';
            }
        }

        return $errors;
    }

    private function isPwned(string $plainPassword): bool
    {
        if ($this->httpClient === null) {
            return false;
        }

        $sha1 = strtoupper(sha1($plainPassword));
        $prefix = substr($sha1, 0, 5);
        $suffix = substr($sha1, 5);

        try {
            $response = $this->httpClient->get(
                'https://api.pwnedpasswords.com/range/' . $prefix,
                ['Add-Padding' => 'true', 'User-Agent' => 'FAIR2-WebPPI-FTUI'],
                5
            );
            if (!$response->isSuccessful()) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        foreach (preg_split('/\r\n|\r|\n/', $response->body) ?: [] as $line) {
            $parts = explode(':', trim($line));
            if (count($parts) === 2 && hash_equals(strtoupper($parts[0]), $suffix) && (int) $parts[1] > 0) {
                return true;
            }
        }

        return false;
    }
}
