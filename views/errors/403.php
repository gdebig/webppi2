<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
$code = (int) ($status ?? 500);
?>
<?php $view->startSection('content'); ?>
<p style="font-size:1.05rem;margin:0.75rem 0;"><?= e($message ?? __('app.server_error')) ?></p>
<p style="font-size:0.85rem;color:#64748b;">Kode status HTTP: <?= e($code) ?></p>
<a href="/" class="btn btn-primary">Kembali ke Beranda</a>
<?php $view->endSection(); ?>
