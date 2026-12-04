<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
?>
<?php $view->startSection('content'); ?>
<div class="alert alert-info">
    Threshold selisih aktif: <strong><?= e(format_number_id((float) $recap['threshold'])) ?> poin</strong> (dari Pengaturan).
    Status submit dosen:
    Pembimbing = <strong><?= e($recap['pembimbing']['submission_status'] ?? 'belum ditugaskan') ?></strong> ·
    Penilai = <strong><?= e($recap['penilai']['submission_status'] ?? 'belum ditugaskan') ?></strong>.
</div>

<div class="card">
    <div class="card-header">
        <span>Rekap 6 Mata Kuliah — <?= e($student['name']) ?> (<?= e($student['npm'] ?? '—') ?>)</span>
        <a href="/admin/reports/students/<?= e($student['id']) ?>?export=pdf" class="btn btn-sm btn-outline-primary">Unduh PDF</a>
    </div>
    <div class="card-body table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Kode</th><th>Mata Kuliah</th><th class="tabular-nums">SKS</th>
                    <th class="tabular-nums">Pembimbing</th><th class="tabular-nums">Penilai</th>
                    <th class="tabular-nums">Selisih</th><th class="tabular-nums">Gabungan</th>
                    <th>Huruf</th><th>Status</th><th>Keputusan</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recap['courses'] as $row) : ?>
                <?php $c = $row['course']; ?>
                <tr class="<?= e(!empty($row['needs_decision']) ? 'table-danger' : '') ?>">
                    <td><?= e($c['code']) ?></td>
                    <td><?= e($c['name']) ?></td>
                    <td class="tabular-nums"><?= e($c['sks']) ?></td>
                    <td class="tabular-nums"><?= e(format_number_id($row['avg_pembimbing'])) ?></td>
                    <td class="tabular-nums"><?= e(format_number_id($row['avg_penilai'])) ?></td>
                    <td class="tabular-nums"><?= e(format_number_id($row['difference'])) ?></td>
                    <td class="tabular-nums"><strong><?= e(format_number_id($row['combined_value'])) ?></strong></td>
                    <td><?= e($row['letter'] ?? __('scoring.not_assessed')) ?></td>
                    <td>
                        <?php if (!empty($row['final_grade'])) : ?>
                            <?= partial('components/status-badge', ['status' => 'confirmed']) ?>
                        <?php elseif (!empty($row['needs_decision'])) : ?>
                            <?= partial('components/status-badge', ['status' => 'needs_decision']) ?>
                        <?php else : ?>
                            <span class="badge text-bg-info">Siap</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($row['exceeds_threshold']) && empty($recap['is_confirmed'])) : ?>
                            <form method="post" action="/admin/recap/<?= e($student['id']) ?>/decide" style="display:flex;flex-direction:column;gap:0.3rem;min-width:210px;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="academic_period_id" value="<?= e($periodId) ?>">
                                <input type="hidden" name="course_id" value="<?= e($c['id']) ?>">
                                <select name="action" class="form-select">
                                    <option value="override">Tetapkan Nilai Akhir</option>
                                    <option value="reopen">Minta Tinjau Ulang Dosen</option>
                                </select>
                                <input name="override_value" type="number" step="0.01" min="1" max="64" class="form-control" placeholder="Nilai akhir (jika tetapkan)">
                                <input name="reason" class="form-control" placeholder="Alasan wajib..." required minlength="5">
                                <button type="submit" class="btn btn-sm btn-warning">Simpan Keputusan</button>
                            </form>
                        <?php else : ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:1rem;display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
            <?php if (empty($recap['is_confirmed'])) : ?>
                <form method="post" action="/admin/recap/<?= e($student['id']) ?>/confirm" data-confirm="Konfirmasi nilai akhir mahasiswa ini? Server akan menghitung ulang semua nilai dan menguncinya.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="academic_period_id" value="<?= e($periodId) ?>">
                    <button type="submit" class="btn btn-success"<?php echo empty($recap['can_confirm']) ? ' disabled title="Menunggu kedua dosen submit dan semua selisih diputuskan"' : ''; ?>>
                        Konfirmasi Nilai Akhir
                    </button>
                </form>
            <?php elseif (!empty($canReopenFinal)) : ?>
                <form method="post" action="/admin/recap/<?= e($student['id']) ?>/reopen-final" style="display:inline-flex;gap:0.4rem;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="academic_period_id" value="<?= e($periodId) ?>">
                    <input name="reason" class="form-control" placeholder="Alasan buka kembali nilai akhir..." required minlength="5">
                    <button type="submit" class="btn btn-danger">Buka Kembali Nilai Akhir (Super Admin)</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">Nilai Praktik Keinsinyuran (PK — masuk Rekap &amp; Studi Kasus)</div>
    <div class="card-body">
        <form method="post" action="/admin/recap/<?= e($student['id']) ?>/pk-grade">
            <?= csrf_field() ?>
            <div class="grid-3">
                <div><label class="form-label" for="pk-score">Skor PK (1–64) *</label><input id="pk-score" name="score" type="number" step="0.01" min="1" max="64" class="form-control" value="<?= e($pkGrade['score'] ?? '') ?>" required></div>
            </div>
            <div style="margin-top:0.85rem;">
                <label class="form-label" for="pk-notes">Catatan Penguji PK</label>
                <textarea id="pk-notes" name="assessor_notes" class="form-control" rows="3" data-rich-editor="1" data-max-chars="350"><?= e($pkGrade['assessor_notes'] ?? '') ?></textarea>
                <small data-counter-for="pk-notes"></small>
            </div>
            <div style="margin-top:0.85rem;"><button type="submit" class="btn btn-primary">Simpan Nilai PK</button></div>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
