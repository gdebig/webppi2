<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$hasValid = (count($newRows) + count($updateRows)) > 0;
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Pratinjau Import: <?= e($import['original_name']) ?> (<?= partial('components/status-badge', ['status' => $import['status']]) ?>)</span>
        <?php if ($import['status'] === 'preview') : ?>
            <form method="post" action="/admin/imports/<?= e($import['id']) ?>/commit" data-confirm="Proses import mahasiswa ini ke antrean?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-success"<?= e(!$hasValid ? ' disabled' : '') ?>>Proses Import</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="grid-3">
            <div class="alert alert-success">Baru: <strong><?= e(count($newRows)) ?></strong> baris</div>
            <div class="alert alert-info">Diperbarui: <strong><?= e(count($updateRows)) ?></strong> baris</div>
            <div class="alert alert-danger">Galat: <strong><?= e(count($errorRows)) ?></strong> baris</div>
        </div>
        <?php if (!empty($errorRows)) : ?>
            <h3>Daftar Baris Galat</h3>
            <table class="table">
                <thead><tr><th>Baris</th><th>Nama</th><th>Email</th><th>NPM</th><th>Alasan Galat</th></tr></thead>
                <tbody>
                <?php foreach ($errorRows as $er) : ?>
                    <tr class="table-danger">
                        <td><?= e($er['line_number']) ?></td>
                        <td><?= e($er['payload']['nama_lengkap'] ?? '') ?></td>
                        <td><?= e($er['payload']['email'] ?? '') ?></td>
                        <td><?= e($er['payload']['npm'] ?? '') ?></td>
                        <td><?= e(implode('; ', (array) $er['errors'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
