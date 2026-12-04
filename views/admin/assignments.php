<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Penugasan Dosen Pembimbing &amp; Penilai (Massal)</div>
    <div class="card-body">
        <?php if (empty($period)) : ?>
            <div class="alert alert-warning">Aktifkan periode akademik terlebih dahulu sebelum menugaskan dosen.</div>
        <?php else : ?>
            <form method="post" action="/admin/assignments">
                <?= csrf_field() ?>
                <input type="hidden" name="academic_period_id" value="<?= e($period['id']) ?>">
                <div class="grid-3" style="margin-bottom:0.85rem;">
                    <div>
                        <label class="form-label" for="as-pemb">Dosen Pembimbing</label>
                        <select id="as-pemb" name="pembimbing_id" class="form-select">
                            <option value="">-- Tidak diubah --</option>
                            <?php foreach ($lecturers as $l) : ?>
                                <option value="<?= e($l['id']) ?>"><?= e($l['name']) ?> (<?= e($l['nip'] ?? '-') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="as-pen">Dosen Penilai</label>
                        <select id="as-pen" name="penilai_id" class="form-select">
                            <option value="">-- Tidak diubah --</option>
                            <?php foreach ($lecturers as $l) : ?>
                                <option value="<?= e($l['id']) ?>"><?= e($l['name']) ?> (<?= e($l['nip'] ?? '-') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex;align-items:end;gap:0.5rem;">
                        <label><input type="checkbox" name="confirm_replace" value="1"> Konfirmasi ganti bila sudah ada nilai</label>
                        <button type="submit" class="btn btn-primary">Terapkan</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th><input type="checkbox" data-select-all="1" aria-label="Pilih semua"></th><th>NPM</th><th>Nama</th><th>Angkatan</th><th>Pembimbing Saat Ini</th><th>Penilai Saat Ini</th></tr></thead>
                        <tbody>
                        <?php foreach ($paginator->items as $r) : ?>
                            <tr>
                                <td><input type="checkbox" name="student_ids[]" value="<?= e($r['id']) ?>"></td>
                                <td><?= e($r['npm'] ?? '—') ?></td>
                                <td><?= e($r['name']) ?></td>
                                <td><?= e($r['cohort_year']) ?></td>
                                <td><?= e($r['pembimbing_name'] ?? '—') ?></td>
                                <td><?= e($r['penilai_name'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/assignments', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
