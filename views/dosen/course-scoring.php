<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$isLocked = !empty($scoring['is_locked']);
$stats = $scoring['stats'];
$draftUrl = '/dosen/students/' . (int) $student['id'] . '/courses/' . (string) $course['code'] . '/draft';
$courseSummariesPayload = [];
foreach ((array) ($allCoursesSummary ?? []) as $row) {
    $c = $row['course'];
    $courseSummariesPayload[] = [
        'code' => (string) $c['code'],
        'name' => (string) $c['name'],
        'sks' => (int) $c['sks'],
        'selected_items' => (int) ($row['scored_items'] ?? 0),
        'total_items' => (int) ($row['total_items'] ?? 0),
        'avg_t' => $row['avg_t'] !== null ? (float) $row['avg_t'] : null,
        'letter' => $row['letter'] !== null ? (string) $row['letter'] : null,
        'is_pk' => !empty($row['is_pk']),
    ];
}
?>
<?php $view->startSection('content'); ?>
<div id="scoring-app"
     data-locked="<?= e($isLocked ? '1' : '0') ?>"
     data-draft-url="<?= e($draftUrl) ?>"
     data-course-code="<?= e($course['code']) ?>"
     data-min-items="<?= e($stats['min_items'] ?? 1) ?>"
     data-grade-scale="<?= json_attr($gradeScale) ?>"
     data-all-courses="<?= json_attr($courseSummariesPayload) ?>">

    <?php if ($isLocked) : ?>
        <div class="alert alert-success">
            <?= e(__('scoring.locked_banner', ['date' => format_date_id((string) ($assignment['submitted_at'] ?? ''), true)])) ?>
        </div>
    <?php endif; ?>

    <div id="scoring-alert" class="alert alert-danger" hidden></div>

    <div class="scoring-sticky">
        <div>
            <strong><?= e($course['code']) ?> — <?= e($course['name']) ?></strong> (<?= e($course['sks']) ?> SKS) ·
            <?= e($student['name']) ?> (<?= e($student['npm'] ?? '—') ?>) ·
            Peran: <strong><?= e(ucfirst((string) $assignment['role'])) ?></strong>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:0.85rem;align-items:center;">
            <span>Butir Dipilih: <strong id="summary-scored-count"><?= e($stats['scored_items']) ?>/<?= e($stats['total_items']) ?></strong></span>
            <span>Total T: <strong id="summary-sum-t"><?= e(format_number_id((float) ($stats['sum_t'] ?? 0))) ?></strong></span>
            <span>Rata-rata T (simulasi): <strong id="summary-avg-t"><?= e($stats['avg_t'] !== null ? format_number_id((float) $stats['avg_t']) : '—') ?></strong></span>
            <span>Setara Huruf: <strong id="summary-letter" class="badge text-bg-primary"><?= e($stats['letter'] ?? __('scoring.not_assessed')) ?></strong></span>
            <span id="autosave-status" class="badge text-bg-info" aria-live="polite">Siap</span>
        </div>
    </div>

    <?php
    $mappedRows = is_array($courseMappings ?? null) ? $courseMappings : [];
    $allPatterns = [];
    $formOrderMap = array_flip(\App\Repositories\FairEntryRepository::formCodes());
    usort($mappedRows, static function (array $a, array $b) use ($formOrderMap): int {
        $oa = $formOrderMap[(string) ($a['form_code'] ?? '')] ?? 99;
        $ob = $formOrderMap[(string) ($b['form_code'] ?? '')] ?? 99;

        return $oa <=> $ob;
    });
    foreach ($mappedRows as $mr) {
        foreach ((array) ($mr['competency_patterns_arr'] ?? []) as $pat) {
            if (is_string($pat) && $pat !== '') {
                $allPatterns[$pat] = true;
            }
        }
    }
    $patternLabels = array_map(static fn (string $p): string => rtrim($p, '%'), array_keys($allPatterns));
    ?>
    <?php if ($mappedRows !== []) : ?>
        <div class="card">
            <div class="card-body" style="font-size:0.86rem;color:#334155;">
                <div style="margin-bottom:0.4rem;">
                    <strong>Pemetaan MK <?= e($course['code']) ?>:</strong>
                    <?php if ($patternLabels !== []) : ?>
                        Kompetensi:
                        <?php foreach ($patternLabels as $patLabel) : ?>
                            <span class="badge text-bg-secondary" style="margin-right:0.2rem;"><?= e($patLabel) ?></span>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <span>Semua entri pada form terpetakan.</span>
                    <?php endif; ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:0.35rem;align-items:center;">
                    <span>Form sumber:</span>
                    <?php foreach ($mappedRows as $mr) : ?>
                        <?php
                        $fc = (string) ($mr['form_code'] ?? '');
                        $meta = \App\Repositories\FairEntryRepository::FORM_META[$fc] ?? null;
                        $lbl = is_array($meta) ? $meta['label'] : ('Form ' . $fc);
                        $cnt = isset($scoring['grouped'][$fc]) ? count((array) $scoring['grouped'][$fc]['items']) : 0;
                        $extraCond = is_array($mr['extra_condition_arr'] ?? null) ? $mr['extra_condition_arr'] : [];
                        $extraSuffix = isset($extraCond['role_code']) ? (' · ' . (string) $extraCond['role_code']) : '';
                        ?>
                        <span class="badge <?= e($cnt > 0 ? 'text-bg-primary' : 'text-bg-secondary') ?>" title="<?= e($lbl) ?>">
                            <?= e($fc . $extraSuffix . ' (' . $cnt . ')') ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isLocked && !empty($scoring['grouped'])) : ?>
        <div class="card">
            <div class="card-body" style="display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;justify-content:space-between;">
                <div style="font-size:0.88rem;color:#334155;">
                    Centang butir portofolio yang ingin dimasukkan ke penilaian mata kuliah <strong><?= e($course['code']) ?></strong>
                    (minimal <strong><?= e(max(1, (int) ($stats['min_items'] ?? 1))) ?></strong> butir dipilih).
                    Butir yang tidak dicentang tidak akan diperhitungkan dalam nilai.
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:0.4rem;">
                    <button id="btn-select-all" type="button" class="btn btn-sm btn-outline-primary">Pilih Semua</button>
                    <button id="btn-unselect-all" type="button" class="btn btn-sm btn-outline-secondary">Kosongkan Pilihan</button>
                    <button id="btn-populate-suggested" type="button" class="btn btn-sm btn-warning">Populasi Nilai Usulan Rubrik</button>
                    <button id="btn-save-draft-top" type="button" class="btn btn-sm btn-primary">Simpan Draf</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (empty($scoring['grouped'])) : ?>
        <div class="alert alert-info">Tidak ada butir FAIR mahasiswa yang masuk ke mata kuliah ini.</div>
    <?php else : ?>
        <?php foreach ($scoring['grouped'] as $formCodeKey => $group) : ?>
            <?php $formCode = (string) ($group['form_code'] ?? $formCodeKey); ?>
            <div class="card">
                <div class="card-header"><?= e($group['form_label']) ?> (<?= e(count($group['items'])) ?> butir)</div>
                <div class="card-body">
                    <?php foreach ($group['items'] as $item) : ?>
                        <?php
                        $isDirect = !empty($item['is_direct']);
                        $saved = is_array($item['saved'] ?? null) ? $item['saved'] : null;
                        $isSelected = !empty($item['is_selected']);
                        $sug = is_array($item['suggested'] ?? null) ? $item['suggested'] : ['p' => 1, 'q' => 1, 'r' => 1, 't' => 1, 'explanations' => ['P' => '', 'Q' => '', 'R' => '']];
                        $curP = $saved !== null ? (int) ($saved['p'] ?? $sug['p']) : (int) $sug['p'];
                        $curQ = $saved !== null ? (int) ($saved['q'] ?? $sug['q']) : (int) $sug['q'];
                        $curR = $saved !== null ? (int) ($saved['r'] ?? $sug['r']) : (int) $sug['r'];
                        $inputDisabled = $isLocked || !$isSelected;
                        ?>
                        <div class="card card-body score-card <?= e($isSelected ? 'is-selected' : 'is-unselected') ?>"
                             style="margin-bottom:0.85rem;"
                             data-entry-type="<?= e($item['entry_type']) ?>"
                             data-entry-id="<?= e($item['id']) ?>"
                             data-form-code="<?= e($formCode) ?>"
                             data-title="<?= e($item['title_preview']) ?>"
                             data-direct="<?= e($isDirect ? '1' : '0') ?>"
                             data-suggested-p="<?= e($sug['p']) ?>"
                             data-suggested-q="<?= e($sug['q']) ?>"
                             data-suggested-r="<?= e($sug['r']) ?>">

                            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;align-items:center;">
                                <div style="display:flex;flex-wrap:wrap;gap:0.6rem;align-items:center;">
                                    <label style="display:inline-flex;align-items:center;gap:0.35rem;cursor:pointer;font-weight:600;color:#1A3E72;">
                                        <input type="checkbox" class="score-select"<?= e($isSelected ? ' checked' : '') ?><?= e($isLocked ? ' disabled' : '') ?>>
                                        <span>Pilih untuk nilai MK</span>
                                    </label>
                                    <span class="badge selection-badge <?= e($isSelected ? 'text-bg-success' : 'text-bg-secondary') ?>">
                                        <?= e($isSelected ? 'Dipilih' : 'Tidak dihitung') ?>
                                    </span>
                                    <strong><?= e($formCode) ?> #<?= e($item['id']) ?> · <?= e($item['title_preview']) ?></strong>
                                </div>
                                <span>T = <strong class="card-t-value"><?= e($isSelected ? ($saved !== null ? $saved['t'] : ($isDirect ? '56' : $sug['t'])) : '—') ?></strong></span>
                            </div>

                            <div style="margin:0.4rem 0;font-size:0.86rem;">
                                <?php foreach ((array) ($item['competencies'] ?? []) as $c) : ?>
                                    <span class="badge text-bg-secondary"><?= e($c['code']) ?></span>
                                <?php endforeach; ?>
                                <?php foreach ((array) ($item['files'] ?? []) as $f) : ?>
                                    <a href="/files/<?= e($f['public_id']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary"><?= e($f['original_name']) ?></a>
                                <?php endforeach; ?>
                            </div>

                            <div class="alert alert-danger card-error" hidden></div>

                            <?php if ($isDirect) : ?>
                                <?php $curLevel = (string) ($saved['level'] ?? 'baik'); ?>
                                <?php $curT = (int) ($saved['t'] ?? 56); ?>
                                <div class="grid-2" style="margin-top:0.5rem;">
                                    <div>
                                        <label class="form-label">Tingkat Rubrik T Langsung</label>
                                        <select class="form-select score-level score-input"<?= e($inputDisabled ? ' disabled' : '') ?>>
                                            <option value="sangat_baik"<?= e($curLevel === 'sangat_baik' ? ' selected' : '') ?>>Sangat Baik (64)</option>
                                            <option value="baik"<?= e($curLevel === 'baik' ? ' selected' : '') ?>>Baik (50–63)</option>
                                            <option value="sedang"<?= e($curLevel === 'sedang' ? ' selected' : '') ?>>Sedang (35–49)</option>
                                            <option value="kurang"<?= e($curLevel === 'kurang' ? ' selected' : '') ?>>Kurang (1–34)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label">Nilai T (1–64)</label>
                                        <input type="number" min="1" max="64" class="form-control score-direct-t score-input" value="<?= e($curT) ?>"<?= e($inputDisabled ? ' disabled' : '') ?>>
                                    </div>
                                </div>
                            <?php else : ?>
                                <div class="grid-3" style="margin-top:0.5rem;">
                                    <div>
                                        <label class="form-label">P (usulan <?= e($sug['p']) ?>: <?= e($sug['explanations']['P'] ?? '') ?>)</label>
                                        <select class="form-select score-p score-input"<?= e($inputDisabled ? ' disabled' : '') ?>>
                                            <?php for ($i = 1; $i <= 4; $i++) : ?>
                                                <option value="<?= e($i) ?>"<?= e($curP === $i ? ' selected' : '') ?>><?= e($i) ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label">Q (usulan <?= e($sug['q']) ?>: <?= e($sug['explanations']['Q'] ?? '') ?>)</label>
                                        <select class="form-select score-q score-input"<?= e($inputDisabled ? ' disabled' : '') ?>>
                                            <?php for ($i = 1; $i <= 4; $i++) : ?>
                                                <option value="<?= e($i) ?>"<?= e($curQ === $i ? ' selected' : '') ?>><?= e($i) ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label">R (usulan <?= e($sug['r']) ?>: <?= e($sug['explanations']['R'] ?? '') ?>)</label>
                                        <select class="form-select score-r score-input"<?= e($inputDisabled ? ' disabled' : '') ?>>
                                            <?php for ($i = 1; $i <= 4; $i++) : ?>
                                                <option value="<?= e($i) ?>"<?= e($curR === $i ? ' selected' : '') ?>><?= e($i) ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="deviation-warning" style="margin-top:0.4rem;color:#b45309;font-size:0.85rem;" hidden>
                                    Peringatan: skor berbeda dari usulan rubrik (alasan wajib bila selisih ≥ 2 tingkat).
                                </div>
                            <?php endif; ?>

                            <div style="margin-top:0.5rem;">
                                <label class="form-label">Alasan Penyesuaian Skor (wajib bila selisih ≥ 2 tingkat)</label>
                                <input type="text" class="form-control deviation-reason score-input" value="<?= e($saved['deviation_reason'] ?? '') ?>" placeholder="Isi alasan singkat bila berbeda ≥ 2 tingkat dari usulan..."<?= e($inputDisabled ? ' disabled' : '') ?>>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Panel Populasi Nilai & Simulasi Rekap Nilai Setara Huruf Mutu -->
    <div class="card">
        <div class="card-header">
            <span>Populasi Nilai Terpilih &amp; Simulasi Rekap Nilai (Kesetaraan Huruf Mutu)</span>
            <span class="badge text-bg-info">Simulasi Real-Time</span>
        </div>
        <div class="card-body">
            <h3 style="font-size:0.98rem;margin:0 0 0.5rem;">1. Populasi Butir yang Dipilih untuk <?= e($course['code'] . ' — ' . $course['name']) ?></h3>
            <div class="table-responsive" style="margin-bottom:1rem;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Form</th>
                            <th>Butir Portofolio Terpilih</th>
                            <th class="tabular-nums">P</th>
                            <th class="tabular-nums">Q</th>
                            <th class="tabular-nums">R</th>
                            <th class="tabular-nums">T = P×Q×R</th>
                        </tr>
                    </thead>
                    <tbody id="sim-items-body">
                        <tr><td colspan="6">Belum ada butir yang dipilih.</td></tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2">Total / Rata-rata Simulasi (<span id="sim-selected-label">0 butir</span>)</th>
                            <th colspan="3" class="tabular-nums">Total T: <span id="sim-total-t">0,00</span></th>
                            <th class="tabular-nums">
                                Rata-rata: <span id="sim-avg-t">—</span>
                                (<span id="sim-letter-badge" class="badge text-bg-primary">Belum dinilai</span>)
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="grid-2">
                <div>
                    <h3 style="font-size:0.98rem;margin:0 0 0.5rem;">2. Simulasi Kesetaraan Skala Huruf Mutu (1–64)</h3>
                    <div class="table-responsive">
                        <table class="table" id="sim-grade-scale">
                            <thead><tr><th>Huruf Mutu</th><th class="tabular-nums">Rentang Skor T</th><th>Status Simulasi</th></tr></thead>
                            <tbody>
                            <?php $prevBound = 0.0; ?>
                            <?php foreach ($gradeScale as $gs) : ?>
                                <?php $upper = (float) $gs['upper_bound']; ?>
                                <tr data-letter="<?= e($gs['letter']) ?>" data-upper="<?= e($upper) ?>">
                                    <td><strong><?= e($gs['letter']) ?></strong></td>
                                    <td class="tabular-nums"><?= e($prevBound === 0.0 ? '≤ ' . format_number_id($upper) : format_number_id($prevBound + 0.01) . ' – ' . format_number_id($upper)) ?></td>
                                    <td class="sim-tier-status">—</td>
                                </tr>
                                <?php $prevBound = $upper; ?>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div>
                    <h3 style="font-size:0.98rem;margin:0 0 0.5rem;">3. Simulasi Rekap 6 Mata Kuliah (Semua MK)</h3>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>MK</th><th class="tabular-nums">Butir Dipilih</th><th class="tabular-nums">Rata-rata T</th><th>Huruf</th></tr></thead>
                            <tbody id="sim-courses-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div style="display:flex;gap:0.65rem;margin-top:1rem;">
        <?php if (!$isLocked) : ?>
            <button id="btn-save-draft" type="button" class="btn btn-primary">Simpan Draf</button>
        <?php endif; ?>
        <a href="/dosen/students/<?= e($student['id']) ?>/assessment" class="btn btn-outline-secondary">Kembali ke Ringkasan</a>
    </div>
</div>
<?php $view->endSection(); ?>
<?php $view->startSection('scripts'); ?>
<?= vite('resources/js/scoring.js') ?>
<?php $view->endSection(); ?>
