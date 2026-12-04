<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Daftar Dosen Pembimbing &amp; Penilai</span>
        <a href="/admin/lecturers/create" class="btn btn-sm btn-primary">+ Tambah Dosen</a>
    </div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/lecturers', 'query' => $query, 'paginator' => $paginator, 'placeholder' => 'Cari nama, NIP, email...']) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Nama</th><th>NIP</th><th>Email</th><th>Unit</th><th class="tabular-nums">Pembimbing</th><th class="tabular-nums">Penilai</th><th class="tabular-nums">Submit</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $d) : ?>
                    <tr>
                        <td><?= e($d['name']) ?></td>
                        <td><?= e($d['nip'] ?? '—') ?></td>
                        <td><?= e($d['email']) ?></td>
                        <td><?= e($d['unit'] ?? '—') ?></td>
                        <td class="tabular-nums"><?= e($d['pembimbing_count']) ?></td>
                        <td class="tabular-nums"><?= e($d['penilai_count']) ?></td>
                        <td class="tabular-nums"><?= e($d['submitted_count']) ?>/<?= e($d['total_assignments']) ?></td>
                        <td>
                            <div style="display:flex;flex-wrap:wrap;gap:0.3rem;align-items:center;">
                                <a href="/admin/lecturers/<?= e($d['id']) ?>/edit" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                <form method="post" action="/admin/lecturers/<?= e($d['id']) ?>" style="display:inline;" data-confirm="Hapus data dosen <?= e($d['name']) ?>?">
                                    <?= csrf_field() ?>
                                    <?= method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                            <form method="post" action="/admin/impersonate/<?= e($d['id']) ?>" style="display:inline-flex;gap:0.25rem;margin-top:0.3rem;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="as_role" value="dosen">
                                <input name="reason" class="form-control" placeholder="Alasan..." required minlength="5" style="width:140px;padding:0.2rem 0.4rem;">
                                <button type="submit" class="btn btn-sm btn-warning">Masuk sebagai</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/lecturers', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
