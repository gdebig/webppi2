<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="alert alert-info"><?= e(__('fair.self_score_disclaimer')) ?></div>
<div class="card">
    <div class="card-header">
        <span>Rekapitulasi Skor Mandiri (T = P × Q × R sekali per entri)</span>
        <span class="badge text-bg-primary"><?= e($recap['estimation']) ?></span>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead>
                <tr><th>Unit Kompetensi</th><th class="tabular-nums">Skor Mandiri</th><th class="tabular-nums">Min IPP</th><th class="tabular-nums">Min IPM</th><th class="tabular-nums">Min IPU</th></tr>
            </thead>
            <tbody>
            <?php foreach (['W1' => 'Wajib 1 (W1)', 'W2' => 'Wajib 2 (W2)', 'W3' => 'Wajib 3 (W3)', 'W4' => 'Wajib 4 (W4)', 'P' => 'Pilihan (P)'] as $uk => $label) : ?>
                <tr>
                    <td><?= e($label) ?></td>
                    <td class="tabular-nums"><strong><?= e($recap['units'][$uk] ?? 0) ?></strong></td>
                    <td class="tabular-nums"><?= e($recap['thresholds']['IPP'][$uk]) ?></td>
                    <td class="tabular-nums"><?= e($recap['thresholds']['IPM'][$uk]) ?></td>
                    <td class="tabular-nums"><?= e($recap['thresholds']['IPU'][$uk]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th>Jumlah Total</th>
                    <th class="tabular-nums"><?= e($recap['total']) ?></th>
                    <th class="tabular-nums"><?= e($recap['thresholds']['IPP']['total']) ?></th>
                    <th class="tabular-nums"><?= e($recap['thresholds']['IPM']['total']) ?></th>
                    <th class="tabular-nums"><?= e($recap['thresholds']['IPU']['total']) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php $view->endSection(); ?>
