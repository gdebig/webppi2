<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<form method="post" action="/forgot-password">
    <?= csrf_field() ?>
    <div style="margin-bottom:0.75rem;">
        <label for="field-email" class="form-label">Email Terdaftar *</label>
        <input id="field-email" name="email" type="email" class="form-control" required aria-required="true">
    </div>
    <?= partial('components/captcha-field') ?>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">Kirim Tautan Reset</button>
</form>
<p style="margin-top:0.85rem;font-size:0.88rem;"><a href="/login">Kembali ke Masuk</a></p>
<?php $view->endSection(); ?>
