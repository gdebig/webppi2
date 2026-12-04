<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Seleksi Calon Peserta</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/candidates', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>No. Pendaftaran</th><th>Nama</th><th>Email</th><th>Jalur</th><th>Keputusan Seleksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $c) : ?>
                    <tr>
                        <td><?= e($c['registration_number'] ?? '—') ?></td>
                        <td><?= e($c['name']) ?></td>
                        <td><?= e($c['email']) ?></td>
                        <td><?= e(strtoupper((string) $c['track'])) ?></td>
                        <td>
                            <form method="post" action="/admin/candidates/<?= e($c['id']) ?>/decide" style="display:inline-flex;gap:0.35rem;">
                                <?= csrf_field() ?>
                                <select name="decision" class="form-select" style="width:auto;">
                                    <option value="accepted">Diterima</option>
                                    <option value="moved_reguler">Pindah ke Reguler</option>
                                    <option value="rejected">Ditolak</option>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary">Proses</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/candidates', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
