<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="grid-3">
    <div class="card">
        <div class="card-header">Status FAIR</div>
        <div class="card-body">
            <?php echo partial('components/status-badge', ['status' => $student['fair_status'] ?? 'draft']); ?>
            <?php if (!empty($student['submitted_at'])) : ?>
                <p style="margin-top:0.5rem;font-size:0.85rem;">Diajukan: <?= e(format_date_id((string) $student['submitted_at'], true)) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Dosen Pembimbing &amp; Penilai</div>
        <div class="card-body">
            <?php if (empty($assignments)) : ?>
                <p>Belum ditugaskan oleh Admin.</p>
            <?php else : ?>
                <?php foreach ($assignments as $as) : ?>
                    <p style="margin:0 0 0.35rem;"><strong><?= e(ucfirst((string) $as['role'])) ?>:</strong> <?= e($as['dosen_name']) ?></p>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Periode Aktif</div>
        <div class="card-body">
            <?php if (!empty($period)) : ?>
                <p>TA <?= e($period['academic_year']) ?> <?= e(ucfirst((string) $period['semester'])) ?></p>
                <p style="font-size:0.85rem;color:#475569;">Tenggat: <?= e(format_date_id((string) $period['ends_on'])) ?></p>
            <?php else : ?>
                <p><?= e(__('app.no_active_period')) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($revisionNotes)) : ?>
<div class="card">
    <div class="card-header">Catatan Revisi Pembimbing Terbaru</div>
    <div class="card-body">
        <?php foreach ($revisionNotes as $rn) : ?>
            <div class="alert alert-warning">
                <strong><?= e($rn['dosen_name']) ?></strong> (<?= e(format_date_id((string) $rn['created_at'], true)) ?>):
                <div class="fair-rich-content" style="margin-top:0.25rem;"><?php /* SANITIZED: note */ ?><?= sanitized_html($rn['note']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Kelengkapan Form FAIR</div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead><tr><th>Form</th><th class="tabular-nums">Jumlah Entri</th><th class="tabular-nums">Jumlah Bukti</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($completeness as $code => $info) : ?>
                <tr>
                    <td><?= e($info['label']) ?></td>
                    <td class="tabular-nums"><?= e($info['entries']) ?></td>
                    <td class="tabular-nums"><?= e($info['files']) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="/mahasiswa/fair/<?= e($code) ?>">Buka</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
