<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;

enum SeriesFrequency: string
{
    case Once = 'once';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'Uma única data',
            self::Weekly => 'Toda semana',
            self::Biweekly => 'A cada duas semanas',
            self::Monthly => 'Todo mês',
        };
    }

    public function date(CarbonImmutable $firstDay, int $offset): CarbonImmutable
    {
        return match ($this) {
            self::Once => $firstDay,
            self::Weekly => $firstDay->addWeeks($offset),
            self::Biweekly => $firstDay->addWeeks($offset * 2),
            self::Monthly => $firstDay->addMonthsNoOverflow($offset),
        };
    }
}
