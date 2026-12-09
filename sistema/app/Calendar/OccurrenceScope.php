<?php

namespace App\Calendar;

enum OccurrenceScope: string
{
    case One = 'one';
    case Following = 'following';
    case Series = 'series';

    public function label(): string
    {
        return match ($this) {
            self::One => 'Somente esta data',
            self::Following => 'Desta data em diante',
            self::Series => 'Toda a série',
        };
    }
}
