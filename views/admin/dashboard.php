<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="grid-4">
    <div class="card"><div class="card-header">Mahasiswa Aktif</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($stats['students']) ?></strong></div></div>
    <div class="card"><div class="card-header">Calon Menunggu Seleksi</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($stats['candidates']) ?></strong></div></div>
    <div class="card"><div class="card-header">FAIR Diajukan</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($stats['fair_submitted']) ?></strong></div></div>
    <div class="card"><div class="card-header">Nilai Dikonfirmasi</div><div class="card-body"><strong style="font-size:1.5rem;"><?= e($stats['confirmed_grades']) ?></strong></div></div>
</div>
<div class="card">
    <div class="card-header">Akses Cepat Administrasi</div>
    <div class="card-body" style="display:flex;flex-wrap:wrap;gap:0.5rem;">
        <a href="/admin/periods" class="btn btn-outline-primary">Kelola Periode</a>
        <a href="/admin/imports" class="btn btn-outline-primary">Import Mahasiswa</a>
        <a href="/admin/assignments" class="btn btn-outline-primary">Penugasan Dosen</a>
        <a href="/admin/recap" class="btn btn-primary">Rekap &amp; Konfirmasi Nilai</a>
        <a href="/admin/reports/all-students" class="btn btn-outline-secondary">Laporan Semua Mahasiswa</a>
    </div>
</div>
<?php $view->endSection(); ?>
