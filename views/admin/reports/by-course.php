<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$qs = http_build_query(array_merge($filters, ['course_id' => $selectedCourse['id'] ?? '']));
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>Laporan Per Mata Kuliah: <?= e($selectedCourse['name'] ?? '') ?></span>
        <div style="display:flex;gap:0.4rem;">
            <a href="/admin/reports/by-course?<?= e($qs) ?>&amp;export=xlsx" class="btn btn-sm btn-outline-primary">Ekspor XLSX</a>
            <a href="/admin/reports/by-course?<?= e($qs) ?>&amp;export=pdf" class="btn btn-sm btn-outline-secondary">Ekspor PDF</a>
        </div>
    </div>
    <div class="card-body">
        <form method="get" action="/admin/reports/by-course" class="grid-4" style="margin-bottom:0.85rem;">
            <div>
                <label class="form-label" for="r-course">Mata Kuliah</label>
                <select id="r-course" name="course_id" class="form-select">
                    <?php foreach ($courses as $c) : ?>
                        <option value="<?= e($c['id']) ?>"<?= e((int) $c['id'] === (int) ($selectedCourse['id'] ?? 0) ? ' selected' : '') ?>><?= e($c['code'] . ' — ' . $c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="r-period">Periode</label>
                <select id="r-period" name="period_id" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($periods as $p) : ?>
                        <option value="<?= e($p['id']) ?>"<?= e(($filters['period_id'] ?? '') === (string) $p['id'] ? ' selected' : '') ?>><?= e($p['academic_year'] . ' ' . ucfirst((string) $p['semester'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="r-cohort">Angkatan</label>
                <select id="r-cohort" name="cohort_year" class="form-select">
                    <option value="">Semua</option>
                    <?php foreach ($cohorts as $ch) : ?>
                        <option value="<?= e($ch) ?>"<?= e(($filters['cohort_year'] ?? '') === (string) $ch ? ' selected' : '') ?>><?= e($ch) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;align-items:end;"><button type="submit" class="btn btn-primary">Tampilkan</button></div>
        </form>

        <div class="alert alert-info">
            Jumlah data: <strong><?= e(count($rows)) ?></strong> · Rata-rata: <strong><?= e(format_number_id($average)) ?></strong> · Sebaran:
            <?php foreach ($distribution as $letter => $cnt) : ?>
                <span class="badge text-bg-primary"><?= e($letter . ': ' . $cnt) ?></span>
            <?php endforeach; ?>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>NPM</th><th>Nama</th><th>Angkatan</th><th class="tabular-nums">Pembimbing</th><th class="tabular-nums">Penilai</th><th class="tabular-nums">Selisih</th><th class="tabular-nums">Nilai Akhir</th><th>Huruf</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r) : ?>
                    <tr>
                        <td><?= e($r['npm'] ?? '—') ?></td>
                        <td><?= e($r['student_name']) ?></td>
                        <td><?= e($r['cohort_year']) ?></td>
                        <td class="tabular-nums"><?= e(format_number_id($r['avg_pembimbing'] !== null ? (float) $r['avg_pembimbing'] : null)) ?></td>
                        <td class="tabular-nums"><?= e(format_number_id($r['avg_penilai'] !== null ? (float) $r['avg_penilai'] : null)) ?></td>
                        <td class="tabular-nums"><?= e(format_number_id($r['difference'] !== null ? (float) $r['difference'] : null)) ?></td>
                        <td class="tabular-nums"><strong><?= e(format_number_id((float) $r['final_value'])) ?></strong></td>
                        <td><span class="badge text-bg-success"><?= e($r['letter']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php $view->endSection(); ?>
