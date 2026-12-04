<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Nilai Akhir Mata Kuliah (Terkonfirmasi)</div>
    <div class="card-body">
        <?php if (empty($grades)) : ?>
            <div class="alert alert-info"><?= e(__('fair.not_graded_yet')) ?></div>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr><th>Periode</th><th>Kode</th><th>Mata Kuliah</th><th class="tabular-nums">SKS</th><th class="tabular-nums">Nilai Akhir</th><th>Huruf Mutu</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($grades as $g) : ?>
                        <tr>
                            <td><?= e($g['academic_year']) ?> <?= e(ucfirst((string) $g['semester'])) ?></td>
                            <td><?= e($g['course_code']) ?></td>
                            <td><?= e($g['course_name']) ?></td>
                            <td class="tabular-nums"><?= e($g['sks']) ?></td>
                            <td class="tabular-nums"><?= e(format_number_id((float) $g['final_value'])) ?></td>
                            <td><span class="badge text-bg-success"><?= e($g['letter']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
