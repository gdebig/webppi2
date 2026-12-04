<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
/** @var \Core\Support\Paginator $paginator */
$view->extend('layouts/app');
$privileged = ['superadmin', 'admin', 'admin_pii'];
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Tambah Pengguna Baru</div>
    <div class="card-body">
        <form method="post" action="/admin/users" class="grid-3">
            <?= csrf_field() ?>
            <div><label class="form-label" for="u-name">Nama *</label><input id="u-name" name="name" class="form-control" required></div>
            <div><label class="form-label" for="u-user">Username *</label><input id="u-user" name="username" class="form-control" required></div>
            <div><label class="form-label" for="u-email">Email *</label><input id="u-email" name="email" type="email" class="form-control" required></div>
            <div><label class="form-label" for="u-pass">Password (min 10) *</label><input id="u-pass" name="password" type="password" class="form-control" minlength="10" required></div>
            <div><label class="form-label" for="u-nip">NIP</label><input id="u-nip" name="nip" class="form-control"></div>
            <div><label class="form-label" for="u-status">Status</label><select id="u-status" name="status" class="form-select"><option value="active">Aktif</option><option value="inactive">Nonaktif</option></select></div>
            <div style="grid-column:1 / -1;">
                <span class="form-label">Peran *</span>
                <?php foreach ($allRoles as $r) : ?>
                    <?php if (empty($isSuperAdmin) && in_array((string) $r['slug'], $privileged, true)) : continue; endif; ?>
                    <label style="margin-right:1rem;"><input type="checkbox" name="roles[]" value="<?= e($r['slug']) ?>"> <?= e($r['name']) ?></label>
                <?php endforeach; ?>
            </div>
            <div><button type="submit" class="btn btn-primary">Tambah Pengguna</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">Daftar Pengguna &amp; Peran</div>
    <div class="card-body">
        <?= partial('components/data-table-controls', ['actionUrl' => '/admin/users', 'query' => $query, 'paginator' => $paginator]) ?>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Nama</th><th>Username / Email</th><th>Status</th><th>Peran &amp; Kelola</th></tr></thead>
                <tbody>
                <?php foreach ($paginator->items as $u) : ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['username']) ?><br><small><?= e($u['email']) ?></small></td>
                        <td><?= partial('components/status-badge', ['status' => $u['status']]) ?></td>
                        <td>
                            <form method="post" action="/admin/users/<?= e($u['id']) ?>/roles" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                                <?= csrf_field() ?>
                                <?= method_field('PUT') ?>
                                <?php foreach ($allRoles as $r) : ?>
                                    <?php if (empty($isSuperAdmin) && in_array((string) $r['slug'], $privileged, true)) : continue; endif; ?>
                                    <label><input type="checkbox" name="roles[]" value="<?= e($r['slug']) ?>"<?= e(in_array((string) $r['slug'], (array) $u['roles'], true) ? ' checked' : '') ?>> <?= e($r['slug']) ?></label>
                                <?php endforeach; ?>
                                <select name="status" class="form-select" style="width:auto;">
                                    <?php foreach (['active', 'inactive', 'pending', 'rejected'] as $st) : ?>
                                        <option value="<?= e($st) ?>"<?= e($u['status'] === $st ? ' selected' : '') ?>><?= e($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary">Simpan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= partial('components/data-table-pagination', ['actionUrl' => '/admin/users', 'query' => $query, 'paginator' => $paginator]) ?>
    </div>
</div>
<?php $view->endSection(); ?>
