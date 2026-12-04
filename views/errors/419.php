<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<p><?= e($message ?? __('app.session_expired')) ?></p>
<a href="/login" class="btn btn-primary">Muat Ulang &amp; Masuk</a>
<?php $view->endSection(); ?>
