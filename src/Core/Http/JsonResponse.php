<?php

declare(strict_types=1);

namespace Core\Http;

final class JsonResponse extends Response
{
    /**
     * @param array<string, mixed>|list<mixed> $data
     * @param array<string, string> $headers
     */
    public function __construct(array $data, int $status = 200, array $headers = [])
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers['Content-Type'] = 'application/json; charset=UTF-8';
        parent::__construct($encoded, $status, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    public function decoded(): array
    {
        $result = json_decode($this->content, true, 512, JSON_THROW_ON_ERROR);

        return is_array($result) ? $result : [];
    }
}
