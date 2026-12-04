<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$super = !empty($isSuperAdmin);
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Filter Periode Skala Huruf Mutu</span>
        <span class="badge text-bg-warning">Menunggu keputusan prodi (PRD 9.2)</span>
    </div>
    <div class="card-body">
        <form method="get" action="/admin/master/grade-scales" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:end;">
            <div>
                <label class="form-label" for="gs-period">Periode Akademik</label>
                <select id="gs-period" name="period_id" class="form-select">
                    <option value=""<?= e($selectedPeriodId === null ? ' selected' : '') ?>>Default (Semua Periode)</option>
                    <?php foreach ((array) ($periods ?? []) as $p) : ?>
                        <option value="<?= e($p['id']) ?>"<?= e($selectedPeriodId !== null && (int) $selectedPeriodId === (int) $p['id'] ? ' selected' : '') ?>>
                            <?= e($p['academic_year'] . ' ' . ucfirst((string) $p['semester'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-outline-primary">Tampilkan</button>
        </form>
    </div>
</div>

<?php if ($super) : ?>
<div class="card">
    <div class="card-header">Tambah Baris Huruf Mutu (Super Admin)</div>
    <div class="card-body">
        <form method="post" action="/admin/master/grade-scales/item" class="grid-4">
            <?= csrf_field() ?>
            <input type="hidden" name="period_id" value="<?= e($selectedPeriodId ?? '') ?>">
            <div>
                <label class="form-label" for="gs-letter">Huruf Mutu *</label>
                <input id="gs-letter" name="letter" class="form-control" placeholder="mis. A, A-, B+" maxlength="5" required>
            </div>
            <div>
                <label class="form-label" for="gs-bound">Batas Atas (≤ 64) *</label>
                <input id="gs-bound" name="upper_bound" type="number" step="0.01" min="0" max="64" class="form-control" required>
            </div>
            <div>
                <label class="form-label" for="gs-sort">Urutan</label>
                <input id="gs-sort" name="sort_order" type="number" min="0" max="255" value="0" class="form-control">
            </div>
            <div style="display:flex;align-items:end;">
                <button type="submit" class="btn btn-primary">+ Tambah Huruf Mutu</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Skala Huruf Mutu (Skala 1–64)</div>
    <div class="card-body">
        <?php if ($super) : ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Huruf Mutu</th>
                            <th>Batas Atas (≤)</th>
                            <th>Urutan</th>
                            <th>Simpan</th>
                            <th>Hapus</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($scales)) : ?>
                        <tr><td colspan="5">Belum ada skala huruf mutu khusus untuk periode ini. Tambahkan baris baru di atas.</td></tr>
                    <?php else : ?>
                        <?php foreach ($scales as $s) : ?>
                            <tr>
                                <td colspan="4">
                                    <form method="post" action="/admin/master/grade-scales/<?= e($s['id']) ?>" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                                        <?= csrf_field() ?>
                                        <?= method_field('PUT') ?>
                                        <input type="hidden" name="period_id" value="<?= e($selectedPeriodId ?? '') ?>">
                                        <input name="letter" class="form-control" value="<?= e($s['letter']) ?>" maxlength="5" required style="width:110px;" aria-label="Huruf Mutu">
                                        <input name="upper_bound" type="number" step="0.01" min="0" max="64" class="form-control" value="<?= e($s['upper_bound']) ?>" required style="width:140px;" aria-label="Batas Atas">
                                        <input name="sort_order" type="number" min="0" max="255" class="form-control" value="<?= e($s['sort_order'] ?? 0) ?>" style="width:90px;" aria-label="Urutan">
                                        <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="post" action="/admin/master/grade-scales/<?= e($s['id']) ?>" style="display:inline;" data-confirm="Hapus huruf mutu <?= e($s['letter']) ?>?">
                                        <?= csrf_field() ?>
                                        <?= method_field('DELETE') ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <form method="post" action="/admin/master/grade-scales">
                <?= csrf_field() ?>
                <input type="hidden" name="period_id" value="<?= e($selectedPeriodId ?? '') ?>">
                <table class="table">
                    <thead><tr><th>Huruf Mutu</th><th>Batas Atas (≤)</th></tr></thead>
                    <tbody>
                    <?php foreach ($scales as $s) : ?>
                        <tr>
                            <td><input name="letter[]" class="form-control" value="<?= e($s['letter']) ?>" required style="width:120px;"></td>
                            <td><input name="upper_bound[]" type="number" step="0.01" class="form-control" value="<?= e($s['upper_bound']) ?>" required style="width:160px;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-primary" style="margin-top:0.75rem;">Simpan Skala Huruf Mutu</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
