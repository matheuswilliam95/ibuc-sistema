<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final class CalendarTime
{
    public static function instant(string $value, string $timezone, string $field): DateTimeImmutable
    {
        $format = 'Y-m-d\TH:i';
        $zone = new DateTimeZone($timezone);
        $local = DateTimeImmutable::createFromFormat('!'.$format, $value, $zone);
        if (! $local || $local->format($format) !== $value) {
            throw ValidationException::withMessages([$field => 'Escolha uma data e hora que existam neste fuso horário.']);
        }
        $wall = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC'))->getTimestamp();
        $transitions = $zone->getTransitions($wall - 86400, $wall + 86400);
        $offsets = array_unique(array_column($transitions ?: [], 'offset'));
        $matches = 0;
        foreach ($offsets as $offset) {
            $instant = (new DateTimeImmutable('@'.($wall - $offset)))->setTimezone($zone);
            $matches += (int) ($instant->format($format) === $value);
        }
        if ($matches > 1) {
            throw ValidationException::withMessages([$field => 'Este horário ocorre duas vezes neste fuso. Escolha outro horário.']);
        }

        return $local->setTimezone(new DateTimeZone('UTC'));
    }

    public static function month(?string $period, string $timezone): CarbonImmutable
    {
        return $period === null
            ? CarbonImmutable::now($timezone)->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', $period, $timezone);
    }
}
