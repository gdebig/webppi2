<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Laporan Kalibrasi Dosen</span>
        <a href="/admin/reports/calibration?period_id=<?= e($selectedPeriodId) ?>&amp;export=xlsx" class="btn btn-sm btn-outline-primary">Ekspor XLSX</a>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead><tr><th>Dosen</th><th>MK</th><th class="tabular-nums">Butir Dinilai</th><th class="tabular-nums">Rata-rata T</th><th class="tabular-nums">Rata-rata Usulan</th><th class="tabular-nums">Deviasi ≥ 2</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                    <td><?= e($r['dosen_name']) ?></td>
                    <td><?= e($r['course_code'] . ' — ' . $r['course_name']) ?></td>
                    <td class="tabular-nums"><?= e($r['scored_items']) ?></td>
                    <td class="tabular-nums"><?= e(format_number_id((float) $r['avg_t'])) ?></td>
                    <td class="tabular-nums"><?= e(format_number_id((float) $r['avg_suggested_t'])) ?></td>
                    <td class="tabular-nums"><?= e($r['deviation_count']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
