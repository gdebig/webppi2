<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
$old = is_array($oldInput ?? null) ? $oldInput : [];
?>
<?php $view->startSection('content'); ?>
<?php if (empty($openWindow)) : ?>
    <div class="alert alert-warning">
        <?php if (!empty($nextWindow)) : ?>
            <?= e(__('auth.registration_closed', ['next' => format_date_id((string) $nextWindow['opens_at'], true)])) ?>
        <?php else : ?>
            <?= e(__('auth.registration_closed_none')) ?>
        <?php endif; ?>
    </div>
    <a href="/login" class="btn btn-outline-secondary">Kembali ke Halaman Masuk</a>
<?php else : ?>
    <div class="alert alert-info">
        Periode Registrasi Aktif: TA <?= e($openWindow['academic_year']) ?> <?= e(ucfirst((string) $openWindow['semester'])) ?>
        (tutup <?= e(format_date_id((string) $openWindow['closes_at'], true)) ?>).
    </div>
    <form method="post" action="/register">
        <?= csrf_field() ?>
        <div style="margin-bottom:0.6rem;">
            <label for="field-name" class="form-label">Nama Lengkap *</label>
            <input id="field-name" name="name" type="text" class="form-control" value="<?= e($old['name'] ?? '') ?>" required aria-required="true">
        </div>
        <div style="margin-bottom:0.6rem;">
            <label for="field-email" class="form-label">Email *</label>
            <input id="field-email" name="email" type="email" class="form-control" value="<?= e($old['email'] ?? '') ?>" required aria-required="true">
        </div>
        <div style="margin-bottom:0.6rem;">
            <label for="field-username" class="form-label">Username *</label>
            <input id="field-username" name="username" type="text" class="form-control" value="<?= e($old['username'] ?? '') ?>" required aria-required="true">
        </div>
        <div style="margin-bottom:0.6rem;">
            <label for="field-registration_number" class="form-label">Nomor Pendaftaran *</label>
            <input id="field-registration_number" name="registration_number" type="text" class="form-control" value="<?= e($old['registration_number'] ?? '') ?>" required aria-required="true">
        </div>
        <div style="margin-bottom:0.6rem;">
            <label for="field-track" class="form-label">Jalur *</label>
            <select id="field-track" name="track" class="form-select" required>
                <option value="rpl"<?= e(($old['track'] ?? 'rpl') === 'rpl' ? ' selected' : '') ?>>RPL</option>
                <option value="reguler"<?= e(($old['track'] ?? '') === 'reguler' ? ' selected' : '') ?>>Reguler</option>
            </select>
        </div>
        <div style="margin-bottom:0.6rem;">
            <label for="field-password" class="form-label">Password (min 10 karakter) *</label>
            <input id="field-password" name="password" type="password" class="form-control" required aria-required="true" minlength="10">
        </div>
        <div style="margin-bottom:0.75rem;">
            <label for="field-password_confirmation" class="form-label">Konfirmasi Password *</label>
            <input id="field-password_confirmation" name="password_confirmation" type="password" class="form-control" required aria-required="true" minlength="10">
        </div>
        <?= partial('components/captcha-field') ?>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">Daftar</button>
    </form>
    <p style="margin-top:0.85rem;font-size:0.88rem;"><a href="/login">Sudah punya akun? Masuk</a></p>
<?php endif; ?>
<?php $view->endSection(); ?>
