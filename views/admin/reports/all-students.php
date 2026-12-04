<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$qs = http_build_query($filters);
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Laporan Nilai Akhir Semua Mahasiswa (6 Mata Kuliah)</span>
        <div style="display:flex;gap:0.4rem;">
            <a href="/admin/reports/all-students?<?= e($qs) ?>&amp;export=xlsx" class="btn btn-sm btn-outline-primary">Ekspor XLSX</a>
            <a href="/admin/reports/all-students?<?= e($qs) ?>&amp;export=pdf" class="btn btn-sm btn-outline-secondary">Ekspor PDF</a>
        </div>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>NPM</th><th>Nama</th><th>Angkatan</th><th>Jalur</th>
                    <?php foreach ($courseCodes as $cc) : ?><th class="tabular-nums"><?= e($cc) ?></th><?php endforeach; ?>
                    <th class="tabular-nums">Total SKS</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r) : ?>
                <tr>
                    <td><?= e($r['npm'] ?? '—') ?></td>
                    <td><a href="/admin/reports/students/<?= e($r['student_id']) ?>"><?= e($r['name']) ?></a></td>
                    <td><?= e($r['cohort_year']) ?></td>
                    <td><?= e(strtoupper((string) $r['track'])) ?></td>
                    <?php foreach ($courseCodes as $cc) : ?>
                        <?php $g = $r['grades'][$cc] ?? null; ?>
                        <td class="tabular-nums"><?= e($g !== null ? format_number_id((float) $g['final_value']) . ' (' . $g['letter'] . ')' : '—') ?></td>
                    <?php endforeach; ?>
                    <td class="tabular-nums"><strong><?= e($r['total_sks']) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
