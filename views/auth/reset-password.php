<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<form method="post" action="/reset-password">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
    <div style="margin-bottom:0.65rem;">
        <label for="field-password" class="form-label">Password Baru (min 10 karakter) *</label>
        <input id="field-password" name="password" type="password" class="form-control" required minlength="10">
    </div>
    <div style="margin-bottom:0.75rem;">
        <label for="field-password_confirmation" class="form-label">Konfirmasi Password Baru *</label>
        <input id="field-password_confirmation" name="password_confirmation" type="password" class="form-control" required minlength="10">
    </div>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">Simpan Password Baru</button>
</form>
<?php $view->endSection(); ?>
