<?php

declare(strict_types=1);

namespace Core\Queue;

use Core\Database\Connection;
use Core\Support\Clock;

final class JobRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $jobClass, array $payload, string $queue = 'default', int $delaySeconds = 0): int
    {
        $now = $this->clock->now();
        $availableAt = $now->modify('+' . max(0, $delaySeconds) . ' seconds')->format('Y-m-d H:i:s');
        $encoded = json_encode(['job' => $jobClass, 'data' => $payload], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $this->connection->table('jobs')->insert([
            'queue' => $queue,
            'payload' => $encoded,
            'attempts' => 0,
            'available_at' => $availableAt,
            'created_at' => $now->format('Y-m-d H:i:s'),
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function reserveNext(string $queue = 'default'): ?array
    {
        return $this->connection->transaction(function (Connection $conn) use ($queue): ?array {
            $now = $this->clock->nowSql();
            $row = $conn->fetchOne(
                'SELECT * FROM jobs
                 WHERE queue = ? AND reserved_at IS NULL AND failed_at IS NULL AND available_at <= ?
                 ORDER BY id ASC LIMIT 1 FOR UPDATE',
                [$queue, $now]
            );
            if ($row === null) {
                return null;
            }

            $conn->execute(
                'UPDATE jobs SET reserved_at = ?, attempts = attempts + 1, updated_at = ? WHERE id = ?',
                [$now, $now, (int) $row['id']]
            );

            return $row;
        });
    }

    public function delete(int $jobId): void
    {
        $this->connection->execute('DELETE FROM jobs WHERE id = ?', [$jobId]);
    }

    public function markFailed(int $jobId, string $error): void
    {
        $now = $this->clock->nowSql();
        $this->connection->execute(
            'UPDATE jobs SET failed_at = ?, error = ?, updated_at = ? WHERE id = ?',
            [$now, mb_substr($error, 0, 4000), $now, $jobId]
        );
    }

    public function release(int $jobId, int $delaySeconds = 30): void
    {
        $now = $this->clock->now();
        $availableAt = $now->modify('+' . $delaySeconds . ' seconds')->format('Y-m-d H:i:s');
        $this->connection->execute(
            'UPDATE jobs SET reserved_at = NULL, available_at = ?, updated_at = ? WHERE id = ?',
            [$availableAt, $now->format('Y-m-d H:i:s'), $jobId]
        );
    }
}
