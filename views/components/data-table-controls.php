<?php

declare(strict_types=1);

/** @var \App\Services\Listing\ListQuery $query */
/** @var \Core\Support\Paginator $paginator */
$actionUrl = is_string($actionUrl ?? null) ? $actionUrl : '';
$placeholder = is_string($placeholder ?? null) ? $placeholder : 'Cari data...';
?>
<form method="get" action="<?= e($actionUrl) ?>" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:0.75rem;margin-bottom:0.85rem;">
    <?php foreach ($query->filters as $fk => $fv) : ?>
        <input type="hidden" name="<?= e($fk) ?>" value="<?= e($fv) ?>">
    <?php endforeach; ?>
    <?php if ($query->sort !== '') : ?>
        <input type="hidden" name="sort" value="<?= e($query->sort) ?>">
        <input type="hidden" name="dir" value="<?= e($query->dir) ?>">
    <?php endif; ?>
    <div style="display:flex;gap:0.5rem;flex:1;min-width:240px;">
        <input type="search" name="search" value="<?= e($query->search) ?>" placeholder="<?= e($placeholder) ?>" class="form-control" data-debounce-search="1" aria-label="Cari">
        <button type="submit" class="btn btn-primary">Cari</button>
        <?php if ($query->search !== '' || $query->filters !== []) : ?>
            <a href="<?= e($actionUrl . '?per_page=' . $query->perPage) ?>" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </div>
    <div style="display:flex;align-items:center;gap:0.45rem;">
        <label for="per-page-select" class="form-label" style="margin:0;white-space:nowrap;">Baris per halaman</label>
        <select id="per-page-select" name="per_page" class="form-select data-table-per-page" style="width:auto;">
            <?php foreach (\App\Services\Listing\ListQuery::ALLOWED_PER_PAGE as $pp) : ?>
                <option value="<?= e($pp) ?>"<?= e($query->perPage === $pp ? ' selected' : '') ?>><?= e($pp) ?> baris</option>
            <?php endforeach; ?>
        </select>
    </div>
</form>
