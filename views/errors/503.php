<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/guest');
?>
<?php $view->startSection('content'); ?>
<p><?= e($message ?? 'Layanan sedang dalam pemeliharaan. Silakan coba beberapa saat lagi.') ?></p>
<?php $view->endSection(); ?>
