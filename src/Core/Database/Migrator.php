<?php

declare(strict_types=1);

namespace Core\Database;

use RuntimeException;

final class Migrator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $migrationsDir,
    ) {
    }

    public function ensureMigrationsTable(): void
    {
        $this->connection->execute(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                batch INT UNSIGNED NOT NULL,
                executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }

    /**
     * @return list<string>
     */
    public function migrate(): array
    {
        $this->ensureMigrationsTable();

        $appliedRows = $this->connection->fetchAll('SELECT migration FROM schema_migrations');
        $applied = [];
        foreach ($appliedRows as $row) {
            if (is_string($row['migration'] ?? null)) {
                $applied[$row['migration']] = true;
            }
        }

        $maxBatch = (int) $this->connection->fetchColumn('SELECT COALESCE(MAX(batch), 0) FROM schema_migrations');
        $nextBatch = $maxBatch + 1;

        $files = glob($this->migrationsDir . DIRECTORY_SEPARATOR . '*.sql');
        if ($files === false) {
            return [];
        }
        sort($files);

        $executed = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($applied[$name])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Gagal membaca berkas migrasi: ' . $name);
            }

            foreach ($this->splitStatements($sql) as $statement) {
                $this->connection->execute($statement);
            }

            $this->connection->execute(
                'INSERT INTO schema_migrations (migration, batch) VALUES (?, ?)',
                [$name, $nextBatch]
            );
            $executed[] = $name;
        }

        return $executed;
    }

    /**
     * @return list<string>
     */
    private function splitStatements(string $sql): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $sql);
        $clean = [];
        foreach ($lines !== false ? $lines : [] as $line) {
            if (preg_match('/^\s*--/', $line) === 1) {
                continue;
            }
            $clean[] = $line;
        }
        $joined = implode("\n", $clean);
        $parts = explode(';', $joined);

        $statements = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
        }

        return $statements;
    }
}
