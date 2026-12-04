<?php

declare(strict_types=1);

namespace Core\Database;

use PDO;
use PDOStatement;

final class Connection
{
    private PDO $pdo;

    public function __construct(
        string $dsn,
        string $username = '',
        string $password = '',
        ?PDO $existingPdo = null,
    ) {
        if ($existingPdo !== null) {
            $this->pdo = $existingPdo;

            return;
        }

        $this->pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        if (str_starts_with($dsn, 'mysql:')) {
            $this->pdo->exec(
                "SET SESSION character_set_client = 'utf8mb4', "
                . "SESSION character_set_results = 'utf8mb4', "
                . "SESSION character_set_connection = 'utf8mb4', "
                . "SESSION collation_connection = 'utf8mb4_0900_ai_ci', "
                . "SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', "
                . "SESSION time_zone = '+07:00'"
            );
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $host = is_string($config['host'] ?? null) ? $config['host'] : '127.0.0.1';
        $port = is_scalar($config['port'] ?? null) ? (string) $config['port'] : '3306';
        $database = is_string($config['database'] ?? null) ? $config['database'] : '';
        $username = is_string($config['username'] ?? null) ? $config['username'] : 'root';
        $password = is_string($config['password'] ?? null) ? $config['password'] : '';

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);

        return new self($dsn, $username, $password);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param list<mixed>|array<string, mixed> $bindings
     */
    public function execute(string $sql, array $bindings = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);

        return $stmt;
    }

    /**
     * @param list<mixed>|array<string, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $bindings = []): array
    {
        $stmt = $this->execute($sql, $bindings);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param list<mixed>|array<string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $bindings = []): ?array
    {
        $stmt = $this->execute($sql, $bindings);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @param list<mixed>|array<string, mixed> $bindings
     */
    public function fetchColumn(string $sql, array $bindings = []): mixed
    {
        $stmt = $this->execute($sql, $bindings);

        return $stmt->fetchColumn();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * @template T
     * @param callable(Connection): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $callback($this);
            if ($started) {
                $this->pdo->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function table(string $table): QueryBuilder
    {
        return (new QueryBuilder($this))->from($table);
    }
}
