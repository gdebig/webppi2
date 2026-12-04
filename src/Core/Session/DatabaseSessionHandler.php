<?php

declare(strict_types=1);

namespace Core\Session;

use Core\Database\Connection;
use SessionHandlerInterface;

final class DatabaseSessionHandler implements SessionHandlerInterface
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $row = $this->connection->fetchOne(
            'SELECT payload FROM sessions WHERE id = ?',
            [$id]
        );

        return is_string($row['payload'] ?? null) ? $row['payload'] : '';
    }

    public function write(string $id, string $data): bool
    {
        $this->connection->execute(
            'INSERT INTO sessions (id, payload, last_activity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), last_activity = VALUES(last_activity)',
            [$id, $data, time()]
        );

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->connection->execute('DELETE FROM sessions WHERE id = ?', [$id]);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        $cutoff = time() - $max_lifetime;

        return $this->connection->execute(
            'DELETE FROM sessions WHERE last_activity < ?',
            [$cutoff]
        )->rowCount();
    }
}
