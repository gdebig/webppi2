<?php

declare(strict_types=1);

/** @var \Core\Support\Paginator $paginator */
/** @var \App\Services\Listing\ListQuery $query */
$actionUrl = is_string($actionUrl ?? null) ? $actionUrl : '';
$baseParams = array_merge($query->filters, [
    'per_page' => $query->perPage,
]);
if ($query->search !== '') {
    $baseParams['search'] = $query->search;
}
if ($query->sort !== '') {
    $baseParams['sort'] = $query->sort;
    $baseParams['dir'] = $query->dir;
}

$lastPage = $paginator->lastPage();
$curPage = $paginator->currentPage;
$pageUrl = static fn (int $p): string => $actionUrl . '?' . http_build_query(array_merge($baseParams, ['page' => $p]));

$windowStart = max(1, $curPage - 2);
$windowEnd = min($lastPage, $curPage + 2);
?>
<nav aria-label="Paginasi tabel" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:0.65rem;margin-top:0.85rem;">
    <div style="font-size:0.86rem;color:#475569;">
        <?php if ($paginator->total === 0) : ?>
            <?= e($query->search !== '' ? __('app.no_results', ['query' => $query->search]) : __('app.no_data')) ?>
        <?php else : ?>
            Menampilkan <strong><?= e($paginator->from()) ?>–<?= e($paginator->to()) ?></strong> dari <strong><?= e($paginator->total) ?></strong> data ·
            Halaman <strong><?= e($curPage) ?></strong> / <?= e($lastPage) ?>
        <?php endif; ?>
    </div>
    <?php if ($paginator->total > 0) : ?>
        <div style="display:flex;flex-wrap:wrap;gap:0.3rem;align-items:center;">
            <?php if ($curPage > 1) : ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl(1)) ?>">« Awal</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl($curPage - 1)) ?>">‹ Sebelumnya</a>
            <?php else : ?>
                <span class="btn btn-sm btn-outline-secondary" style="opacity:0.45;pointer-events:none;">« Awal</span>
                <span class="btn btn-sm btn-outline-secondary" style="opacity:0.45;pointer-events:none;">‹ Sebelumnya</span>
            <?php endif; ?>

            <?php if ($windowStart > 1) : ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl(1)) ?>">1</a>
                <?php if ($windowStart > 2) : ?>
                    <span style="padding:0 0.25rem;color:#64748b;">…</span>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $windowStart; $p <= $windowEnd; $p++) : ?>
                <?php if ($p === $curPage) : ?>
                    <span class="btn btn-sm btn-primary" aria-current="page"><?= e($p) ?></span>
                <?php else : ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl($p)) ?>"><?= e($p) ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $lastPage) : ?>
                <?php if ($windowEnd < $lastPage - 1) : ?>
                    <span style="padding:0 0.25rem;color:#64748b;">…</span>
                <?php endif; ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl($lastPage)) ?>"><?= e($lastPage) ?></a>
            <?php endif; ?>

            <?php if ($curPage < $lastPage) : ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl($curPage + 1)) ?>">Berikutnya ›</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e($pageUrl($lastPage)) ?>">Akhir »</a>
            <?php else : ?>
                <span class="btn btn-sm btn-outline-secondary" style="opacity:0.45;pointer-events:none;">Berikutnya ›</span>
                <span class="btn btn-sm btn-outline-secondary" style="opacity:0.45;pointer-events:none;">Akhir »</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</nav>
