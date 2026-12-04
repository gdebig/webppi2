<?php

declare(strict_types=1);

namespace App\Repositories;

use Core\Database\Connection;
use Core\Support\Clock;

final class SettingRepository
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $raw = $this->db->fetchColumn('SELECT value_json FROM settings WHERE setting_key = ?', [$key]);
        if (!is_string($raw)) {
            return $default;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $this->cache[$key] = $decoded;

            return $decoded;
        } catch (\JsonException) {
            return $default;
        }
    }

    public function getFloat(string $key, float $default): float
    {
        $val = $this->get($key, $default);

        return is_numeric($val) ? (float) $val : $default;
    }

    public function getInt(string $key, int $default): int
    {
        $val = $this->get($key, $default);

        return is_numeric($val) ? (int) $val : $default;
    }

    public function getBool(string $key, bool $default): bool
    {
        $val = $this->get($key, $default);

        return is_bool($val) ? $val : filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM settings ORDER BY setting_group ASC, setting_key ASC');
        foreach ($rows as &$row) {
            try {
                $row['value'] = json_decode((string) $row['value_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $row['value'] = null;
            }
        }

        return $rows;
    }

    public function set(string $key, mixed $value, ?int $updatedBy = null): void
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->db->table('settings')->where('setting_key', '=', $key)->update([
            'value_json' => $encoded,
            'updated_by' => $updatedBy,
            'updated_at' => $this->clock->nowSql(),
        ]);
        $this->cache[$key] = $value;
    }

    public function clearCache(): void
    {
        $this->cache = [];
    }
}
