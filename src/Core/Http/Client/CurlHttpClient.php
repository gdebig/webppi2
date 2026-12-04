<?php

declare(strict_types=1);

namespace Core\Http\Client;

use RuntimeException;

final class CurlHttpClient implements HttpClientInterface
{
    public function get(string $url, array $headers = [], int $timeoutSeconds = 5): HttpResponse
    {
        return $this->request('GET', $url, null, $headers, $timeoutSeconds);
    }

    public function postForm(string $url, array $data, array $headers = [], int $timeoutSeconds = 5): HttpResponse
    {
        $headers['Content-Type'] = 'application/x-www-form-urlencoded';

        return $this->request('POST', $url, http_build_query($data), $headers, $timeoutSeconds);
    }

    public function postJson(string $url, array $payload, array $headers = [], int $timeoutSeconds = 10): HttpResponse
    {
        $headers['Content-Type'] = 'application/json';
        $headers['Accept'] = 'application/json';
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $this->request('POST', $url, $body, $headers, $timeoutSeconds);
    }

    /**
     * @param non-empty-string $method
     * @param array<string, string> $headers
     */
    private function request(
        string $method,
        string $url,
        ?string $body,
        array $headers,
        int $timeoutSeconds,
    ): HttpResponse {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi koneksi HTTP.');
        }

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = $k . ': ' . $v;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $formattedHeaders,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeoutSeconds),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($result === false || $err !== '') {
            throw new RuntimeException('Koneksi HTTP gagal: ' . $err);
        }

        return new HttpResponse($statusCode, is_string($result) ? $result : '');
    }
}
