<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card" style="max-width:520px;">
    <div class="card-header">Ubah Password</div>
    <div class="card-body">
        <form method="post" action="/account/password">
            <?= csrf_field() ?>
            <div style="margin-bottom:0.75rem;">
                <label for="field-current_password" class="form-label">Password Saat Ini *</label>
                <input id="field-current_password" name="current_password" type="password" class="form-control" required>
            </div>
            <div style="margin-bottom:0.75rem;">
                <label for="field-password" class="form-label">Password Baru (min 10 karakter) *</label>
                <input id="field-password" name="password" type="password" class="form-control" required minlength="10">
            </div>
            <div style="margin-bottom:0.75rem;">
                <label for="field-password_confirmation" class="form-label">Konfirmasi Password Baru *</label>
                <input id="field-password_confirmation" name="password_confirmation" type="password" class="form-control" required minlength="10">
            </div>
            <button type="submit" class="btn btn-primary">Simpan Password</button>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
