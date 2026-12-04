<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="grid-3">
    <div class="card"><div class="card-header">Sebagai Pembimbing</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($pembimbingCount) ?></strong> mahasiswa</div></div>
    <div class="card"><div class="card-header">Sebagai Penilai</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($penilaiCount) ?></strong> mahasiswa</div></div>
    <div class="card"><div class="card-header">Belum Disubmit</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e(count($pendingSubmit)) ?></strong> penugasan</div></div>
</div>

<div class="card">
    <div class="card-header">Daftar Mahasiswa Belum Disubmit</div>
    <div class="card-body table-responsive">
        <?php if (empty($pendingSubmit)) : ?>
            <p>Semua penugasan penilaian sudah disubmit.</p>
        <?php else : ?>
            <table class="table">
                <thead><tr><th>Nama Mahasiswa</th><th>NPM</th><th>Peran Saya</th><th>Status FAIR</th><th>Status Penilaian</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($pendingSubmit as $item) : ?>
                    <tr>
                        <td><?= e($item['student_name']) ?></td>
                        <td><?= e($item['npm'] ?? '—') ?></td>
                        <td><?= e(ucfirst((string) $item['role'])) ?></td>
                        <td><?= partial('components/status-badge', ['status' => $item['fair_status']]) ?></td>
                        <td><?php echo partial('components/status-badge', ['status' => 'assess_' . ($item['submission_status'] ?? 'draft')]); ?></td>
                        <td>
                            <a href="/dosen/students/<?= e($item['student_id']) ?>/fair" class="btn btn-sm btn-outline-secondary">FAIR</a>
                            <a href="/dosen/students/<?= e($item['student_id']) ?>/assessment" class="btn btn-sm btn-primary">Nilai</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
