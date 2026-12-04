<?php

declare(strict_types=1);

namespace App\Enums;

enum Track: string
{
    case Rpl = 'rpl';
    case Reguler = 'reguler';

    public function label(): string
    {
        return match ($this) {
            self::Rpl => 'RPL',
            self::Reguler => 'Reguler',
        };
    }
}
