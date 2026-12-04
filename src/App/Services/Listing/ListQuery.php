<?php

declare(strict_types=1);

namespace App\Services\Listing;

use Core\Database\QueryBuilder;
use Core\Http\Request;
use Core\Support\Paginator;

final class ListQuery
{
    public const ALLOWED_PER_PAGE = [10, 25, 50, 100];

    public readonly string $search;
    public readonly string $sort;
    public readonly string $dir;
    public readonly int $page;
    public readonly int $perPage;

    /** @var array<string, string> */
    public readonly array $filters;

    /**
     * @param array<string, string> $filters
     */
    public function __construct(
        string $search = '',
        string $sort = '',
        string $dir = 'asc',
        int $page = 1,
        int $perPage = 25,
        array $filters = [],
    ) {
        $this->search = trim($search);
        $this->sort = trim($sort);
        $this->dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';
        $this->page = max(1, $page);
        $this->perPage = in_array($perPage, self::ALLOWED_PER_PAGE, true) ? $perPage : 25;
        $this->filters = $filters;
    }

    /**
     * @param list<string> $allowedFilters
     */
    public static function fromRequest(Request $request, array $allowedFilters = []): self
    {
        $search = is_string($request->query('search')) ? $request->query('search') : '';
        $sort = is_string($request->query('sort')) ? $request->query('sort') : '';
        $dir = is_string($request->query('dir')) ? $request->query('dir') : 'asc';
        $page = is_numeric($request->query('page')) ? (int) $request->query('page') : 1;
        $perPage = is_numeric($request->query('per_page')) ? (int) $request->query('per_page') : 25;

        // Juga dukung parameter DataTables server-side jika dipanggil AJAX DataTables
        if ($request->query('length') !== null && is_numeric($request->query('length'))) {
            $perPage = (int) $request->query('length');
        }
        if ($request->query('start') !== null && is_numeric($request->query('start')) && $perPage > 0) {
            $page = ((int) floor(((int) $request->query('start')) / $perPage)) + 1;
        }
        $dtSearch = $request->query('search');
        if (is_array($dtSearch) && is_string($dtSearch['value'] ?? null)) {
            $search = $dtSearch['value'];
        }

        $filters = [];
        foreach ($allowedFilters as $key) {
            $val = $request->query($key);
            if (is_scalar($val) && trim((string) $val) !== '') {
                $filters[$key] = trim((string) $val);
            }
        }

        return new self($search, $sort, $dir, $page, $perPage, $filters);
    }

    /**
     * Menerapkan pencarian, sort allowlist, dan pagination pada QueryBuilder.
     *
     * @param list<string> $searchableColumns
     * @param array<string, string> $sortableColumns map alias => sql_column
     */
    public function applyAndPaginate(
        QueryBuilder $qb,
        array $searchableColumns,
        array $sortableColumns,
        string $defaultSortColumn,
        string $defaultDir = 'DESC',
        string $countColumn = '*',
    ): Paginator {
        if ($this->search !== '' && $searchableColumns !== []) {
            $qb->whereSearch($searchableColumns, $this->search);
        }

        $total = $qb->count($countColumn);
        $lastPage = max(1, (int) ceil($total / max(1, $this->perPage)));
        $effectivePage = min($this->page, $lastPage);

        if ($this->sort !== '' && isset($sortableColumns[$this->sort])) {
            $qb->orderBy($sortableColumns[$this->sort], strtoupper($this->dir));
        } else {
            $qb->orderBy($defaultSortColumn, strtoupper($defaultDir));
        }

        $offset = ($effectivePage - 1) * $this->perPage;
        $items = $qb->limit($this->perPage)->offset($offset)->get();

        return new Paginator($items, $total, $this->perPage, $effectivePage);
    }
}
