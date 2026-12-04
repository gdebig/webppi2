<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$isEdit = is_array($lecturer ?? null);
$val = static function (string $key, mixed $default = '') use ($lecturer, $oldInput): mixed {
    if (is_array($oldInput ?? null) && array_key_exists($key, $oldInput)) {
        return $oldInput[$key];
    }

    return is_array($lecturer) && array_key_exists($key, $lecturer) ? $lecturer[$key] : $default;
};
$action = $isEdit ? '/admin/lecturers/' . (int) $lecturer['id'] : '/admin/lecturers';
$currentStatus = (string) $val('status', 'active');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header"><?= e($title) ?></div>
    <div class="card-body">
        <form method="post" action="<?= e($action) ?>">
            <?= csrf_field() ?>
            <?php if ($isEdit) : ?>
                <?= method_field('PUT') ?>
            <?php endif; ?>

            <div class="grid-2">
                <div>
                    <label for="field-name" class="form-label">Nama Lengkap &amp; Gelar *</label>
                    <input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required aria-required="true">
                </div>
                <div>
                    <label for="field-nip" class="form-label">NIP</label>
                    <input id="field-nip" name="nip" class="form-control" value="<?= e($val('nip')) ?>">
                </div>
                <div>
                    <label for="field-username" class="form-label">Username *</label>
                    <input id="field-username" name="username" class="form-control" value="<?= e($val('username')) ?>" required aria-required="true">
                </div>
                <div>
                    <label for="field-email" class="form-label">Email *</label>
                    <input id="field-email" name="email" type="email" class="form-control" value="<?= e($val('email')) ?>" required aria-required="true">
                </div>
                <div>
                    <label for="field-password" class="form-label">Password <?= e($isEdit ? '(kosongkan jika tidak diubah)' : '(min 10 karakter) *') ?></label>
                    <input id="field-password" name="password" type="password" class="form-control" minlength="10"<?= e($isEdit ? '' : ' required') ?>>
                </div>
                <div>
                    <label for="field-phone" class="form-label">Nomor Telepon</label>
                    <input id="field-phone" name="phone" class="form-control" value="<?= e($val('phone')) ?>">
                </div>
                <div>
                    <label for="field-unit" class="form-label">Departemen / Unit</label>
                    <input id="field-unit" name="unit" class="form-control" value="<?= e($val('unit')) ?>" placeholder="mis. Teknik Sipil / Teknik Mesin">
                </div>
                <div>
                    <label for="field-status" class="form-label">Status Akun *</label>
                    <select id="field-status" name="status" class="form-select" required>
                        <option value="active"<?= e($currentStatus === 'active' ? ' selected' : '') ?>>Aktif</option>
                        <option value="inactive"<?= e($currentStatus === 'inactive' ? ' selected' : '') ?>>Nonaktif</option>
                    </select>
                </div>
            </div>

            <div style="margin-top:1rem;display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="/admin/lecturers" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
