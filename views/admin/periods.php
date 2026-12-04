<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Tambah Periode Akademik</div>
    <div class="card-body">
        <form method="post" action="/admin/periods" class="grid-4">
            <?= csrf_field() ?>
            <div><label class="form-label" for="f-yr">Tahun Ajaran *</label><input id="f-yr" name="academic_year" class="form-control" placeholder="2026/2027" required></div>
            <div><label class="form-label" for="f-sem">Semester *</label><select id="f-sem" name="semester" class="form-select"><option value="gasal">Gasal</option><option value="genap">Genap</option></select></div>
            <div><label class="form-label" for="f-start">Mulai *</label><input id="f-start" name="starts_on" type="date" class="form-control" required></div>
            <div><label class="form-label" for="f-end">Selesai *</label><input id="f-end" name="ends_on" type="date" class="form-control" required></div>
            <div><button type="submit" class="btn btn-primary">Tambah Periode</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">Daftar Periode Akademik</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/periods', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Tahun Ajaran</th><th>Semester</th><th>Rentang Tanggal</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $p) : ?>
                    <tr>
                        <td><?= e($p['academic_year']) ?></td>
                        <td><?= e(ucfirst((string) $p['semester'])) ?></td>
                        <td><?= e(format_date_id((string) $p['starts_on'])) ?> – <?= e(format_date_id((string) $p['ends_on'])) ?></td>
                        <td>
                            <?php if ((int) $p['is_active'] === 1) : ?>
                                <span class="badge text-bg-success">Aktif</span>
                            <?php elseif ((int) $p['is_closed'] === 1) : ?>
                                <?= partial('components/status-badge', ['status' => 'closed']) ?>
                            <?php else : ?>
                                <?= partial('components/status-badge', ['status' => 'draft']) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int) $p['is_active'] === 0 && (int) $p['is_closed'] === 0) : ?>
                                <form method="post" action="/admin/periods/<?= e($p['id']) ?>/activate" style="display:inline;" data-confirm="Aktifkan periode ini? Periode aktif sebelumnya akan dinonaktifkan.">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-primary">Aktifkan</button>
                                </form>
                            <?php endif; ?>
                            <?php if ((int) $p['is_closed'] === 0) : ?>
                                <form method="post" action="/admin/periods/<?= e($p['id']) ?>/close" style="display:inline;" data-confirm="Tutup periode ini menjadi baca-saja?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Tutup</button>
                                </form>
                            <?php elseif (($activeRole ?? '') === 'superadmin') : ?>
                                <form method="post" action="/admin/periods/<?= e($p['id']) ?>/reopen" style="display:inline-flex;gap:0.35rem;">
                                    <?= csrf_field() ?>
                                    <input name="reason" class="form-control" placeholder="Alasan buka kembali..." required minlength="5" style="width:190px;">
                                    <button type="submit" class="btn btn-sm btn-warning">Buka Kembali</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/periods', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
