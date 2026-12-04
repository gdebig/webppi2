<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Daftar Lampiran Bukti FAIR</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/mahasiswa/fair/lampiran', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Nama Berkas</th><th>Sumber Form</th><th>Tipe</th><th class="tabular-nums">Ukuran (KB)</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $f) : ?>
                    <tr>
                        <td><?= e($f['original_name']) ?></td>
                        <td><?= e($f['entry_type']) ?> #<?= e($f['entry_id']) ?></td>
                        <td><?= e($f['mime']) ?></td>
                        <td class="tabular-nums"><?= e(format_number_id(((int) $f['size']) / 1024, 1)) ?></td>
                        <td>
                            <a href="/files/<?= e($f['public_id']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">Lihat</a>
                            <a href="/files/<?= e($f['public_id']) ?>/download" class="btn btn-sm btn-outline-secondary">Unduh</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/mahasiswa/fair/lampiran', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
