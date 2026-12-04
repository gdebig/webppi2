<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<?php if (empty($faipEnabled)) : ?>
    <div class="alert alert-warning">Integrasi kirim FAIP ke API PII saat ini dinonaktifkan di Pengaturan.</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Daftar Peserta untuk Integrasi FAIP PII</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/pii/participants', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>NPM</th><th>Nama</th><th>ID FAIP</th><th>Jenis Sertifikat</th><th>Status FAIR</th><th>Terakhir Dikirim</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $r) : ?>
                    <tr>
                        <td><?= e($r['npm'] ?? '—') ?></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['faip_id'] ?? '—') ?></td>
                        <td><?= e($r['faip_cert_type'] ?? 'IPP') ?></td>
                        <td><?= partial('components/status-badge', ['status' => $r['fair_status']]) ?></td>
                        <td><?= e(format_date_id($r['faip_sent_at'] ?? null, true)) ?></td>
                        <td>
                            <form method="post" action="/pii/participants/<?= e($r['id']) ?>/send-faip" data-confirm="Kirim data FAIP peserta ini ke server PII (HTTPS)?">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-sm btn-primary"<?= e((empty($faipEnabled) || empty($r['faip_id'])) ? ' disabled' : '') ?>>Kirim FAIP</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/pii/participants', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
