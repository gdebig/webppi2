<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">Pengaturan Sistem</div>
    <div class="card-body">
        <form method="post" action="/admin/settings">
            <?= csrf_field() ?>
            <?php foreach ($settings as $s) : ?>
                <?php
                $field = 'setting_' . str_replace('.', '_', (string) $s['setting_key']);
                $val = $s['value'];
                $displayVal = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (is_bool($val) ? ($val ? '1' : '0') : (string) $val);
                ?>
                <div style="padding:0.75rem 0;border-bottom:1px solid #e2e8f0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <label for="f-<?= e($field) ?>" class="form-label" style="margin:0;">
                            [<?= e($s['setting_group']) ?>] <?= e($s['label']) ?>
                        </label>
                        <?php if ((int) ($s['is_pending_decision'] ?? 0) === 1) : ?>
                            <span class="badge text-bg-warning">Menunggu keputusan prodi</span>
                        <?php endif; ?>
                    </div>
                    <small style="color:#475569;display:block;margin-bottom:0.35rem;"><?= e($s['description'] ?? '') ?></small>
                    <?php if (is_bool($val)) : ?>
                        <select id="f-<?= e($field) ?>" name="<?= e($field) ?>" class="form-select" style="max-width:200px;">
                            <option value="1"<?= e($val ? ' selected' : '') ?>>Aktif (Ya)</option>
                            <option value="0"<?= e(!$val ? ' selected' : '') ?>>Nonaktif (Tidak)</option>
                        </select>
                    <?php else : ?>
                        <input id="f-<?= e($field) ?>" name="<?= e($field) ?>" class="form-control" value="<?= e($displayVal) ?>" style="max-width:460px;">
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary" style="margin-top:1rem;">Simpan Pengaturan</button>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
