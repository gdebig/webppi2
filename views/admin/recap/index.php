<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Daftar Rekap &amp; Konfirmasi Nilai</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/recap', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>NPM</th><th>Nama</th><th>FAIR</th><th>Pembimbing</th><th>Penilai</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $r) : ?>
                    <tr>
                        <td><?= e($r['npm'] ?? '—') ?></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= partial('components/status-badge', ['status' => $r['fair_status']]) ?></td>
                        <td><?= e($r['pembimbing_name'] ?? '—') ?> <?php echo $r['pembimbing_status'] ? partial('components/status-badge', ['status' => 'assess_' . $r['pembimbing_status']]) : ''; ?></td>
                        <td><?= e($r['penilai_name'] ?? '—') ?> <?php echo $r['penilai_status'] ? partial('components/status-badge', ['status' => 'assess_' . $r['penilai_status']]) : ''; ?></td>
                        <td>
                            <a href="/admin/recap/<?= e($r['id']) ?>" class="btn btn-sm btn-primary">Rekap &amp; Konfirmasi</a>
                            <a href="/admin/reports/students/<?= e($r['id']) ?>" class="btn btn-sm btn-outline-secondary">Cetak PDF</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/recap', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
