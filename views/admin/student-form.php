<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$isEdit = is_array($student ?? null);
$val = static function (string $key, mixed $default = '') use ($student, $oldInput): mixed {
    if (is_array($oldInput ?? null) && array_key_exists($key, $oldInput)) {
        return $oldInput[$key];
    }

    return is_array($student) && array_key_exists($key, $student) ? $student[$key] : $default;
};
$action = $isEdit ? '/admin/students/' . (int) $student['id'] : '/admin/students';
$defaultPeriodId = $val('admitted_period_id', is_array($activePeriod ?? null) ? ($activePeriod['id'] ?? '') : '');
$currentStatus = (string) $val('status', is_array($student) ? ($student['user_status'] ?? 'active') : 'active');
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
                    <label for="field-name" class="form-label">Nama Lengkap *</label>
                    <input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required aria-required="true">
                </div>
                <div>
                    <label for="field-npm" class="form-label">NPM *</label>
                    <input id="field-npm" name="npm" class="form-control" value="<?= e($val('npm')) ?>" required aria-required="true">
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
                    <label for="field-registration_number" class="form-label">Nomor Pendaftaran</label>
                    <input id="field-registration_number" name="registration_number" class="form-control" value="<?= e($val('registration_number')) ?>">
                </div>
                <div>
                    <label for="field-phone" class="form-label">Nomor HP / Telepon</label>
                    <input id="field-phone" name="phone" class="form-control" value="<?= e($val('phone')) ?>">
                </div>
                <div>
                    <label for="field-cohort_year" class="form-label">Angkatan / Tahun Masuk *</label>
                    <input id="field-cohort_year" name="cohort_year" type="number" min="2000" max="2040" class="form-control" value="<?= e($val('cohort_year', date('Y'))) ?>" required aria-required="true">
                </div>
                <div>
                    <label for="field-track" class="form-label">Jalur *</label>
                    <select id="field-track" name="track" class="form-select" required>
                        <option value="rpl"<?= e((string) $val('track', 'rpl') === 'rpl' ? ' selected' : '') ?>>RPL</option>
                        <option value="reguler"<?= e((string) $val('track') === 'reguler' ? ' selected' : '') ?>>Reguler</option>
                    </select>
                </div>
                <div>
                    <label for="field-admitted_period_id" class="form-label">Periode Diterima</label>
                    <select id="field-admitted_period_id" name="admitted_period_id" class="form-select">
                        <option value="">-- Pilih Periode --</option>
                        <?php foreach ($periods as $p) : ?>
                            <option value="<?= e($p['id']) ?>"<?= e((string) $defaultPeriodId === (string) $p['id'] ? ' selected' : '') ?>>
                                <?= e($p['academic_year'] . ' ' . ucfirst((string) $p['semester'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="field-faip_id" class="form-label">ID FAIP PII (opsional)</label>
                    <input id="field-faip_id" name="faip_id" class="form-control" value="<?= e($val('faip_id')) ?>">
                </div>
                <div>
                    <label for="field-faip_cert_type" class="form-label">Jenis Sertifikat FAIP</label>
                    <select id="field-faip_cert_type" name="faip_cert_type" class="form-select">
                        <?php foreach (['IPP', 'IPM', 'IPU'] as $ct) : ?>
                            <option value="<?= e($ct) ?>"<?= e((string) $val('faip_cert_type', 'IPP') === $ct ? ' selected' : '') ?>><?= e($ct) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="field-status" class="form-label">Status Akun *</label>
                    <select id="field-status" name="status" class="form-select" required>
                        <option value="active"<?= e($currentStatus === 'active' ? ' selected' : '') ?>>Aktif</option>
                        <option value="inactive"<?= e($currentStatus === 'inactive' ? ' selected' : '') ?>>Nonaktif</option>
                        <option value="pending"<?= e($currentStatus === 'pending' ? ' selected' : '') ?>>Menunggu Konfirmasi</option>
                        <?php if ($isEdit) : ?>
                            <option value="rejected"<?= e($currentStatus === 'rejected' ? ' selected' : '') ?>>Ditolak</option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div style="margin-top:1rem;display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="/admin/students" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
