<?php

declare(strict_types=1);

namespace App\Enums;

enum Semester: string
{
    case Gasal = 'gasal';
    case Genap = 'genap';

    public function label(): string
    {
        return match ($this) {
            self::Gasal => 'Gasal',
            self::Genap => 'Genap',
        };
    }
}
