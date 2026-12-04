<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Filter &amp; Ekspor Mahasiswa</span>
        <div style="display:flex;flex-wrap:wrap;gap:0.4rem;">
            <a href="/admin/students/create" class="btn btn-sm btn-primary">+ Tambah Mahasiswa</a>
            <a href="/admin/students?<?= e(http_build_query(array_merge($query->filters, ['search' => $query->search, 'export' => 'xlsx']))) ?>" class="btn btn-sm btn-outline-primary">Ekspor XLSX</a>
            <a href="/admin/students?<?= e(http_build_query(array_merge($query->filters, ['search' => $query->search, 'export' => 'pdf']))) ?>" class="btn btn-sm btn-outline-secondary">Ekspor PDF</a>
        </div>
    </div>
    <div class="card-body">
        <form method="get" action="/admin/students" class="grid-4" style="margin-bottom:0.85rem;">
            <div>
                <label class="form-label" for="fl-cohort">Angkatan</label>
                <select id="fl-cohort" name="cohort_year" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($cohorts as $c) : ?>
                        <option value="<?= e($c) ?>"<?= e(($query->filters['cohort_year'] ?? '') === (string) $c ? ' selected' : '') ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="fl-track">Jalur</label>
                <select id="fl-track" name="track" class="form-select">
                    <option value="">Semua</option>
                    <option value="rpl"<?= e(($query->filters['track'] ?? '') === 'rpl' ? ' selected' : '') ?>>RPL</option>
                    <option value="reguler"<?= e(($query->filters['track'] ?? '') === 'reguler' ? ' selected' : '') ?>>Reguler</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="fl-fair">Status FAIR</label>
                <select id="fl-fair" name="fair_status" class="form-select">
                    <option value="">Semua</option>
                    <option value="draft"<?= e(($query->filters['fair_status'] ?? '') === 'draft' ? ' selected' : '') ?>>Draf</option>
                    <option value="submitted"<?= e(($query->filters['fair_status'] ?? '') === 'submitted' ? ' selected' : '') ?>>Diajukan</option>
                    <option value="revision"<?= e(($query->filters['fair_status'] ?? '') === 'revision' ? ' selected' : '') ?>>Perlu revisi</option>
                </select>
            </div>
            <div>
                <label class="form-label" for="fl-search">Cari Nama / NPM</label>
                <div style="display:flex;gap:0.35rem;">
                    <input id="fl-search" name="search" value="<?= e($query->search) ?>" class="form-control">
                    <button type="submit" class="btn btn-primary">Filter</button>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>NPM</th><th>Nama</th><th>Angkatan</th><th>Jalur</th><th>FAIR</th><th>Pembimbing</th><th>Penilai</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $r) : ?>
                    <tr>
                        <td><?= e($r['npm'] ?? '—') ?></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['cohort_year']) ?></td>
                        <td><?= e(strtoupper((string) $r['track'])) ?></td>
                        <td><?= partial('components/status-badge', ['status' => $r['fair_status']]) ?></td>
                        <td><?= e($r['pembimbing_name'] ?? '—') ?></td>
                        <td><?= e($r['penilai_name'] ?? '—') ?></td>
                        <td>
                            <div style="display:flex;flex-wrap:wrap;gap:0.3rem;align-items:center;">
                                <a href="/admin/recap/<?= e($r['id']) ?>" class="btn btn-sm btn-outline-primary">Rekap</a>
                                <a href="/admin/students/<?= e($r['id']) ?>/edit" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                <form method="post" action="/admin/students/<?= e($r['id']) ?>" style="display:inline;" data-confirm="Hapus data mahasiswa <?= e($r['name']) ?>?">
                                    <?= csrf_field() ?>
                                    <?= method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                            <form method="post" action="/admin/impersonate/<?= e($r['user_id']) ?>" style="display:inline-flex;gap:0.25rem;margin-top:0.3rem;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="as_role" value="mahasiswa">
                                <input name="reason" class="form-control" placeholder="Alasan impersonate..." required minlength="5" style="width:150px;padding:0.2rem 0.4rem;">
                                <button type="submit" class="btn btn-sm btn-warning">Masuk sebagai</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/students', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
