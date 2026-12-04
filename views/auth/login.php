<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
$old = is_array($oldInput ?? null) ? $oldInput : [];
?>
<?php $view->startSection('content'); ?>
<form method="post" action="/login">
    <?= csrf_field() ?>
    <div style="margin-bottom:0.75rem;">
        <label for="field-identifier" class="form-label">Username atau Email *</label>
        <input id="field-identifier" name="identifier" type="text" class="form-control" value="<?= e($old['identifier'] ?? '') ?>" required aria-required="true" autocomplete="username">
    </div>
    <div style="margin-bottom:0.75rem;">
        <label for="field-password" class="form-label">Password *</label>
        <input id="field-password" name="password" type="password" class="form-control" required aria-required="true" autocomplete="current-password">
    </div>
    <?= partial('components/captcha-field') ?>
    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">Masuk</button>
</form>

<?php if (!empty($ssoEnabled)) : ?>
    <div style="margin-top:0.75rem;">
        <a href="/sso/login" class="btn btn-outline-primary" style="width:100%;justify-content:center;">Masuk dengan SSO UI</a>
    </div>
<?php endif; ?>

<div style="display:flex;justify-content:space-between;margin-top:1rem;font-size:0.88rem;">
    <a href="/forgot-password">Lupa Password?</a>
    <a href="/register">Registrasi Calon Peserta</a>
</div>
<?php $view->endSection(); ?>
