<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Laporan Nilai Akhir — <?= e($student['name']) ?> (<?= e($student['npm'] ?? '—') ?>)</span>
        <a href="/admin/reports/students/<?= e($student['id']) ?>?export=pdf" class="btn btn-sm btn-primary">Cetak PDF (Kaprodi)</a>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead><tr><th>Kode</th><th>Mata Kuliah</th><th class="tabular-nums">SKS</th><th class="tabular-nums">Nilai Akhir</th><th>Huruf</th><th>Sumber</th></tr></thead>
            <tbody>
            <?php foreach ($grades as $g) : ?>
                <tr>
                    <td><?= e($g['course_code']) ?></td>
                    <td><?= e($g['course_name']) ?></td>
                    <td class="tabular-nums"><?= e($g['sks']) ?></td>
                    <td class="tabular-nums"><strong><?= e(format_number_id((float) $g['final_value'])) ?></strong></td>
                    <td><span class="badge text-bg-success"><?= e($g['letter']) ?></span></td>
                    <td><?= e($g['source']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
