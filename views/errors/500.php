<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<p><?= e($message ?? __('app.server_error')) ?></p>
<a href="/" class="btn btn-primary">Kembali ke Beranda</a>
<?php $view->endSection(); ?>
