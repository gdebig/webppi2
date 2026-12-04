<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Laporan Progres Penilaian Per Dosen</span>
        <a href="/admin/reports/progress?period_id=<?= e($selectedPeriodId) ?>&amp;export=xlsx" class="btn btn-sm btn-outline-primary">Ekspor XLSX</a>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead><tr><th>Dosen</th><th>NIP</th><th class="tabular-nums">Ditugaskan</th><th class="tabular-nums">FAIR Draf</th><th class="tabular-nums">FAIR Diajukan</th><th class="tabular-nums">Dinilai</th><th class="tabular-nums">Submit</th><th class="tabular-nums">Dikonfirmasi</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                    <td><?= e($r['dosen_name']) ?></td>
                    <td><?= e($r['nip'] ?? '—') ?></td>
                    <td class="tabular-nums"><?= e($r['total_assigned']) ?></td>
                    <td class="tabular-nums"><?= e($r['fair_draft']) ?></td>
                    <td class="tabular-nums"><?= e($r['fair_submitted']) ?></td>
                    <td class="tabular-nums"><?= e($r['assess_draft']) ?></td>
                    <td class="tabular-nums"><?= e($r['assess_submitted']) ?></td>
                    <td class="tabular-nums"><?= e($r['confirmed_count']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
