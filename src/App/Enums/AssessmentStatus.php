<?php

declare(strict_types=1);

namespace App\Enums;

enum AssessmentStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Reopened = 'reopened';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Sedang dinilai',
            self::Submitted => 'Terkunci',
            self::Reopened => 'Dibuka kembali',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-info',
            self::Submitted => 'text-bg-success',
            self::Reopened => 'text-bg-warning',
        };
    }

    public function isEditable(): bool
    {
        return $this !== self::Submitted;
    }
}
