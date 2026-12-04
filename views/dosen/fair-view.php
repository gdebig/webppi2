<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$tabs = is_array($formTabs ?? null) ? $formTabs : [];
$curForm = is_string($activeForm ?? null) ? $activeForm : '1.1';
$curTab = $tabs[$curForm] ?? ['code' => $curForm, 'label' => $curForm, 'count' => 0];
$baseFairUrl = '/dosen/students/' . (int) $student['id'] . '/fair';
$skipFields = [
    'id', 'student_id', 'created_at', 'updated_at', 'deleted_at',
    'form_code', 'entry_type', 'competencies', 'files', 'revision_notes',
    'description_html', 'description_text', 'activity_html', 'activity_text',
    'opinion_html', 'opinion_text',
];
$fieldLabels = [
    'degree_code' => 'Jenjang', 'institution' => 'Institusi / PT', 'faculty' => 'Fakultas',
    'major' => 'Jurusan / Prodi', 'city' => 'Kota', 'country' => 'Negara',
    'graduation_year' => 'Tahun Lulus', 'degree_title' => 'Gelar', 'thesis_title' => 'Judul Tugas Akhir',
    'gpa' => 'IPK', 'honors' => 'Predikat', 'name' => 'Nama', 'org_type_code' => 'Jenis Organisasi',
    'start_year' => 'Tahun Mulai', 'end_year' => 'Tahun Selesai', 'duration_code' => 'Durasi',
    'position_code' => 'Jabatan', 'org_level_code' => 'Tingkat Organisasi', 'scope_code' => 'Lingkup',
    'award_year' => 'Tahun', 'award_month' => 'Bulan', 'award_level_code' => 'Tingkat Penghargaan',
    'institute_level_code' => 'Tingkat Lembaga', 'organizer' => 'Penyelenggara',
    'training_year' => 'Tahun Pelatihan', 'cert_year' => 'Tahun Sertifikat', 'hours_code' => 'Jumlah Jam',
    'level_code' => 'Tingkat', 'address' => 'Alamat', 'province' => 'Provinsi', 'phone' => 'Telepon',
    'email' => 'Email', 'relationship' => 'Hubungan', 'start_date' => 'Tanggal Mulai',
    'end_date' => 'Tanggal Selesai', 'position_title' => 'Nama Jabatan', 'project_name' => 'Nama Proyek',
    'client_name' => 'Klien', 'location' => 'Lokasi', 'project_value_code' => 'Nilai Proyek',
    'responsibility_value_code' => 'Nilai Tanggung Jawab', 'hr_code' => 'SDM',
    'difficulty_code' => 'Kesulitan & Manfaat', 'scale_code' => 'Skala', 'period_code' => 'Lama Mengajar',
    'subject' => 'Mata Ajaran', 'sks_code' => 'Beban SKS', 'title' => 'Judul',
    'media_name' => 'Media / Nomor Paten', 'media_level_code' => 'Tingkat Media',
    'pub_year' => 'Tahun Publikasi', 'pub_level_code' => 'Tingkat Publikasi',
    'seminar_name' => 'Nama Seminar', 'paper_year' => 'Tahun Makalah',
    'seminar_year' => 'Tahun Seminar', 'role_code' => 'Peran', 'language_name' => 'Bahasa',
    'lang_type_code' => 'Jenis Bahasa', 'verbal_skill_code' => 'Kemampuan Verbal',
    'writing_type' => 'Jenis Tulisan', 'test_score' => 'Skor Uji',
];
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header">
        <span>
            <?= e($student['name']) ?> (NPM: <?= e($student['npm'] ?? '—') ?>) —
            <?= partial('components/status-badge', ['status' => $student['fair_status']]) ?> ·
            Peran Anda: <strong><?= e(ucfirst((string) $assignment['role'])) ?></strong>
        </span>
        <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
            <a href="/dosen/students" class="btn btn-sm btn-outline-secondary">Daftar Mahasiswa</a>
            <a href="/dosen/students/<?= e($student['id']) ?>/assessment" class="btn btn-sm btn-primary">Ke Layar Penilaian</a>
        </div>
    </div>
    <div class="card-body">
        <nav aria-label="Pilih Form FAIR" style="display:flex;flex-wrap:wrap;gap:0.35rem;padding-bottom:0.85rem;border-bottom:1px solid #cbd5e1;margin-bottom:1rem;">
            <?php foreach ($tabs as $tab) : ?>
                <?php $isActive = (string) $tab['code'] === $curForm; ?>
                <a href="<?= e($baseFairUrl . '?form=' . $tab['code']) ?>"
                   class="btn btn-sm <?= e($isActive ? 'btn-primary' : 'btn-outline-secondary') ?>"
                   style="font-size:0.8rem;">
                    <?= e($tab['label']) ?>
                    <span class="badge <?= e($isActive ? 'text-bg-warning' : ((int) $tab['count'] > 0 ? 'text-bg-info' : 'text-bg-secondary')) ?>" style="margin-left:0.2rem;">
                        <?= e($tab['count']) ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
            <h2 style="font-size:1.12rem;margin:0;color:#1A3E72;"><?= e($curTab['label']) ?></h2>
            <span class="badge text-bg-info"><?= e($curTab['count']) ?> data</span>
        </div>

        <?php if ($curForm === '1.1') : ?>
            <?php if (empty($profile)) : ?>
                <div class="alert alert-info">Mahasiswa belum mengisi data pribadi (Form I.1).</div>
            <?php else : ?>
                <table class="table">
                    <tbody>
                        <tr><th style="width:220px;">Tempat / Tanggal Lahir</th><td><?= e(($profile['birth_place'] ?? '—') . (!empty($profile['birth_date']) ? ', ' . format_date_id((string) $profile['birth_date']) : '')) ?></td></tr>
                        <tr><th>NIK</th><td><?= e($profile['nik'] ?? '—') ?></td></tr>
                        <tr><th>Telepon</th><td><?= e($profile['phone'] ?? '—') ?></td></tr>
                        <tr><th>Instansi / Perusahaan</th><td><?= e($profile['work_institution'] ?? '—') ?></td></tr>
                        <tr><th>Jabatan</th><td><?= e($profile['work_position'] ?? '—') ?></td></tr>
                        <tr>
                            <th>Alamat Domisili</th>
                            <td class="fair-rich-content">
                                <?php if (!empty($profile['address'])) : ?>
                                    <?php /* SANITIZED: address */ ?><?= sanitized_html($profile['address']) ?>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Biografi Singkat</th>
                            <td class="fair-rich-content">
                                <?php if (!empty($profile['bio_html'])) : ?>
                                    <?php /* SANITIZED: bio_html */ ?><?= sanitized_html($profile['bio_html']) ?>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            <?php endif; ?>

        <?php elseif ($curForm === '7') : ?>
            <?php if (!empty($student['submitted_at']) && ($student['fair_status'] ?? '') === 'submitted') : ?>
                <div class="alert alert-success">
                    Mahasiswa telah menyetujui pernyataan dan mengajukan FAIR pada
                    <strong><?= e(format_date_id((string) $student['submitted_at'], true)) ?></strong>.
                </div>
            <?php else : ?>
                <div class="alert alert-warning">
                    FAIR masih berstatus <strong><?= e($student['fair_status'] ?? 'draft') ?></strong> (belum diajukan final).
                </div>
            <?php endif; ?>

            <?php if (!empty($isPembimbing)) : ?>
                <form method="post" action="/dosen/students/<?= e($student['id']) ?>/return-draft" style="margin-top:1rem;" data-confirm="Kembalikan FAIR mahasiswa ke Draf untuk revisi?">
                    <?= csrf_field() ?>
                    <label for="field-return-note" class="form-label">Kembalikan FAIR ke Draf (Pembimbing) *</label>
                    <textarea id="field-return-note" name="note" class="form-control" rows="3" data-rich-editor="1" data-max-chars="1000" placeholder="Tulis catatan revisi wajib minimal 5 karakter..." required></textarea>
                    <small data-counter-for="field-return-note"></small>
                    <div style="margin-top:0.5rem;">
                        <button type="submit" class="btn btn-warning">Kembalikan ke Draf</button>
                    </div>
                </form>
            <?php endif; ?>

        <?php else : ?>
            <?php if (empty($activeEntries)) : ?>
                <div class="alert alert-info">Belum ada entri pada form <?= e($curTab['label']) ?>.</div>
            <?php else : ?>
                <?php foreach ($activeEntries as $idx => $entry) : ?>
                    <div class="card card-body" style="padding:0.9rem;margin-bottom:0.85rem;background:#f8fafc;">
                        <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;border-bottom:1px solid #e2e8f0;padding-bottom:0.45rem;margin-bottom:0.6rem;">
                            <strong>Butir #<?= e($idx + 1) ?> (ID #<?= e($entry['id']) ?>) — <?= e((string) ($entry[$activeMeta['title_col']] ?? '')) ?></strong>
                            <span class="badge text-bg-secondary"><?= e($curForm) ?></span>
                        </div>

                        <div class="grid-2" style="gap:0.45rem 1rem;font-size:0.88rem;">
                            <?php foreach ($entry as $col => $val) : ?>
                                <?php if (in_array((string) $col, $skipFields, true) || $val === null || $val === '') : ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <div>
                                    <span style="color:#475569;"><?= e($fieldLabels[(string) $col] ?? ucwords(str_replace('_', ' ', (string) $col))) ?>:</span>
                                    <strong><?= e(is_scalar($val) ? (string) $val : '') ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if (!empty($activeMeta['rich_field'])) : ?>
                            <?php $htmlCol = $activeMeta['rich_field'] . '_html'; ?>
                            <?php if (!empty($entry[$htmlCol])) : ?>
                                <div class="fair-rich-content" style="margin-top:0.65rem;padding:0.6rem;background:#ffffff;border:1px solid #e2e8f0;border-radius:6px;">
                                    <?php /* SANITIZED: rich_html */ ?><?= sanitized_html($entry[$htmlCol]) ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <div style="margin-top:0.65rem;display:flex;flex-wrap:wrap;gap:0.35rem;align-items:center;">
                            <?php foreach ((array) ($entry['competencies'] ?? []) as $c) : ?>
                                <span class="badge text-bg-secondary" title="<?= e($c['description'] ?? '') ?>"><?= e($c['code']) ?></span>
                            <?php endforeach; ?>
                            <?php foreach ((array) ($entry['files'] ?? []) as $f) : ?>
                                <a href="/files/<?= e($f['public_id']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                                    Lampiran: <?= e($f['original_name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($isPembimbing)) : ?>
                <div class="card" style="margin-top:1rem;">
                    <div class="card-header">Kembalikan FAIR ke Draf (Pembimbing)</div>
                    <div class="card-body">
                        <form method="post" action="/dosen/students/<?= e($student['id']) ?>/return-draft" data-confirm="Kembalikan FAIR mahasiswa ke Draf untuk revisi?">
                            <?= csrf_field() ?>
                            <label for="field-return-note" class="form-label">Catatan Revisi *</label>
                            <textarea id="field-return-note" name="note" class="form-control" rows="3" data-rich-editor="1" data-max-chars="1000" placeholder="Tulis catatan revisi wajib minimal 5 karakter..." required></textarea>
                            <small data-counter-for="field-return-note"></small>
                            <div style="margin-top:0.5rem;">
                                <button type="submit" class="btn btn-warning">Kembalikan ke Draf</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1.1rem;padding-top:0.85rem;border-top:1px solid #cbd5e1;">
            <div>
                <?php if (!empty($prevForm)) : ?>
                    <a href="<?= e($baseFairUrl . '?form=' . $prevForm) ?>" class="btn btn-outline-secondary">
                        ‹ <?= e($tabs[$prevForm]['label'] ?? $prevForm) ?>
                    </a>
                <?php endif; ?>
            </div>
            <div>
                <?php if (!empty($nextForm)) : ?>
                    <a href="<?= e($baseFairUrl . '?form=' . $nextForm) ?>" class="btn btn-primary">
                        <?= e($tabs[$nextForm]['label'] ?? $nextForm) ?> ›
                    </a>
                <?php else : ?>
                    <a href="/dosen/students/<?= e($student['id']) ?>/assessment" class="btn btn-success">
                        Lanjut ke Penilaian ›
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php $view->endSection(); ?>
