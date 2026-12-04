<?php

declare(strict_types=1);

$status = (string) ($status ?? '');
[$label, $cls] = match ($status) {
    'draft' => ['Draf', 'text-bg-secondary'],
    'submitted' => ['Diajukan', 'text-bg-primary'],
    'revision' => ['Perlu revisi', 'text-bg-warning'],
    'assess_draft' => ['Sedang dinilai', 'text-bg-info'],
    'assess_submitted' => ['Terkunci', 'text-bg-success'],
    'reopened' => ['Dibuka kembali', 'text-bg-warning'],
    'needs_decision' => ['Perlu keputusan', 'text-bg-danger'],
    'confirmed' => ['Terkonfirmasi', 'text-bg-success'],
    'closed' => ['Ditutup', 'text-bg-dark'],
    'active' => ['Aktif', 'text-bg-success'],
    'pending' => ['Menunggu', 'text-bg-warning'],
    'rejected' => ['Ditolak', 'text-bg-danger'],
    default => [$status !== '' ? ucfirst($status) : '—', 'text-bg-secondary'],
};
?>
<span class="badge <?= e($cls) ?>"><?= e($label) ?></span>
