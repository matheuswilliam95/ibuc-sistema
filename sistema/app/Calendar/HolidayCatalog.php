<?php

namespace App\Calendar;

use App\Models\CalendarMunicipality;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use UnexpectedValueException;

final class HolidayCatalog
{
    public function sync(): int
    {
        $count = Cache::lock('calendar:holiday-catalog:sync', 120)->get(function (): int {
            $catalog = [];
            foreach (['national', 'state', 'municipal'] as $scope) {
                $catalog += $this->download($scope);
            }

            $syncedAt = now();
            $rows = [];
            foreach ($catalog as $key => $rules) {
                $rows[] = ['location_key' => (string) $key, 'rules' => json_encode(array_values($rules), JSON_THROW_ON_ERROR), 'synced_at' => $syncedAt];
            }
            DB::transaction(function () use ($rows): void {
                DB::table('calendar_holiday_catalog')->delete();
                foreach (array_chunk($rows, 250) as $chunk) {
                    DB::table('calendar_holiday_catalog')->insert($chunk);
                }
            });

            return count($rows);
        });

        if ($count === false) {
            throw new RuntimeException('O catálogo de feriados já está sendo atualizado.');
        }

        return $count;
    }

    public function forPeriod(CalendarPeriod $period, array $regionIds): array
    {
        $areas = ['BR' => 'Nacional'];
        $municipalities = CalendarMunicipality::whereIn('region_id', $regionIds)->orderBy('name')->orderBy('id')->get();
        foreach ($municipalities as $municipality) {
            $areas[$municipality->uf] = 'Estadual · '.$municipality->uf;
        }
        foreach ($municipalities as $municipality) {
            $areas[$municipality->ibge_code] = 'Municipal · '.$municipality->name.'/'.$municipality->uf;
        }

        $catalog = DB::table('calendar_holiday_catalog')->whereIn('location_key', array_map('strval', array_keys($areas)))
            ->pluck('rules', 'location_key');
        $first = $period->startsAt->toDateString();
        $lastDay = $period->endsAt->subDay();
        $last = $lastDay->toDateString();
        $holidays = [];
        foreach ($areas as $location => $label) {
            $rules = json_decode($catalog->get($location, '[]'), true, flags: JSON_THROW_ON_ERROR);
            for ($year = $period->startsAt->year; $year <= $lastDay->year; $year++) {
                $dates = $this->dates($rules, $year, config("calendar_holidays.confirmed_dates.{$location}.{$year}", []));
                foreach ($dates as $date => $items) {
                    if ($date >= $first && $date <= $last) {
                        foreach ($items as $item) {
                            $holidays[$date][] = $item + ['area' => $label];
                        }
                    }
                }
            }
        }
        ksort($holidays);

        return ['holidaysByDay' => $holidays, 'holidayCatalogReady' => $catalog->has('BR')];
    }

    private function download(string $scope): array
    {
        $base = config('calendar_holidays.data_url');
        $payload = Http::acceptJson()->connectTimeout(4)->timeout(14)
            ->get("{$base}/holidays-{$scope}.json")->throw()->json();
        if (! is_array($payload) || ! array_is_list($payload)) {
            throw new UnexpectedValueException("O catálogo de feriados ({$scope}) tem um formato inválido.");
        }

        $groups = [];
        foreach ($payload as $item) {
            if (! is_array($item) || ($item['scope'] ?? null) !== $scope || ($item['kind'] ?? null) !== 'feriado') {
                continue;
            }
            $name = $item['name'] ?? '';
            $rule = $item['rule'] ?? '';
            $uf = $item['uf'] ?? '';
            $code = filter_var($item['ibge'] ?? null, FILTER_VALIDATE_INT);
            $key = match ($scope) {
                'national' => 'BR',
                'state' => is_string($uf) && isset(IbgeMunicipalities::STATES[$uf]) ? $uf : null,
                'municipal' => $code >= 1000000 && $code <= 9999999 ? (string) $code : null,
            };
            if ($key === null || ! is_string($name) || trim($name) === '' || ! is_string($rule) || ! $this->validRule($rule)) {
                continue;
            }
            $name = mb_substr(trim($name), 0, 180);
            $groups[$key][$rule.'|'.$name] = [
                'name' => $name, 'rule' => $rule, 'verified' => ($item['status'] ?? '') === 'verified',
                'from' => $this->validDate($item['validFrom'] ?? null),
                'until' => $this->validDate($item['validTo'] ?? null),
            ];
        }
        if ($groups === []) {
            throw new UnexpectedValueException("O catálogo de feriados ({$scope}) não retornou datas válidas.");
        }

        return $groups;
    }

    private function dates(array $rules, int $year, array $confirmed): array
    {
        $dates = [];
        foreach ($rules as $item) {
            $date = $this->dateFor($item['rule'], $year);
            if ($date && ($item['from'] === null || $date >= $item['from']) && ($item['until'] === null || $date <= $item['until'])) {
                $dates[$date][] = ['name' => $item['name'], 'verified' => $item['verified'], 'source' => null];
            }
        }
        foreach ($confirmed['dates'] ?? [] as $monthDay => $name) {
            $dates["{$year}-{$monthDay}"] = [['name' => $name, 'verified' => true, 'source' => $confirmed['source']]];
        }

        return $dates;
    }

    private function validRule(string $rule): bool
    {
        if (preg_match('/\Afixed:([0-9]{2})-([0-9]{2})\z/', $rule, $parts)) {
            return checkdate((int) $parts[1], (int) $parts[2], 2000);
        }

        return preg_match('/\Aeaster:[+-]?[0-9]{1,2}\z/', $rule) === 1;
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private function dateFor(string $rule, int $year): ?string
    {
        [$kind, $value] = explode(':', $rule, 2);
        if ($kind === 'fixed') {
            [$month, $day] = array_map('intval', explode('-', $value));

            return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        return $this->easter($year)->addDays((int) $value)->toDateString();
    }

    private function easter(int $year): CarbonImmutable
    {
        // Gregorian computus (Meeus/Jones/Butcher).
        $cycle = $year % 19;
        $century = intdiv($year, 100);
        $inCentury = $year % 100;
        $lunarCorrection = intdiv($century - intdiv($century + 8, 25) + 1, 3);
        $moon = (19 * $cycle + $century - intdiv($century, 4) - $lunarCorrection + 15) % 30;
        $sunday = (32 + 2 * ($century % 4) + 2 * intdiv($inCentury, 4) - $moon - ($inCentury % 4)) % 7;
        $correction = intdiv($cycle + 11 * $moon + 22 * $sunday, 451);
        $date = $moon + $sunday - 7 * $correction + 114;

        return CarbonImmutable::createMidnightDate($year, intdiv($date, 31), ($date % 31) + 1, 'UTC');
    }
}
