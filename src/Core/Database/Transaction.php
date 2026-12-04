<?php

declare(strict_types=1);

namespace Core\Database;

final class Transaction
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @template T
     * @param callable(Connection): T $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        return $this->connection->transaction($callback);
    }
}
