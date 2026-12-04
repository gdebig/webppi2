<?php

declare(strict_types=1);

$messages = is_array($flashMessages ?? null) ? $flashMessages : [];
$errors = is_array($validationErrors ?? null) ? $validationErrors : [];
?>
<?php foreach ($messages as $type => $msg) : ?>
    <div class="alert alert-<?= e($type) ?>" role="alert"><?= e($msg) ?></div>
<?php endforeach; ?>

<?php if ($errors !== []) : ?>
    <div class="alert alert-danger" role="alert">
        <strong>Terdapat kesalahan pada isian:</strong>
        <ul style="margin: 0.4rem 0 0 1.2rem;">
            <?php foreach ($errors as $field => $fieldErrors) : ?>
                <?php foreach ((array) $fieldErrors as $err) : ?>
                    <li><a href="#field-<?= e($field) ?>"><?= e($field) ?>: <?= e($err) ?></a></li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
