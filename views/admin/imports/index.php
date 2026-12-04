<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Langkah 1 &amp; 2: Unduh Template &amp; Unggah Berkas Import</span>
        <a href="/admin/imports/template" class="btn btn-sm btn-outline-primary">Unduh Template XLSX</a>
    </div>
    <div class="card-body">
        <form method="post" action="/admin/imports/preview" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:end;">
            <?= csrf_field() ?>
            <div style="flex:1;min-width:240px;">
                <label for="f-import" class="form-label">Berkas XLSX / CSV (maks 5 MB) *</label>
                <input id="f-import" name="import_file" type="file" class="form-control" accept=".xlsx,.csv" required>
            </div>
            <button type="submit" class="btn btn-primary">Unggah &amp; Pratinjau</button>
        </form>
    </div>
</div>
<div class="card">
    <div class="card-header">Riwayat Import Mahasiswa</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/imports', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Berkas</th><th>Pengimpor</th><th class="tabular-nums">Total</th><th class="tabular-nums">Sukses</th><th class="tabular-nums">Galat</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $imp) : ?>
                    <tr>
                        <td><?= e(format_date_id((string) $imp['created_at'], true)) ?></td>
                        <td><?= e($imp['original_name']) ?></td>
                        <td><?= e($imp['importer_name']) ?></td>
                        <td class="tabular-nums"><?= e($imp['total_rows']) ?></td>
                        <td class="tabular-nums"><?= e($imp['succeeded_rows']) ?></td>
                        <td class="tabular-nums"><?= e($imp['failed_rows']) ?></td>
                        <td><?= partial('components/status-badge', ['status' => $imp['status']]) ?></td>
                        <td>
                            <a href="/admin/imports/<?= e($imp['id']) ?>" class="btn btn-sm btn-outline-primary">Detail</a>
                            <?php if (!empty($imp['error_report_path'])) : ?>
                                <a href="/admin/imports/<?= e($imp['id']) ?>/errors" class="btn btn-sm btn-outline-secondary">Unduh Galat</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/imports', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
