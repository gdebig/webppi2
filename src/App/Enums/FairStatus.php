<?php

declare(strict_types=1);

namespace App\Enums;

enum FairStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Revision = 'revision';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Submitted => 'Diajukan',
            self::Revision => 'Perlu revisi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-secondary',
            self::Submitted => 'text-bg-primary',
            self::Revision => 'text-bg-warning',
        };
    }

    public function isEditableByStudent(): bool
    {
        return $this === self::Draft || $this === self::Revision;
    }
}
