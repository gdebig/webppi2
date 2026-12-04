<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">VII Pernyataan &amp; Pengajuan FAIR</div>
    <div class="card-body">
        <?php if (!empty($student['submitted_at']) && ($student['fair_status'] ?? '') === 'submitted') : ?>
            <div class="alert alert-success">
                FAIR telah diajukan pada <?= e(format_date_id((string) $student['submitted_at'], true)) ?> dan saat ini terkunci.
            </div>
        <?php else : ?>
            <p>Dengan ini saya menyatakan bahwa seluruh data dan bukti portofolio FAIR yang saya isikan adalah benar dan dapat dipertanggungjawabkan secara profesional dan etis sesuai Kode Etik Insinyur Indonesia.</p>
            <form method="post" action="/mahasiswa/fair/7" data-confirm="Setelah diajukan, FAIR tidak bisa diubah kecuali dikembalikan Pembimbing. Lanjutkan?">
                <?= csrf_field() ?>
                <div style="margin:0.85rem 0;">
                    <label><input type="checkbox" name="agreed" value="1" required> Saya menyetujui pernyataan di atas dan siap mengajukan FAIR untuk dinilai.</label>
                </div>
                <button type="submit" class="btn btn-primary"<?= e(empty($canEdit) ? ' disabled' : '') ?>>
                    Ajukan FAIR
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php $view->endSection(); ?>
