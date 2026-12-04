<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$p = is_array($profile ?? null) ? $profile : [];
?>
<?php $view->startSection('content'); ?>
<?php if (empty($canEdit)) : ?>
    <div class="alert alert-info"><?= e(__('fair.locked_notice')) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">I.1 Data Pribadi</div>
    <div class="card-body">
        <form method="post" action="/mahasiswa/fair/1.1">
            <?= csrf_field() ?>
            <div class="grid-2">
                <div><label for="field-birth_place" class="form-label">Tempat Lahir</label><input id="field-birth_place" name="birth_place" class="form-control" value="<?= e($p['birth_place'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
                <div><label for="field-birth_date" class="form-label">Tanggal Lahir</label><input id="field-birth_date" name="birth_date" type="date" class="form-control" value="<?= e($p['birth_date'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
                <div><label for="field-nik" class="form-label">NIK</label><input id="field-nik" name="nik" class="form-control" value="<?= e($p['nik'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
                <div><label for="field-phone" class="form-label">Nomor Telepon</label><input id="field-phone" name="phone" class="form-control" value="<?= e($p['phone'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
                <div><label for="field-work_institution" class="form-label">Instansi / Perusahaan</label><input id="field-work_institution" name="work_institution" class="form-control" value="<?= e($p['work_institution'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
                <div><label for="field-work_position" class="form-label">Jabatan</label><input id="field-work_position" name="work_position" class="form-control" value="<?= e($p['work_position'] ?? '') ?>"<?= e(empty($canEdit) ? ' disabled' : '') ?>></div>
            </div>
            <div style="margin-top:0.75rem;">
                <label for="field-address" class="form-label">Alamat Domisili</label>
                <?php if (!empty($canEdit)) : ?>
                    <textarea id="field-address" name="address" class="form-control" rows="3" data-rich-editor="1" data-max-chars="500"><?= e($p['address'] ?? '') ?></textarea>
                    <small data-counter-for="field-address"></small>
                <?php else : ?>
                    <div class="card card-body fair-rich-content"><?php /* SANITIZED: address */ ?><?= sanitized_html($p['address'] ?? '') ?></div>
                <?php endif; ?>
            </div>
            <div style="margin-top:0.75rem;">
                <label for="field-bio_html" class="form-label">Biografi Singkat</label>
                <?php if (!empty($canEdit)) : ?>
                    <textarea id="field-bio_html" name="bio_html" class="form-control" rows="4" data-rich-editor="1" data-max-chars="5000"><?= e($p['bio_html'] ?? '') ?></textarea>
                    <small data-counter-for="field-bio_html"></small>
                <?php else : ?>
                    <div class="card card-body fair-rich-content"><?php /* SANITIZED: bio_html */ ?><?= sanitized_html($p['bio_html'] ?? '') ?></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($canEdit)) : ?>
                <div style="margin-top:1rem;"><button type="submit" class="btn btn-primary">Simpan</button></div>
            <?php endif; ?>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
