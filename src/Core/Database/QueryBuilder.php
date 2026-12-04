<?php

declare(strict_types=1);

namespace Core\Database;

use Core\Support\Str;
use InvalidArgumentException;

final class QueryBuilder
{
    private string $table = '';

    /** @var list<string|RawExpression> */
    private array $columns = [];

    /** @var list<string> */
    private array $joins = [];

    /** @var list<string> */
    private array $wheres = [];

    /** @var list<mixed> */
    private array $bindings = [];

    /** @var list<string> */
    private array $orders = [];

    private ?int $limit = null;
    private ?int $offset = null;
    private bool $distinct = false;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Hanya untuk ekspresi statis literal. Wajib disertai komentar // SAFE-RAW: <alasan>.
     */
    public static function raw(string $staticExpression): RawExpression
    {
        return new RawExpression($staticExpression);
    }

    public function from(string $table, ?string $alias = null): self
    {
        $this->table = $this->validateIdentifier($table);
        if ($alias !== null) {
            $this->table .= ' AS ' . $this->validateIdentifier($alias);
        }

        return $this;
    }

    /**
     * @param list<string|RawExpression> $columns
     */
    public function select(array $columns): self
    {
        $this->columns = [];
        foreach ($columns as $col) {
            if ($col instanceof RawExpression) {
                $this->columns[] = $col;
            } else {
                $this->columns[] = $this->validateColumnExpression($col);
            }
        }

        return $this;
    }

    public function distinct(): self
    {
        $this->distinct = true;

        return $this;
    }

    public function join(string $table, string $first, string $second, string $type = 'INNER'): self
    {
        $upperType = strtoupper($type);
        if (!in_array($upperType, ['INNER', 'LEFT', 'RIGHT'], true)) {
            throw new InvalidArgumentException('Tipe join tidak valid.');
        }

        $safeTable = $this->validateTableWithOptionalAlias($table);
        $safeFirst = $this->validateIdentifier($first);
        $safeSecond = $this->validateIdentifier($second);
        $this->joins[] = sprintf('%s JOIN %s ON %s = %s', $upperType, $safeTable, $safeFirst, $safeSecond);

        return $this;
    }

    public function leftJoin(string $table, string $first, string $second): self
    {
        return $this->join($table, $first, $second, 'LEFT');
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        $safeCol = $this->validateIdentifier($column);
        $op = strtoupper(trim($operator));
        if (!in_array($op, ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE'], true)) {
            throw new InvalidArgumentException('Operator WHERE tidak diizinkan: ' . $operator);
        }

        $this->wheres[] = $op === 'LIKE'
            ? sprintf("%s LIKE ? ESCAPE '\\\\'", $safeCol)
            : sprintf('%s %s ?', $safeCol, $op);
        $this->bindings[] = $value;

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->wheres[] = $this->validateIdentifier($column) . ' IS NULL';

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->wheres[] = $this->validateIdentifier($column) . ' IS NOT NULL';

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    public function whereIn(string $column, array $values): self
    {
        $safeCol = $this->validateIdentifier($column);
        if ($values === []) {
            $this->wheres[] = '1 = 0';

            return $this;
        }

        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $this->wheres[] = sprintf('%s IN (%s)', $safeCol, $placeholders);
        foreach ($values as $v) {
            $this->bindings[] = $v;
        }

        return $this;
    }

    /**
     * Pencarian LIKE aman di beberapa kolom allowlist sekaligus (OR group).
     *
     * @param list<string> $columns
     */
    public function whereSearch(array $columns, string $keyword): self
    {
        $trimmed = trim($keyword);
        if ($trimmed === '' || $columns === []) {
            return $this;
        }

        $escaped = '%' . Str::escapeLike($trimmed) . '%';
        $parts = [];
        foreach ($columns as $col) {
            $parts[] = sprintf("%s LIKE ? ESCAPE '\\\\'", $this->validateIdentifier($col));
            $this->bindings[] = $escaped;
        }

        $this->wheres[] = '(' . implode(' OR ', $parts) . ')';

        return $this;
    }

    public function whereRaw(RawExpression $expression, mixed ...$bindings): self
    {
        $this->wheres[] = '(' . $expression->sql . ')';
        foreach ($bindings as $binding) {
            $this->bindings[] = $binding;
        }

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $safeCol = $this->validateIdentifier($column);
        $dir = strtoupper(trim($direction));
        if (!in_array($dir, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Arah urutan hanya boleh ASC atau DESC.');
        }

        $this->orders[] = $safeCol . ' ' . $dir;

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        return $this->connection->fetchAll($this->toSql(), $this->bindings);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $clone = clone $this;
        $clone->limit = 1;

        return $this->connection->fetchOne($clone->toSql(), $clone->bindings);
    }

    public function count(string $column = '*'): int
    {
        $col = $column === '*' ? '*' : ($this->distinct ? 'DISTINCT ' . $this->validateIdentifier($column) : $this->validateIdentifier($column));
        $sql = 'SELECT COUNT(' . $col . ') FROM ' . $this->table;
        if ($this->joins !== []) {
            $sql .= ' ' . implode(' ', $this->joins);
        }
        if ($this->wheres !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $this->wheres);
        }

        return (int) $this->connection->fetchColumn($sql, $this->bindings);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        if ($data === []) {
            throw new InvalidArgumentException('Data insert tidak boleh kosong.');
        }

        $cols = [];
        $placeholders = [];
        $values = [];
        foreach ($data as $column => $value) {
            $cols[] = $this->validateIdentifier($column);
            $placeholders[] = '?';
            $values[] = $value;
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table,
            implode(', ', $cols),
            implode(', ', $placeholders)
        );
        $this->connection->execute($sql, $values);

        return $this->connection->lastInsertId();
    }

    /**
     * Upsert aman dengan ON DUPLICATE KEY UPDATE.
     *
     * @param array<string, mixed> $data
     * @param list<string> $updateColumns
     */
    public function upsert(array $data, array $updateColumns): int
    {
        if ($data === [] || $updateColumns === []) {
            throw new InvalidArgumentException('Data dan kolom update upsert tidak boleh kosong.');
        }

        $cols = [];
        $placeholders = [];
        $values = [];
        foreach ($data as $column => $value) {
            $cols[] = $this->validateIdentifier($column);
            $placeholders[] = '?';
            $values[] = $value;
        }

        $updates = [];
        foreach ($updateColumns as $col) {
            $safeCol = $this->validateIdentifier($col);
            $updates[] = sprintf('%s = VALUES(%s)', $safeCol, $safeCol);
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
            $this->table,
            implode(', ', $cols),
            implode(', ', $placeholders),
            implode(', ', $updates)
        );

        return $this->connection->execute($sql, $values)->rowCount();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(array $data): int
    {
        if ($data === []) {
            return 0;
        }
        if ($this->wheres === []) {
            throw new InvalidArgumentException('UPDATE tanpa klausa WHERE ditolak.');
        }

        $sets = [];
        $values = [];
        foreach ($data as $column => $value) {
            $sets[] = $this->validateIdentifier($column) . ' = ?';
            $values[] = $value;
        }

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s',
            $this->table,
            implode(', ', $sets),
            implode(' AND ', $this->wheres)
        );

        return $this->connection->execute($sql, array_merge($values, $this->bindings))->rowCount();
    }

    public function delete(): int
    {
        if ($this->wheres === []) {
            throw new InvalidArgumentException('DELETE tanpa klausa WHERE ditolak.');
        }

        $sql = sprintf('DELETE FROM %s WHERE %s', $this->table, implode(' AND ', $this->wheres));

        return $this->connection->execute($sql, $this->bindings)->rowCount();
    }

    public function toSql(): string
    {
        $selectList = '*';
        if ($this->columns !== []) {
            $selectList = implode(', ', array_map(
                static fn (string|RawExpression $c): string => $c instanceof RawExpression ? $c->sql : $c,
                $this->columns
            ));
        }

        $sql = 'SELECT ' . ($this->distinct ? 'DISTINCT ' : '') . $selectList . ' FROM ' . $this->table;

        if ($this->joins !== []) {
            $sql .= ' ' . implode(' ', $this->joins);
        }
        if ($this->wheres !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $this->wheres);
        }
        if ($this->orders !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orders);
        }
        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }
        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql;
    }

    /**
     * @return list<mixed>
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }

    private function validateIdentifier(string $identifier): string
    {
        $trimmed = trim($identifier);
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException('Identifier SQL tidak valid: ' . $identifier);
        }

        $parts = explode('.', $trimmed);

        return implode('.', array_map(static fn (string $p): string => '`' . $p . '`', $parts));
    }

    private function validateColumnExpression(string $expr): string
    {
        $trimmed = trim($expr);
        if ($trimmed === '*') {
            return '*';
        }
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\.\*$/', $trimmed, $m) === 1) {
            return '`' . $m[1] . '`.*';
        }

        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) === 1) {
            $col = $this->validateIdentifier($m[1]);

            return isset($m[2]) ? $col . ' AS `' . $m[2] . '`' : $col;
        }

        throw new InvalidArgumentException('Ekspresi kolom SQL tidak valid: ' . $expr);
    }

    private function validateTableWithOptionalAlias(string $table): string
    {
        $trimmed = trim($table);
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) === 1) {
            $tbl = '`' . $m[1] . '`';

            return isset($m[2]) ? $tbl . ' AS `' . $m[2] . '`' : $tbl;
        }

        throw new InvalidArgumentException('Nama tabel SQL tidak valid: ' . $table);
    }
}
