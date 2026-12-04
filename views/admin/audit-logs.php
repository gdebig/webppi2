<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Audit Log Sistem (Append-Only)</span>
        <span class="badge text-bg-secondary"><?= e($paginator->total) ?> catatan</span>
    </div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/audit-logs', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari aksi, objek, pelaku, pengguna, IP...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Aksi</th><th>Pelaku (Actor)</th><th>Pengguna</th><th>Objek</th><th>IP</th></tr></thead>
                <tbody>
                <?php if (empty($paginator->items)) : ?>
                    <tr><td colspan="6"><?= e($query->search !== '' ? __('app.no_results', ['query' => $query->search]) : __('app.no_data')) ?></td></tr>
                <?php else : ?>
                    <?php foreach ($paginator->items as $log) : ?>
                        <tr>
                            <td><?= e(format_date_id((string) $log['created_at'], true)) ?></td>
                            <td><code><?= e($log['action']) ?></code></td>
                            <td><?= e($log['actor_name'] ?? $log['actor_label'] ?? '—') ?></td>
                            <td><?= e($log['user_name'] ?? '—') ?></td>
                            <td><?= e($log['subject_type']) ?> #<?= e($log['subject_id'] ?? '—') ?></td>
                            <td><?= e($log['ip']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/audit-logs', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
