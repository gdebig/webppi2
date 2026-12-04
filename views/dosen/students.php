<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Daftar Mahasiswa yang Ditugaskan</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/dosen/students', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari nama atau NPM...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr><th>Nama</th><th>NPM</th><th>Angkatan</th><th>Jalur</th><th>Peran Saya</th><th>Status FAIR</th><th>Status Penilaian</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                <?php foreach ($paginator->items as $row) : ?>
                    <tr>
                        <td><?= e($row['name']) ?></td>
                        <td><?= e($row['npm'] ?? '—') ?></td>
                        <td><?= e($row['cohort_year']) ?></td>
                        <td><?= e(strtoupper((string) $row['track'])) ?></td>
                        <td><?= e(ucfirst((string) ($row['my_role'] ?? '—'))) ?></td>
                        <td><?= partial('components/status-badge', ['status' => $row['fair_status']]) ?></td>
                        <td><?php echo partial('components/status-badge', ['status' => 'assess_' . ($row['my_assessment_status'] ?? 'draft')]); ?></td>
                        <td>
                            <a href="/dosen/students/<?= e($row['id']) ?>/fair" class="btn btn-sm btn-outline-secondary">Baca FAIR</a>
                            <a href="/dosen/students/<?= e($row['id']) ?>/assessment" class="btn btn-sm btn-primary">Nilai</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/dosen/students', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
