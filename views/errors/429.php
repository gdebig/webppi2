<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<p><?= e($message ?? __('app.too_many_requests')) ?></p>
<a href="/" class="btn btn-primary">Kembali</a>
<?php $view->endSection(); ?>
