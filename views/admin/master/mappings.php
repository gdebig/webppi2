<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$super = !empty($isSuperAdmin);
$editing = is_array($editMapping ?? null) ? $editMapping : null;
$editPatterns = '';
$editExtraRole = '';
if ($editing !== null) {
    $patArr = is_string($editing['competency_patterns'] ?? null) ? json_decode($editing['competency_patterns'], true) : null;
    if (is_array($patArr)) {
        $editPatterns = implode(', ', array_map('strval', $patArr));
    }
    $extArr = is_string($editing['extra_condition'] ?? null) ? json_decode($editing['extra_condition'], true) : null;
    if (is_array($extArr) && is_string($extArr['role_code'] ?? null)) {
        $editExtraRole = $extArr['role_code'];
    }
}
$formAction = $editing !== null ? '/admin/master/mappings/' . (int) $editing['id'] : '/admin/master/mappings';
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span><?= e($editing !== null ? 'Ubah Aturan Pemetaan Mata Kuliah #' . (int) $editing['id'] : 'Tambah Aturan Pemetaan Mata Kuliah') ?></span>
        <?php if ($editing !== null) : ?>
            <a href="/admin/master/mappings" class="btn btn-sm btn-outline-secondary">Batal Ubah</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>" class="grid-4">
            <?= csrf_field() ?>
            <?php if ($editing !== null) : ?>
                <?= method_field('PUT') ?>
            <?php endif; ?>
            <div>
                <label class="form-label" for="m-course">Mata Kuliah *</label>
                <select id="m-course" name="course_id" class="form-select" required>
                    <?php foreach ($courses as $c) : ?>
                        <option value="<?= e($c['id']) ?>"<?= e($editing !== null && (int) $editing['course_id'] === (int) $c['id'] ? ' selected' : '') ?>>
                            <?= e($c['code'] . ' — ' . $c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="m-form">Kode Form (mis. 1.3, 5.3) *</label>
                <input id="m-form" name="form_code" class="form-control" value="<?= e($editing['form_code'] ?? '') ?>" required>
            </div>
            <div>
                <label class="form-label" for="m-pat">Pola Kompetensi (pisah koma, mis. W.1.2%)</label>
                <input id="m-pat" name="competency_patterns" class="form-control" value="<?= e($editPatterns) ?>">
            </div>
            <div>
                <label class="form-label" for="m-extra">Syarat Peran V.3</label>
                <select id="m-extra" name="extra_role" class="form-select">
                    <option value="">Tidak ada</option>
                    <option value="pemateri"<?= e($editExtraRole === 'pemateri' ? ' selected' : '') ?>>Pemateri</option>
                    <option value="peserta"<?= e($editExtraRole === 'peserta' ? ' selected' : '') ?>>Peserta</option>
                </select>
            </div>
            <div>
                <label>
                    <input type="checkbox" name="all_entries" value="1"<?= e($editing !== null && (int) ($editing['all_entries'] ?? 0) === 1 ? ' checked' : '') ?>>
                    Semua entri tanpa filter kompetensi
                </label>
            </div>
            <div>
                <label>
                    <input type="checkbox" name="is_active" value="1"<?= e($editing === null || (int) ($editing['is_active'] ?? 1) === 1 ? ' checked' : '') ?>>
                    Aktif
                </label>
            </div>
            <div style="display:flex;gap:0.4rem;align-items:end;">
                <button type="submit" class="btn btn-primary"><?= e($editing !== null ? 'Simpan Perubahan' : '+ Tambah Pemetaan') ?></button>
                <?php if ($editing !== null) : ?>
                    <a href="/admin/master/mappings" class="btn btn-outline-secondary">Batal</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">Daftar Pemetaan Mata Kuliah (Satu Aturan Bersama Pembimbing &amp; Penilai)</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/master/mappings', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari kode MK, nama MK, atau form...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>MK</th><th>Form</th><th>Pola Kompetensi</th><th>Semua Entri</th><th>Syarat Tambahan</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $m) : ?>
                    <tr>
                        <td><strong><?= e($m['course_code']) ?></strong></td>
                        <td><?= e($m['form_code']) ?></td>
                        <td><?= e($m['competency_patterns'] ?? '—') ?></td>
                        <td><?= e((int) $m['all_entries'] === 1 ? 'Ya' : 'Tidak') ?></td>
                        <td><?= e($m['extra_condition'] ?? '—') ?></td>
                        <td>
                            <span class="badge <?= e((int) ($m['is_active'] ?? 1) === 1 ? 'text-bg-success' : 'text-bg-secondary') ?>">
                                <?= e((int) ($m['is_active'] ?? 1) === 1 ? 'Aktif' : 'Nonaktif') ?>
                            </span>
                        </td>
                        <td>
                            <div style="display:flex;gap:0.3rem;align-items:center;">
                                <?php if ($super) : ?>
                                    <a href="/admin/master/mappings?edit=<?= e($m['id']) ?>" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                <?php endif; ?>
                                <form method="post" action="/admin/master/mappings/<?= e($m['id']) ?>" style="display:inline;" data-confirm="Hapus pemetaan ini?">
                                    <?= csrf_field() ?>
                                    <?= method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/master/mappings', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
