<?php

declare(strict_types=1);

namespace App\Enums;

enum AssessorRole: string
{
    case Pembimbing = 'pembimbing';
    case Penilai = 'penilai';

    public function label(): string
    {
        return match ($this) {
            self::Pembimbing => 'Dosen Pembimbing',
            self::Penilai => 'Dosen Penilai',
        };
    }
}
