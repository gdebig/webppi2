<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$super = !empty($isSuperAdmin);
?>
<?php $view->startSection('content'); ?>
<?php if ($super) : ?>
<div class="card">
    <div class="card-header">Tambah Mata Kuliah (Super Admin)</div>
    <div class="card-body">
        <form method="post" action="/admin/master/courses" class="grid-4">
            <?= csrf_field() ?>
            <div>
                <label class="form-label" for="c-code">Kode MK *</label>
                <input id="c-code" name="code" class="form-control" placeholder="mis. PROF" maxlength="16" required>
            </div>
            <div>
                <label class="form-label" for="c-name">Nama Mata Kuliah *</label>
                <input id="c-name" name="name" class="form-control" maxlength="150" required>
            </div>
            <div>
                <label class="form-label" for="c-sks">SKS *</label>
                <input id="c-sks" name="sks" type="number" min="1" max="24" value="2" class="form-control" required>
            </div>
            <div>
                <label class="form-label" for="c-min">Min Butir *</label>
                <input id="c-min" name="min_items" type="number" min="0" max="50" value="1" class="form-control" required>
            </div>
            <div>
                <label class="form-label" for="c-sort">Urutan</label>
                <input id="c-sort" name="sort_order" type="number" min="0" max="255" value="0" class="form-control">
            </div>
            <div style="display:flex;align-items:end;">
                <button type="submit" class="btn btn-primary">+ Tambah Mata Kuliah</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Master Mata Kuliah &amp; Syarat Minimum</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/master/courses', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari kode atau nama mata kuliah...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Mata Kuliah</th>
                        <th>SKS</th>
                        <th>Min Butir</th>
                        <th>Urutan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paginator->items as $c) : ?>
                    <tr>
                        <td colspan="5">
                            <form method="post" action="/admin/master/courses/<?= e($c['id']) ?>" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                                <?= csrf_field() ?>
                                <?= method_field('PUT') ?>
                                <?php if ($super) : ?>
                                    <input name="code" class="form-control" value="<?= e($c['code']) ?>" required maxlength="16" style="width:105px;font-weight:600;" aria-label="Kode MK">
                                <?php else : ?>
                                    <strong style="min-width:75px;display:inline-block;"><?= e($c['code']) ?></strong>
                                <?php endif; ?>
                                <input name="name" class="form-control" value="<?= e($c['name']) ?>" required style="flex:1;min-width:200px;" aria-label="Nama Mata Kuliah">
                                <input name="sks" type="number" class="form-control" value="<?= e($c['sks']) ?>" min="1" max="24" style="width:72px;" aria-label="SKS">
                                <input name="min_items" type="number" class="form-control" value="<?= e($c['min_items']) ?>" min="0" max="50" style="width:72px;" aria-label="Min Butir">
                                <?php if ($super) : ?>
                                    <input name="sort_order" type="number" class="form-control" value="<?= e($c['sort_order'] ?? 0) ?>" min="0" max="255" style="width:72px;" aria-label="Urutan">
                                <?php else : ?>
                                    <span style="min-width:45px;display:inline-block;text-align:right;"><?= e($c['sort_order'] ?? 0) ?></span>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                            </form>
                        </td>
                        <td>
                            <?php if ($super) : ?>
                                <form method="post" action="/admin/master/courses/<?= e($c['id']) ?>" style="display:inline;" data-confirm="Hapus mata kuliah <?= e($c['code'] . ' — ' . $c['name']) ?>?">
                                    <?= csrf_field() ?>
                                    <?= method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/master/courses', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
