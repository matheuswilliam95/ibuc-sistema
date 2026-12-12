<?php

namespace App\Calendar;

use App\Models\CalendarOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class CalendarPeriod
{
    public const MODES = ['monthly' => 'Mensal', 'quarterly' => 'Trimestral', 'yearly' => 'Anual'];

    public CarbonImmutable $startsAt;

    public CarbonImmutable $endsAt;

    public function __construct(public CarbonImmutable $month, public string $mode)
    {
        $first = match ($mode) {
            'yearly' => $month->startOfYear(),
            'quarterly' => $month->subMonth()->startOfMonth(),
            default => $month,
        };
        $after = match ($mode) {
            'yearly' => $month->addYear()->startOfYear(),
            'quarterly' => $month->addMonths(2)->startOfMonth(),
            default => $month->addMonth()->startOfMonth(),
        };
        $this->startsAt = $first->year < 1000 ? $month : $first;
        $this->endsAt = $after->year > 9999 ? $after->startOfYear() : $after;
    }

    public function months(): array
    {
        $months = [];
        for ($month = $this->startsAt; $month < $this->endsAt; $month = $month->addMonth()->startOfMonth()) {
            $months[] = $month;
        }

        return $months;
    }

    public function label(): string
    {
        if ($this->mode === 'yearly') {
            return $this->month->format('Y');
        }
        if ($this->mode === 'monthly') {
            return Str::ucfirst($this->month->locale('pt_BR')->translatedFormat('F \d\e Y'));
        }

        $last = $this->endsAt->subMonth();
        $firstFormat = $this->startsAt->year === $last->year ? 'F' : 'F \d\e Y';

        return Str::ucfirst($this->startsAt->locale('pt_BR')->translatedFormat($firstFormat))
            .' a '.$last->locale('pt_BR')->translatedFormat('F \d\e Y');
    }

    public function adjacentMonth(int $direction): ?string
    {
        $month = $this->mode === 'yearly' ? $this->month->addYears($direction) : $this->month->addMonths($direction);

        return $month->year >= 1000 && $month->year <= 9999 ? $month->format('Y-m') : null;
    }

    /** @param iterable<CalendarOccurrence> $occurrences */
    public function dailyCounts(iterable $occurrences): array
    {
        $timezone = $this->month->timezone;
        $changes = [];
        foreach ($occurrences as $occurrence) {
            $first = max($this->startsAt, $occurrence->starts_at->setTimezone($timezone))->toDateString();
            $after = min($this->endsAt, $occurrence->ends_at->setTimezone($timezone))
                ->subMicrosecond()->startOfDay()->addDay()->toDateString();
            $changes[$first] = ($changes[$first] ?? 0) + 1;
            $changes[$after] = ($changes[$after] ?? 0) - 1;
        }

        // Apply changes at the boundaries so long events do not need a copy for each day.
        $counts = [];
        $total = 0;
        for ($day = $this->startsAt; $day < $this->endsAt; $day = $day->addDay()->startOfDay()) {
            $key = $day->toDateString();
            $total += $changes[$key] ?? 0;
            $counts[$key] = $total;
        }

        return $counts;
    }
}
