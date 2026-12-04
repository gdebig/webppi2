<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(($title ?? 'Masuk') . ' — FAIR2 Web PPI FT UI') ?></title>
    <?= vite('resources/scss/app.scss') ?>
</head>
<body>
<div class="guest-wrapper">
    <main class="guest-card">
        <div style="margin-bottom: 1rem;">
            <strong style="color: #1A3E72; font-size: 1.15rem;">FAIR2 — Program Profesi Insinyur FT UI</strong>
            <h1 style="font-size: 1.25rem; margin: 0.35rem 0 0;"><?= e($title ?? '') ?></h1>
        </div>
        <?= partial('components/flash') ?>
        <?php echo $view->yieldSection('content'); ?>
    </main>
</div>
<?= vite('resources/js/app.js') ?>
<?php echo $view->yieldSection('scripts'); ?>
</body>
</html>
