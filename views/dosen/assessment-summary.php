<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span><?= e($student['name']) ?> · Peran Saya: <strong><?= e(ucfirst((string) $assignment['role'])) ?></strong></span>
        <div style="display:flex;gap:0.4rem;align-items:center;">
            <a href="/dosen/students/<?= e($student['id']) ?>/fair" class="btn btn-sm btn-outline-secondary">Baca FAIR (Per Form)</a>
            <?php echo partial('components/status-badge', ['status' => 'assess_' . ($assignment['submission_status'] ?? 'draft')]); ?>
        </div>
    </div>
    <div class="card-body">
        <?php if (!empty($summary['is_locked'])) : ?>
            <div class="alert alert-success">
                <?= e(__('scoring.locked_banner', ['date' => format_date_id((string) ($assignment['submitted_at'] ?? ''), true)])) ?>
            </div>
        <?php endif; ?>

        <div class="grid-3">
            <?php foreach ($summary['courses'] as $row) : ?>
                <?php $course = $row['course']; ?>
                <div class="card">
                    <div class="card-header">
                        <span><?= e($course['code']) ?> · <?= e($course['sks']) ?> SKS</span>
                        <span class="badge <?= e($row['complete'] ? 'text-bg-success' : 'text-bg-warning') ?>">
                            <?= e($row['scored_items']) ?>/<?= e($row['total_items']) ?> dipilih
                        </span>
                    </div>
                    <div class="card-body">
                        <p style="font-weight:600;margin:0 0 0.5rem;"><?= e($course['name']) ?></p>
                        <p style="margin:0 0 0.5rem;">
                            Rata-rata T: <strong><?= e($row['avg_t'] !== null ? format_number_id((float) $row['avg_t']) : __('scoring.not_assessed')) ?></strong>
                            <?php if ($row['letter'] !== null) : ?>
                                (<span class="badge text-bg-primary"><?= e($row['letter']) ?></span>)
                            <?php endif; ?>
                        </p>
                        <?php if (empty($row['is_pk'])) : ?>
                            <a href="/dosen/students/<?= e($student['id']) ?>/courses/<?= e($course['code']) ?>" class="btn btn-sm btn-primary">
                                <?= e(!empty($summary['is_locked']) ? 'Lihat Nilai' : 'Pilih Butir & Nilai MK') ?>
                            </a>
                        <?php else : ?>
                            <small style="color:#64748b;">Diisi dari modul Praktik Keinsinyuran.</small>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card" style="margin-top:0.5rem;">
            <div class="card-header">Simulasi Rekap Nilai 6 Mata Kuliah (Setara Huruf Mutu)</div>
            <div class="card-body table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Mata Kuliah</th>
                            <th class="tabular-nums">SKS</th>
                            <th class="tabular-nums">Butir Dipilih</th>
                            <th class="tabular-nums">Rata-rata T</th>
                            <th>Setara Huruf</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($summary['courses'] as $row) : ?>
                        <?php $course = $row['course']; ?>
                        <tr>
                            <td><strong><?= e($course['code']) ?></strong></td>
                            <td><?= e($course['name']) ?></td>
                            <td class="tabular-nums"><?= e($course['sks']) ?></td>
                            <td class="tabular-nums"><?= e(!empty($row['is_pk']) ? 'PK' : ($row['scored_items'] . '/' . $row['total_items'])) ?></td>
                            <td class="tabular-nums"><strong><?= e($row['avg_t'] !== null ? format_number_id((float) $row['avg_t']) : '—') ?></strong></td>
                            <td>
                                <?php if ($row['letter'] !== null) : ?>
                                    <span class="badge text-bg-primary"><?= e($row['letter']) ?></span>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($row['complete'] ? 'text-bg-success' : 'text-bg-warning') ?>">
                                    <?= e($row['complete'] ? 'Memenuhi' : 'Belum lengkap') ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!empty($summary['blocking_reasons'])) : ?>
            <div class="alert alert-warning">
                <strong>Belum dapat submit:</strong>
                <ul>
                    <?php foreach ($summary['blocking_reasons'] as $br) : ?>
                        <li><?= e($br) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (empty($summary['is_locked'])) : ?>
            <form method="post" action="/dosen/students/<?= e($student['id']) ?>/assessment/submit" data-confirm="Submit dan kunci seluruh penilaian mahasiswa ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-success"<?php echo empty($summary['can_submit']) ? ' disabled title="' . e('Lengkapi semua butir terlebih dahulu') . '"' : ''; ?>>
                    Submit &amp; Kunci Penilaian
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
