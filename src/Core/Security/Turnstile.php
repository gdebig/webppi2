<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Http\Client\HttpClientInterface;

final class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $siteKey,
        private readonly string $secretKey,
    ) {
    }

    public function siteKey(): string
    {
        return $this->siteKey;
    }

    /**
     * Memverifikasi token Turnstile dengan timeout 5 detik. Gagal jaringan = tolak (SECURITY.md 9a).
     */
    public function verify(?string $token, string $remoteIp): bool
    {
        if ($token === null || trim($token) === '' || $this->secretKey === '') {
            return false;
        }

        try {
            $response = $this->httpClient->postForm(
                self::VERIFY_URL,
                [
                    'secret' => $this->secretKey,
                    'response' => trim($token),
                    'remoteip' => $remoteIp,
                ],
                [],
                5
            );
        } catch (\Throwable) {
            return false;
        }

        if (!$response->isSuccessful()) {
            return false;
        }

        $json = $response->json();

        return ($json['success'] ?? false) === true;
    }
}
