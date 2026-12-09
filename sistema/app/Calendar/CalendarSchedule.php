<?php

namespace App\Calendar;

use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CalendarSchedule
{
    public static function createOccurrences(CalendarEvent $event, SeriesFrequency $frequency, int $count, array $fields): void
    {
        if ($frequency !== SeriesFrequency::Once) {
            $event->series()->create(['frequency' => $frequency, 'occurrence_count' => $count]);
        }

        $first = self::wall($fields['starts_at']);
        $last = self::wall($fields['ends_at']);
        $days = (int) $first->startOfDay()->diffInDays($last->startOfDay());
        $rows = [];
        for ($offset = 0; $offset < $count; $offset++) {
            $date = $frequency->date($first, $offset);
            $rows[] = ['event_id' => $event->id, 'public_id' => (string) Str::uuid(), 'position' => $offset + 1]
                + self::interval($date, $date->addDays($days)->setTime($last->hour, $last->minute), $event->timezone);
        }
        self::withoutOverlaps($rows);
        CalendarOccurrence::insert($rows);
    }

    /** @param Collection<int, CalendarOccurrence> $targets */
    public static function editDates(CalendarOccurrence $anchor, Collection $targets, array $fields, string $timezone): array
    {
        $original = CarbonImmutable::parse($anchor->starts_at->setTimezone($timezone)->toDateString(), 'UTC');
        $start = self::wall($fields['starts_at']);
        $end = self::wall($fields['ends_at']);

        return $targets->mapWithKeys(function (CalendarOccurrence $occurrence) use ($original, $start, $end, $timezone) {
            $date = CarbonImmutable::parse($occurrence->starts_at->setTimezone($timezone)->toDateString(), 'UTC');
            $days = (int) $original->diffInDays($date);
            $times = self::interval($start->addDays($days), $end->addDays($days), $timezone);
            if (! CarbonImmutable::parse($times['starts_at'])->isFuture()) {
                throw ValidationException::withMessages(['starts_at' => 'Todas as datas alteradas precisam começar no futuro.']);
            }

            return [$occurrence->id => $times + ['previous_revision' => $occurrence->revision_id]];
        })->all();
    }

    public static function withoutOverlaps(array $intervals): void
    {
        usort($intervals, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);
        $previousEnd = null;
        foreach ($intervals as $interval) {
            if ($previousEnd !== null && $interval['starts_at'] < $previousEnd) {
                throw ValidationException::withMessages(['starts_at' => 'As datas desta série precisam ter horários sem sobreposição.']);
            }
            $previousEnd = $interval['ends_at'];
        }
    }

    private static function wall(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'UTC');
    }

    private static function interval(CarbonImmutable $start, CarbonImmutable $end, string $timezone): array
    {
        $starts = CalendarTime::instant($start->format('Y-m-d\TH:i'), $timezone, 'starts_at');
        $ends = CalendarTime::instant($end->format('Y-m-d\TH:i'), $timezone, 'ends_at');
        if ($ends <= $starts) {
            throw ValidationException::withMessages(['ends_at' => 'O fim precisa ser depois do início.']);
        }

        return ['starts_at' => $starts->format('Y-m-d H:i:sP'), 'ends_at' => $ends->format('Y-m-d H:i:sP')];
    }
}
