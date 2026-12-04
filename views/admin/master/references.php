<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$super = !empty($isSuperAdmin);
$editing = is_array($editRef ?? null) ? $editRef : null;
$formAction = $editing !== null ? '/admin/master/references/' . (int) $editing['id'] : '/admin/master/references';
?>
<?php $view->startSection('content'); ?>
<?php if ($super) : ?>
<div class="card">
    <div class="card-header">
        <span><?= e($editing !== null ? 'Ubah Referensi Dropdown #' . (int) $editing['id'] : 'Tambah Referensi Dropdown (Super Admin)') ?></span>
        <?php if ($editing !== null) : ?>
            <a href="/admin/master/references" class="btn btn-sm btn-outline-secondary">Batal Ubah</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>" class="grid-4">
            <?= csrf_field() ?>
            <?php if ($editing !== null) : ?>
                <?= method_field('PUT') ?>
            <?php endif; ?>
            <div>
                <label class="form-label" for="ref-group">Grup *</label>
                <input id="ref-group" name="option_group" list="ref-group-list" class="form-control" value="<?= e($editing['option_group'] ?? '') ?>" placeholder="mis. edu_degree" required>
                <datalist id="ref-group-list">
                    <?php foreach ((array) ($groups ?? []) as $g) : ?>
                        <option value="<?= e($g) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div>
                <label class="form-label" for="ref-code">Kode *</label>
                <input id="ref-code" name="code" class="form-control" value="<?= e($editing['code'] ?? '') ?>" placeholder="mis. s3" required>
            </div>
            <div>
                <label class="form-label" for="ref-label">Label *</label>
                <input id="ref-label" name="label" class="form-control" value="<?= e($editing['label'] ?? '') ?>" placeholder="Label yang tampil di dropdown" required>
            </div>
            <div>
                <label class="form-label" for="ref-sort">Urutan</label>
                <input id="ref-sort" name="sort_order" type="number" min="0" max="9999" class="form-control" value="<?= e($editing['sort_order'] ?? '0') ?>">
            </div>
            <div>
                <label>
                    <input type="checkbox" name="is_active" value="1"<?= e($editing === null || (int) ($editing['is_active'] ?? 1) === 1 ? ' checked' : '') ?>>
                    Aktif
                </label>
            </div>
            <div style="display:flex;gap:0.4rem;align-items:end;">
                <button type="submit" class="btn btn-primary"><?= e($editing !== null ? 'Simpan Perubahan' : '+ Tambah Referensi') ?></button>
                <?php if ($editing !== null) : ?>
                    <a href="/admin/master/references" class="btn btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Referensi Dropdown (`ref_options`)</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/master/references', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari grup, kode, atau label...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Grup</th>
                        <th>Kode</th>
                        <th>Label</th>
                        <th class="tabular-nums">Urutan</th>
                        <th>Status</th>
                        <?php if ($super) : ?>
                            <th>Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paginator->items as $r) : ?>
                    <tr>
                        <td><?= e($r['option_group']) ?></td>
                        <td><code><?= e($r['code']) ?></code></td>
                        <td><?= e($r['label']) ?></td>
                        <td class="tabular-nums"><?= e($r['sort_order']) ?></td>
                        <td>
                            <span class="badge <?= e((int) ($r['is_active'] ?? 1) === 1 ? 'text-bg-success' : 'text-bg-secondary') ?>">
                                <?= e((int) ($r['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif') ?>
                            </span>
                        </td>
                        <?php if ($super) : ?>
                            <td>
                                <div style="display:flex;gap:0.3rem;align-items:center;">
                                    <a href="/admin/master/references?edit=<?= e($r['id']) ?>" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                    <form method="post" action="/admin/master/references/<?= e($r['id']) ?>" style="display:inline;" data-confirm="Hapus referensi <?= e($r['option_group'] . ':' . $r['code']) ?>?">
                                        <?= csrf_field() ?>
                                        <?= method_field('DELETE') ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/master/references', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
