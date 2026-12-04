<?php

declare(strict_types=1);

/** @var \Core\View\View $view */
$view->extend('layouts/app');
$isEdit = is_array($entry ?? null);
$val = static function (string $key, mixed $default = '') use ($entry, $oldInput): mixed {
    if (is_array($oldInput ?? null) && array_key_exists($key, $oldInput)) {
        return $oldInput[$key];
    }

    return is_array($entry) && array_key_exists($key, $entry) ? $entry[$key] : $default;
};
$selectedComps = array_map(static fn (array $c): int => (int) $c['id'], is_array($entry['competencies'] ?? null) ? $entry['competencies'] : []);
$action = $isEdit ? '/mahasiswa/fair/' . $formCode . '/' . (int) $entry['id'] : '/mahasiswa/fair/' . $formCode;
$renderSelect = static function (string $name, string $label, string $group, bool $req = true) use ($options, $val): string {
    $cur = (string) $val($name, '');
    $html = '<div><label for="field-' . e($name) . '" class="form-label">' . e($label) . ($req ? ' *' : '') . '</label>';
    $html .= '<select id="field-' . e($name) . '" name="' . e($name) . '" class="form-select"' . ($req ? ' required' : '') . '><option value="">-- Pilih --</option>';
    foreach ((array) ($options[$group] ?? []) as $opt) {
        $sel = $cur === (string) $opt['code'] ? ' selected' : '';
        $html .= '<option value="' . e($opt['code']) . '"' . $sel . '>' . e($opt['label']) . '</option>';
    }
    $html .= '</select></div>';

    return $html;
};
?>
<?php $view->startSection('content'); ?>
<div class="card">
    <div class="card-header"><?= e($title) ?></div>
    <div class="card-body">
        <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <?php if ($isEdit) : ?>
                <?= method_field('PUT') ?>
            <?php endif; ?>

            <div class="grid-2">
            <?php if ($formCode === '1.2') : ?>
                <?php echo $renderSelect('degree_code', 'Jenjang Pendidikan', 'edu_degree'); ?>
                <div><label for="field-institution" class="form-label">Perguruan Tinggi *</label><input id="field-institution" name="institution" class="form-control" value="<?= e($val('institution')) ?>" required></div>
                <div><label for="field-major" class="form-label">Jurusan / Prodi *</label><input id="field-major" name="major" class="form-control" value="<?= e($val('major')) ?>" required></div>
                <div><label for="field-graduation_year" class="form-label">Tahun Lulus *</label><input id="field-graduation_year" name="graduation_year" type="number" class="form-control" value="<?= e($val('graduation_year')) ?>" required></div>
                <div><label for="field-gpa" class="form-label">IPK *</label><input id="field-gpa" name="gpa" type="number" step="0.01" min="0" max="4" class="form-control" value="<?= e($val('gpa')) ?>" required></div>
                <div><label for="field-thesis_title" class="form-label">Judul Tugas Akhir</label><input id="field-thesis_title" name="thesis_title" class="form-control" value="<?= e($val('thesis_title')) ?>"></div>
            <?php elseif ($formCode === '1.3') : ?>
                <div><label for="field-name" class="form-label">Nama Organisasi *</label><input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required></div>
                <?php echo $renderSelect('org_type_code', 'Jenis Organisasi', 'org_type'); ?>
                <div><label for="field-start_year" class="form-label">Tahun Mulai *</label><input id="field-start_year" name="start_year" type="number" class="form-control" value="<?= e($val('start_year')) ?>" required></div>
                <div><label for="field-end_year" class="form-label">Tahun Selesai</label><input id="field-end_year" name="end_year" type="number" class="form-control" value="<?= e($val('end_year')) ?>"></div>
                <?php echo $renderSelect('duration_code', 'Lama Keanggotaan', 'org_duration'); ?>
                <?php echo $renderSelect('position_code', 'Jabatan', 'org_position'); ?>
                <?php echo $renderSelect('org_level_code', 'Tingkat Organisasi', 'org_level'); ?>
                <?php echo $renderSelect('scope_code', 'Lingkup Kegiatan', 'org_scope'); ?>
            <?php elseif ($formCode === '1.4') : ?>
                <div><label for="field-name" class="form-label">Nama Penghargaan *</label><input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required></div>
                <div><label for="field-institution" class="form-label">Lembaga Pemberi *</label><input id="field-institution" name="institution" class="form-control" value="<?= e($val('institution')) ?>" required></div>
                <div><label for="field-award_year" class="form-label">Tahun *</label><input id="field-award_year" name="award_year" type="number" class="form-control" value="<?= e($val('award_year')) ?>" required></div>
                <?php echo $renderSelect('award_level_code', 'Tingkat Penghargaan', 'award_level'); ?>
                <?php echo $renderSelect('institute_level_code', 'Tingkat Lembaga', 'institute_level'); ?>
            <?php elseif ($formCode === '1.5' || $formCode === '1.6') : ?>
                <?php $yrCol = $formCode === '1.5' ? 'training_year' : 'cert_year'; ?>
                <div><label for="field-name" class="form-label">Nama Kegiatan / Sertifikat *</label><input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required></div>
                <div><label for="field-organizer" class="form-label">Penyelenggara *</label><input id="field-organizer" name="organizer" class="form-control" value="<?= e($val('organizer')) ?>" required></div>
                <div><label for="field-<?= e($yrCol) ?>" class="form-label">Tahun *</label><input id="field-<?= e($yrCol) ?>" name="<?= e($yrCol) ?>" type="number" class="form-control" value="<?= e($val($yrCol)) ?>" required></div>
                <?php echo $renderSelect('hours_code', 'Jumlah Jam', 'training_hours'); ?>
                <?php echo $renderSelect('level_code', 'Tingkat', 'training_level'); ?>
            <?php elseif ($formCode === '2.1') : ?>
                <div><label for="field-name" class="form-label">Nama Pemberi Referensi *</label><input id="field-name" name="name" class="form-control" value="<?= e($val('name')) ?>" required></div>
                <div><label for="field-relationship" class="form-label">Hubungan *</label><input id="field-relationship" name="relationship" class="form-control" value="<?= e($val('relationship')) ?>" required></div>
                <div><label for="field-email" class="form-label">Email *</label><input id="field-email" name="email" type="email" class="form-control" value="<?= e($val('email')) ?>" required></div>
                <div><label for="field-phone" class="form-label">Telepon *</label><input id="field-phone" name="phone" class="form-control" value="<?= e($val('phone')) ?>" required></div>
                <div><label for="field-address" class="form-label">Alamat *</label><input id="field-address" name="address" class="form-control" value="<?= e($val('address')) ?>" required></div>
            <?php elseif ($formCode === '3') : ?>
                <div><label for="field-institution" class="form-label">Instansi *</label><input id="field-institution" name="institution" class="form-control" value="<?= e($val('institution')) ?>" required></div>
                <div><label for="field-project_name" class="form-label">Nama Proyek / Pekerjaan *</label><input id="field-project_name" name="project_name" class="form-control" value="<?= e($val('project_name')) ?>" required></div>
                <div><label for="field-position_title" class="form-label">Nama Jabatan *</label><input id="field-position_title" name="position_title" class="form-control" value="<?= e($val('position_title')) ?>" required></div>
                <div><label for="field-start_date" class="form-label">Tanggal Mulai *</label><input id="field-start_date" name="start_date" type="date" class="form-control" value="<?= e($val('start_date')) ?>" required></div>
                <?php echo $renderSelect('duration_code', 'Durasi Pengalaman', 'qual_duration'); ?>
                <?php echo $renderSelect('position_code', 'Kategori Jabatan', 'qual_position'); ?>
                <?php echo $renderSelect('project_value_code', 'Nilai Proyek', 'qual_project_value'); ?>
                <?php echo $renderSelect('responsibility_value_code', 'Nilai Tanggung Jawab', 'qual_project_value'); ?>
                <?php echo $renderSelect('hr_code', 'Sumber Daya Manusia', 'qual_hr'); ?>
                <?php echo $renderSelect('difficulty_code', 'Tingkat Kesulitan', 'difficulty_level'); ?>
                <?php echo $renderSelect('scale_code', 'Skala Proyek', 'difficulty_level'); ?>
            <?php elseif ($formCode === '4') : ?>
                <div><label for="field-institution" class="form-label">Lembaga Pendidikan *</label><input id="field-institution" name="institution" class="form-control" value="<?= e($val('institution')) ?>" required></div>
                <div><label for="field-subject" class="form-label">Mata Ajaran *</label><input id="field-subject" name="subject" class="form-control" value="<?= e($val('subject')) ?>" required></div>
                <div><label for="field-start_year" class="form-label">Tahun Mulai *</label><input id="field-start_year" name="start_year" type="number" class="form-control" value="<?= e($val('start_year')) ?>" required></div>
                <?php echo $renderSelect('period_code', 'Lama Mengajar', 'teach_period'); ?>
                <?php echo $renderSelect('position_code', 'Jabatan Mengajar', 'teach_position'); ?>
                <?php echo $renderSelect('sks_code', 'Beban SKS', 'teach_sks'); ?>
            <?php elseif ($formCode === '5.1') : ?>
                <div><label for="field-title" class="form-label">Judul Karya Tulis *</label><input id="field-title" name="title" class="form-control" value="<?= e($val('title')) ?>" required></div>
                <div><label for="field-media_name" class="form-label">Nama Media Publikasi *</label><input id="field-media_name" name="media_name" class="form-control" value="<?= e($val('media_name')) ?>" required></div>
                <div><label for="field-pub_year" class="form-label">Tahun Publikasi *</label><input id="field-pub_year" name="pub_year" type="number" class="form-control" value="<?= e($val('pub_year')) ?>" required></div>
                <?php echo $renderSelect('media_level_code', 'Tingkat Media', 'pub_level'); ?>
                <?php echo $renderSelect('difficulty_code', 'Kesulitan & Manfaat', 'difficulty_level'); ?>
            <?php elseif ($formCode === '5.2') : ?>
                <div><label for="field-title" class="form-label">Judul Makalah *</label><input id="field-title" name="title" class="form-control" value="<?= e($val('title')) ?>" required></div>
                <div><label for="field-seminar_name" class="form-label">Nama Seminar *</label><input id="field-seminar_name" name="seminar_name" class="form-control" value="<?= e($val('seminar_name')) ?>" required></div>
                <div><label for="field-organizer" class="form-label">Penyelenggara *</label><input id="field-organizer" name="organizer" class="form-control" value="<?= e($val('organizer')) ?>" required></div>
                <div><label for="field-paper_year" class="form-label">Tahun *</label><input id="field-paper_year" name="paper_year" type="number" class="form-control" value="<?= e($val('paper_year')) ?>" required></div>
                <?php echo $renderSelect('level_code', 'Tingkat Seminar', 'seminar_level'); ?>
                <?php echo $renderSelect('difficulty_code', 'Kesulitan & Manfaat', 'difficulty_level'); ?>
            <?php elseif ($formCode === '5.3') : ?>
                <div><label for="field-seminar_name" class="form-label">Nama Seminar / Lokakarya *</label><input id="field-seminar_name" name="seminar_name" class="form-control" value="<?= e($val('seminar_name')) ?>" required></div>
                <div><label for="field-organizer" class="form-label">Penyelenggara *</label><input id="field-organizer" name="organizer" class="form-control" value="<?= e($val('organizer')) ?>" required></div>
                <div><label for="field-seminar_year" class="form-label">Tahun *</label><input id="field-seminar_year" name="seminar_year" type="number" class="form-control" value="<?= e($val('seminar_year')) ?>" required></div>
                <?php echo $renderSelect('role_code', 'Peran (Peserta / Pemateri)', 'seminar_role'); ?>
                <?php echo $renderSelect('level_code', 'Tingkat Seminar', 'seminar_level'); ?>
                <?php echo $renderSelect('difficulty_code', 'Kesulitan & Manfaat', 'difficulty_level'); ?>
            <?php elseif ($formCode === '5.4') : ?>
                <div><label for="field-title" class="form-label">Judul Temuan / Inovasi / Paten *</label><input id="field-title" name="title" class="form-control" value="<?= e($val('title')) ?>" required></div>
                <div><label for="field-pub_year" class="form-label">Tahun *</label><input id="field-pub_year" name="pub_year" type="number" class="form-control" value="<?= e($val('pub_year')) ?>" required></div>
                <div><label for="field-media_name" class="form-label">Media / Nomor Paten</label><input id="field-media_name" name="media_name" class="form-control" value="<?= e($val('media_name')) ?>"></div>
                <?php echo $renderSelect('pub_level_code', 'Tingkat Publikasi', 'pub_level'); ?>
                <?php echo $renderSelect('difficulty_code', 'Kesulitan & Manfaat', 'difficulty_level'); ?>
            <?php elseif ($formCode === '6') : ?>
                <div><label for="field-language_name" class="form-label">Nama Bahasa *</label><input id="field-language_name" name="language_name" class="form-control" value="<?= e($val('language_name')) ?>" required></div>
                <?php echo $renderSelect('lang_type_code', 'Jenis Bahasa', 'lang_type'); ?>
                <?php echo $renderSelect('verbal_skill_code', 'Kemampuan Verbal', 'lang_verbal'); ?>
                <div><label for="field-test_score" class="form-label">Skor Uji (TOEFL/IELTS/lainnya)</label><input id="field-test_score" name="test_score" class="form-control" value="<?= e($val('test_score')) ?>"></div>
            <?php endif; ?>
            </div>

            <?php if (!empty($meta['rich_field'])) : ?>
                <?php $rf = $meta['rich_field'] . '_html'; ?>
                <div style="margin-top:0.85rem;">
                    <label for="field-<?= e($rf) ?>" class="form-label">Uraian<?= e($formCode === '2.2' ? ' *' : '') ?></label>
                    <textarea id="field-<?= e($rf) ?>" name="<?= e($rf) ?>" class="form-control" rows="5" data-rich-editor="1" data-max-chars="<?= e($maxPlainChars ?? 5000) ?>"<?= e($formCode === '2.2' ? ' required' : '') ?>><?= e($val($rf)) ?></textarea>
                    <small data-counter-for="field-<?= e($rf) ?>"></small>
                </div>
            <?php endif; ?>

            <?php if (!empty($meta['has_competencies'])) : ?>
                <div style="margin-top:0.85rem;">
                    <label for="field-competency_ids" class="form-label">Klaim Kompetensi<?= e($formCode !== '1.2' ? ' *' : '') ?></label>
                    <select id="field-competency_ids" name="competency_ids[]" class="form-select" multiple size="6"<?= e($formCode !== '1.2' ? ' required' : '') ?>>
                        <?php foreach ($competencies as $comp) : ?>
                            <option value="<?= e($comp['id']) ?>"<?= e(in_array((int) $comp['id'], $selectedComps, true) ? ' selected' : '') ?>>
                                <?= e($comp['code'] . ' — ' . $comp['description']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if (!empty($meta['has_evidence'])) : ?>
                <div style="margin-top:0.85rem;">
                    <label for="field-evidence" class="form-label">Unggah Bukti (PDF, JPG, PNG, maks <?= e($maxKb ?? 2048) ?> KB)</label>
                    <input id="field-evidence" name="evidence" type="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                </div>
            <?php endif; ?>

            <div style="margin-top:1rem;display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="/mahasiswa/fair/<?= e($formCode) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php $view->endSection(); ?>
