<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$titleCol = (string) ($meta['title_col'] ?? 'id');
?>
<?php $view->startSection('content'); ?>
<?php if (empty($canEdit)) : ?>
    <div class="alert alert-info"><?= e(__('fair.locked_notice')) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <span><?= e($meta['label']) ?> (<?= e($paginator->total) ?> entri)</span>
        <?php if (!empty($canEdit)) : ?>
            <a href="/mahasiswa/fair/<?= e($formCode) ?>/create" class="btn btn-sm btn-primary">Tambah Entri</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/mahasiswa/fair/' . $formCode, 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>#</th><th>Ringkasan</th><th>Kompetensi</th><th>Bukti</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $row) : ?>
                    <tr>
                        <td><?= e($row['id']) ?></td>
                        <td>
                            <strong><?= e(mb_substr((string) ($row[$titleCol] ?? ''), 0, 120)) ?></strong>
                            <?php if (!empty($row['revision_notes'])) : ?>
                                <div class="alert alert-warning" style="margin-top:0.35rem;padding:0.35rem 0.5rem;">
                                    <strong>Catatan revisi:</strong>
                                    <div class="fair-rich-content"><?php /* SANITIZED: note */ ?><?= sanitized_html($row['revision_notes'][0]['note'] ?? '') ?></div>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php foreach ((array) ($row['competencies'] ?? []) as $c) : ?>
                                <span class="badge text-bg-secondary"><?= e($c['code']) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <?php foreach ((array) ($row['files'] ?? []) as $f) : ?>
                                <div><a href="/files/<?= e($f['public_id']) ?>" target="_blank" rel="noopener noreferrer"><?= e($f['original_name']) ?></a></div>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <?php if (!empty($canEdit)) : ?>
                                <a class="btn btn-sm btn-outline-primary" href="/mahasiswa/fair/<?= e($formCode) ?>/<?= e($row['id']) ?>/edit">Ubah</a>
                                <form method="post" action="/mahasiswa/fair/<?= e($formCode) ?>/<?= e($row['id']) ?>" style="display:inline;" data-confirm="Hapus entri ini?">
                                    <?= csrf_field() ?>
                                    <?= method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            <?php else : ?>
                                <span class="badge text-bg-secondary">Baca-saja</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/mahasiswa/fair/' . $formCode, 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
