<?php

declare(strict_types=1);

use App\Enums\Role;

/** @var \Core\View\View $view */
$user = is_array($authUser ?? null) ? $authUser : null;
$roleSlug = is_string($activeRole ?? null) ? $activeRole : '';
$roleEnum = Role::tryFrom($roleSlug);
$period = is_array($activePeriod ?? null) ? $activePeriod : null;
$switchRoles = is_array($switchableRoles ?? null) ? $switchableRoles : [];
$impersonating = (bool) ($isImpersonating ?? false);
$path = is_string($currentPath ?? null) ? $currentPath : '';
$contentHtml = $view->yieldSection('content');
$hasRichEditor = str_contains($contentHtml, 'data-rich-editor="1"');
$hasFilters = $switchRoles !== [] || str_contains($contentHtml, 'data-debounce-search') || str_contains($contentHtml, 'data-auto-submit');
$hasDataTable = str_contains($contentHtml, 'data-table-per-page');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(($title ?? 'FAIR2') . ' — FAIR2 Web PPI FT UI') ?></title>
    <?php if ($hasRichEditor) : ?>
        <?= vite('resources/scss/summernote.css') ?>
    <?php endif; ?>
    <?= vite('resources/scss/app.scss') ?>
</head>
<body data-idle-timeout="<?= e($user !== null ? (int) ($idleTimeoutSeconds ?? 1800) : 0) ?>">
<?php if ($impersonating && $user !== null) : ?>
    <div class="fair-impersonate-banner" role="alert">
        <span>
            <?= e(__('app.impersonate_banner', [
                'name' => (string) ($user['name'] ?? ''),
                'role' => $roleEnum !== null ? $roleEnum->label() : $roleSlug,
                'time' => is_int($impersonatedAt ?? null) ? date('H.i', $impersonatedAt) . ' WIB' : '',
            ])) ?>
        </span>
        <form method="post" action="/impersonate/leave">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-sm btn-warning"><?= e(__('app.impersonate_leave')) ?></button>
        </form>
    </div>
<?php endif; ?>

<header class="fair-navbar">
    <div class="fair-brand">
        <a href="/">FAIR2 · PPI FT UI</a>
    </div>
    <div class="fair-nav-meta">
        <?php if ($period !== null) : ?>
            <span class="badge text-bg-warning">TA <?= e($period['academic_year']) ?> <?= e(ucfirst((string) $period['semester'])) ?></span>
        <?php else : ?>
            <span class="badge text-bg-warning"><?= e(__('app.no_active_period')) ?></span>
        <?php endif; ?>

        <?php if ($roleEnum !== null) : ?>
            <span class="badge text-bg-info"><?= e($roleEnum->label()) ?></span>
        <?php endif; ?>

        <?php if ($switchRoles !== []) : ?>
            <form method="post" action="/role/switch" class="d-inline">
                <?= csrf_field() ?>
                <select name="role" class="form-select" aria-label="Ubah Peran" data-auto-submit="1">
                    <?php foreach ($switchRoles as $sr) : ?>
                        <?php $srEnum = Role::tryFrom((string) $sr); ?>
                        <option value="<?= e($sr) ?>"<?= e($sr === $roleSlug ? ' selected' : '') ?>>
                            <?= e($srEnum !== null ? $srEnum->label() : (string) $sr) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>

        <?php if ($user !== null) : ?>
            <span><?= e($user['name']) ?></span>
            <?php if (!$impersonating) : ?>
                <a href="/account/password" class="btn btn-sm btn-outline-secondary">Password</a>
            <?php endif; ?>
            <form method="post" action="/logout">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-danger">Keluar</button>
            </form>
        <?php endif; ?>
    </div>
</header>

<div class="fair-shell">
    <nav class="fair-sidebar" aria-label="Navigasi Utama">
        <?php if ($roleSlug === 'mahasiswa') : ?>
            <h6>Mahasiswa</h6>
            <ul>
                <li><a href="/mahasiswa/dashboard" class="<?= e($path === '/mahasiswa/dashboard' ? 'active' : '') ?>">Dashboard</a></li>
                <li><a href="/mahasiswa/grades" class="<?= e($path === '/mahasiswa/grades' ? 'active' : '') ?>">Nilai Saya</a></li>
            </ul>
            <h6>Dokumen FAIR (18 Form)</h6>
            <ul>
                <li><a href="/mahasiswa/fair/1.1" class="<?= e($path === '/mahasiswa/fair/1.1' ? 'active' : '') ?>">I.1 Data Pribadi</a></li>
                <?php foreach (\App\Repositories\FairEntryRepository::FORM_META as $fc => $fm) : ?>
                    <li><a href="/mahasiswa/fair/<?= e($fc) ?>" class="<?= e(str_starts_with($path, '/mahasiswa/fair/' . $fc) ? 'active' : '') ?>"><?= e($fm['label']) ?></a></li>
                <?php endforeach; ?>
                <li><a href="/mahasiswa/fair/7" class="<?= e($path === '/mahasiswa/fair/7' ? 'active' : '') ?>">VII Pernyataan</a></li>
                <li><a href="/mahasiswa/fair/rekap" class="<?= e($path === '/mahasiswa/fair/rekap' ? 'active' : '') ?>">Rekapitulasi</a></li>
                <li><a href="/mahasiswa/fair/lampiran" class="<?= e($path === '/mahasiswa/fair/lampiran' ? 'active' : '') ?>">Lampiran</a></li>
            </ul>
        <?php elseif ($roleSlug === 'dosen') : ?>
            <h6>Dosen</h6>
            <ul>
                <li><a href="/dosen/dashboard" class="<?= e($path === '/dosen/dashboard' ? 'active' : '') ?>">Dashboard</a></li>
                <li><a href="/dosen/students" class="<?= e(str_starts_with($path, '/dosen/students') ? 'active' : '') ?>">Mahasiswa Saya</a></li>
            </ul>
        <?php elseif (in_array($roleSlug, ['admin', 'superadmin'], true)) : ?>
            <h6>Akademik</h6>
            <ul>
                <li><a href="/admin/dashboard" class="<?= e($path === '/admin/dashboard' ? 'active' : '') ?>">Dashboard</a></li>
                <li><a href="/admin/periods" class="<?= e($path === '/admin/periods' ? 'active' : '') ?>">Periode Akademik</a></li>
                <li><a href="/admin/registration-windows" class="<?= e($path === '/admin/registration-windows' ? 'active' : '') ?>">Jendela Registrasi</a></li>
                <li><a href="/admin/imports" class="<?= e(str_starts_with($path, '/admin/imports') ? 'active' : '') ?>">Import Mahasiswa</a></li>
                <li><a href="/admin/candidates" class="<?= e($path === '/admin/candidates' ? 'active' : '') ?>">Seleksi Calon</a></li>
            </ul>
            <h6>Mahasiswa &amp; Dosen</h6>
            <ul>
                <li><a href="/admin/students" class="<?= e($path === '/admin/students' ? 'active' : '') ?>">Daftar Mahasiswa</a></li>
                <li><a href="/admin/lecturers" class="<?= e($path === '/admin/lecturers' ? 'active' : '') ?>">Daftar Dosen</a></li>
                <li><a href="/admin/assignments" class="<?= e($path === '/admin/assignments' ? 'active' : '') ?>">Penugasan Dosen</a></li>
            </ul>
            <h6>Penilaian &amp; Rekap</h6>
            <ul>
                <li><a href="/admin/recap" class="<?= e(str_starts_with($path, '/admin/recap') ? 'active' : '') ?>">Rekap &amp; Konfirmasi</a></li>
            </ul>
            <h6>Laporan</h6>
            <ul>
                <li><a href="/admin/reports/by-course" class="<?= e($path === '/admin/reports/by-course' ? 'active' : '') ?>">Per Mata Kuliah</a></li>
                <li><a href="/admin/reports/all-students" class="<?= e($path === '/admin/reports/all-students' ? 'active' : '') ?>">Semua Mahasiswa</a></li>
                <li><a href="/admin/reports/progress" class="<?= e($path === '/admin/reports/progress' ? 'active' : '') ?>">Progres Penilaian</a></li>
                <li><a href="/admin/reports/calibration" class="<?= e($path === '/admin/reports/calibration' ? 'active' : '') ?>">Kalibrasi Dosen</a></li>
            </ul>
            <h6>Master &amp; Sistem</h6>
            <ul>
                <li><a href="/admin/master/courses">Mata Kuliah</a></li>
                <li><a href="/admin/master/mappings">Pemetaan MK</a></li>
                <li><a href="/admin/master/rubrics">Rubrik Bakuan PII</a></li>
                <li><a href="/admin/master/references">Referensi Dropdown</a></li>
                <li><a href="/admin/master/grade-scales">Huruf Mutu</a></li>
                <li><a href="/admin/users">Pengguna &amp; Peran</a></li>
                <li><a href="/admin/settings">Pengaturan</a></li>
                <li><a href="/admin/audit-logs">Audit Log</a></li>
                <li><a href="/pii/participants">Kirim FAIP PII</a></li>
            </ul>
        <?php elseif ($roleSlug === 'admin_pii') : ?>
            <h6>Admin PII</h6>
            <ul>
                <li><a href="/pii/participants" class="active">Daftar Peserta &amp; FAIP</a></li>
            </ul>
        <?php endif; ?>
    </nav>

    <main class="fair-main">
        <h1><?= e($title ?? 'FAIR2') ?></h1>
        <?= partial('components/flash') ?>
        <?php echo $contentHtml; ?>
    </main>
</div>

<footer class="fair-footer">
    <span>&copy; Program Profesi Insinyur FT UI — FAIR2</span>
    <span>Versi 2.0.0</span>
</footer>

<?= vite('resources/js/app.js') ?>
<?php if ($hasFilters) : ?>
    <?= vite('resources/js/filters.js') ?>
<?php endif; ?>
<?php if ($hasDataTable) : ?>
    <?= vite('resources/js/data-table.js') ?>
<?php endif; ?>
<?php if ($hasRichEditor) : ?>
    <?= vite('resources/js/summernote-init.js') ?>
<?php endif; ?>
<?php echo $view->yieldSection('scripts'); ?>
</body>
</html>
