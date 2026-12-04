<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Tambah Jendela Registrasi</div>
    <div class="card-body">
        <form method="post" action="/admin/registration-windows">
            <?= csrf_field() ?>
            <div class="grid-3">
                <div>
                    <label class="form-label" for="w-period">Periode *</label>
                    <select id="w-period" name="academic_period_id" class="form-select" required>
                        <?php foreach ($periods as $p) : ?>
                            <option value="<?= e($p['id']) ?>"><?= e($p['academic_year']) ?> <?= e(ucfirst((string) $p['semester'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div><label class="form-label" for="w-track">Jalur *</label><select id="w-track" name="track" class="form-select"><option value="rpl">RPL</option><option value="reguler">Reguler</option></select></div>
                <div><label class="form-label" for="w-quota">Kuota (opsional)</label><input id="w-quota" name="quota" type="number" class="form-control"></div>
                <div><label class="form-label" for="w-open">Waktu Buka *</label><input id="w-open" name="opens_at" type="datetime-local" class="form-control" required></div>
                <div><label class="form-label" for="w-close">Waktu Tutup *</label><input id="w-close" name="closes_at" type="datetime-local" class="form-control" required></div>
            </div>
            <div style="margin-top:0.85rem;">
                <label class="form-label" for="w-msg">Pesan untuk Pendaftar</label>
                <textarea id="w-msg" name="message" class="form-control" rows="3" data-rich-editor="1" data-max-chars="1000" placeholder="Tulis informasi atau pengumuman untuk calon pendaftar..."></textarea>
                <small data-counter-for="w-msg"></small>
            </div>
            <div style="margin-top:0.85rem;"><button type="submit" class="btn btn-primary">Simpan Jendela</button></div>
        </form>
    </div>
</div>
<div class="card">
    <div class="card-header">Daftar Jendela Registrasi</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/registration-windows', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Periode</th><th>Jalur</th><th>Buka</th><th>Tutup</th><th class="tabular-nums">Kuota</th><th>Pesan</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $w) : ?>
                    <tr>
                        <td><?= e($w['academic_year']) ?> <?= e(ucfirst((string) $w['semester'])) ?></td>
                        <td><?= e(strtoupper((string) $w['track'])) ?></td>
                        <td><?= e(format_date_id((string) $w['opens_at'], true)) ?></td>
                        <td><?= e(format_date_id((string) $w['closes_at'], true)) ?></td>
                        <td class="tabular-nums"><?= e($w['quota'] ?? 'Tak terbatas') ?></td>
                        <td class="fair-rich-content">
                            <?php if (!empty($w['message'])) : ?>
                                <?php /* SANITIZED: message */ ?><?= sanitized_html($w['message']) ?>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/registration-windows', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
