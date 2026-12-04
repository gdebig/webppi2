<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$canEdit = !empty($canEditRubric);
$editing = is_array($editRule ?? null) ? $editRule : null;
$formAction = $editing !== null ? '/admin/master/rubrics/' . (int) $editing['id'] : '/admin/master/rubrics';
$curVersionId = is_array($currentVersion ?? null) ? (int) ($currentVersion['id'] ?? 0) : 0;
?>
<?php $view->startSection('content'); ?>
<?php if ($canEdit) : ?>
<div class="card">
    <div class="card-header">
        <span><?= e($editing !== null ? 'Ubah Aturan Rubrik #' . (int) $editing['id'] : 'Tambah Aturan Rubrik Bakuan PII (Super Admin)') ?></span>
        <?php if ($editing !== null) : ?>
            <a href="/admin/master/rubrics" class="btn btn-sm btn-outline-secondary">Batal Ubah</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>" class="grid-4">
            <?= csrf_field() ?>
            <?php if ($editing !== null) : ?>
                <?= method_field('PUT') ?>
            <?php else : ?>
                <div>
                    <label class="form-label" for="r-ver">Versi Rubrik</label>
                    <select id="r-ver" name="rubric_version_id" class="form-select">
                        <?php foreach ($versions as $v) : ?>
                            <option value="<?= e($v['id']) ?>"<?= e((int) $v['id'] === $curVersionId ? ' selected' : '') ?>>
                                <?= e($v['name']) ?><?= e((int) ($v['is_current'] ?? 0) === 1 ? ' (Aktif)' : '') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div>
                <label class="form-label" for="r-form">Kode Form *</label>
                <input id="r-form" name="form_code" class="form-control" placeholder="mis. 1.2, 3, 5.1" value="<?= e($editing['form_code'] ?? '') ?>" required>
            </div>
            <div>
                <label class="form-label" for="r-factor">Faktor *</label>
                <select id="r-factor" name="factor" class="form-select" required>
                    <?php foreach (['P', 'Q', 'R', 'T'] as $fac) : ?>
                        <option value="<?= e($fac) ?>"<?= e(($editing['factor'] ?? 'P') === $fac ? ' selected' : '') ?>><?= e($fac) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="r-field">Kolom Sumber *</label>
                <input id="r-field" name="source_field" class="form-control" placeholder="mis. degree_code, gpa" value="<?= e($editing['source_field'] ?? '') ?>" required>
            </div>
            <div>
                <label class="form-label" for="r-match">Nilai Cocok (opsional)</label>
                <input id="r-match" name="match_value" class="form-control" placeholder="mis. s1, nasional" value="<?= e($editing['match_value'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label" for="r-rmin">Rentang Min</label>
                <input id="r-rmin" name="range_min" type="number" step="0.01" class="form-control" value="<?= e($editing['range_min'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label" for="r-rmax">Rentang Maks</label>
                <input id="r-rmax" name="range_max" type="number" step="0.01" class="form-control" value="<?= e($editing['range_max'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label" for="r-score">Skor (1–64) *</label>
                <input id="r-score" name="score" type="number" min="1" max="64" class="form-control" value="<?= e($editing['score'] ?? '1') ?>" required>
            </div>
            <div>
                <label class="form-label" for="r-sort">Urutan</label>
                <input id="r-sort" name="sort_order" type="number" min="0" max="9999" class="form-control" value="<?= e($editing['sort_order'] ?? '0') ?>">
            </div>
            <div style="grid-column:span 2;">
                <label class="form-label" for="r-exp">Penjelasan *</label>
                <input id="r-exp" name="explanation" class="form-control" maxlength="300" value="<?= e($editing['explanation'] ?? '') ?>" required>
            </div>
            <div style="display:flex;gap:0.4rem;align-items:end;">
                <button type="submit" class="btn btn-primary"><?= e($editing !== null ? 'Simpan Perubahan' : '+ Tambah Aturan') ?></button>
                <?php if ($editing !== null) : ?>
                    <a href="/admin/master/rubrics" class="btn btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Rubrik Penilaian Bakuan PII</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/master/rubrics', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari form, kolom, nilai cocok, penjelasan...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Form</th>
                        <th>Faktor</th>
                        <th>Kolom</th>
                        <th>Cocok / Rentang</th>
                        <th class="tabular-nums">Skor</th>
                        <th>Penjelasan</th>
                        <?php if ($canEdit) : ?>
                            <th>Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paginator->items as $r) : ?>
                    <tr>
                        <td><?= e($r['form_code']) ?></td>
                        <td><strong><?= e($r['factor']) ?></strong></td>
                        <td><code><?= e($r['source_field']) ?></code></td>
                        <td><?= e($r['match_value'] ?? (($r['range_min'] ?? '') . ' – ' . ($r['range_max'] ?? ''))) ?></td>
                        <td class="tabular-nums"><strong><?= e($r['score']) ?></strong></td>
                        <td><?= e($r['explanation']) ?></td>
                        <?php if ($canEdit) : ?>
                            <td>
                                <div style="display:flex;gap:0.3rem;align-items:center;">
                                    <a href="/admin/master/rubrics?edit=<?= e($r['id']) ?>" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                    <form method="post" action="/admin/master/rubrics/<?= e($r['id']) ?>" style="display:inline;" data-confirm="Hapus aturan rubrik ini?">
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
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/master/rubrics', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
