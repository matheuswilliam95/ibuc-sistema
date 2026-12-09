<?php

namespace App\Attendance;

final class AbsenceRulePreview
{
    public const VERSION = 'Proposta D05 · v1';

    public const SCENARIOS = [
        'mixed' => '2 faltas e 2 justificadas',
        'thresholds' => '3ª falta na lição 6, 4ª na 12',
        'pending' => '4 faltas e chamada pendente',
        'corrected' => 'Uma falta corrigida para presença',
    ];

    /** @return array<int, AttendanceStatus> Indexed by executed lesson number. */
    public function scenario(string $scenario): array
    {
        $present = AttendanceStatus::Present;
        $absent = AttendanceStatus::Absent;
        $excused = AttendanceStatus::Excused;
        $firstSix = match ($scenario) {
            'mixed' => [$absent, $absent, $excused, $excused, $present, $present],
            'thresholds' => [$absent, $present, $absent, $present, $present, $absent],
            'pending' => [$absent, $absent, AttendanceStatus::Unmarked, $absent, $absent, $present],
            'corrected' => [$absent, $present, $absent, $present, $present, $present],
        };

        $last = in_array($scenario, ['thresholds', 'corrected'], true) ? $absent : $present;

        return array_combine(range(1, 12), [...$firstSix, $present, $present, $present, $present, $present, $last]);
    }

    /**
     * Simulate one continuously enrolled fictitious student. A missing or unmarked lesson
     * keeps the applicable period pending. The caller supplies only eligible module lessons.
     *
     * @param  array<int, AttendanceStatus>  $lessons
     */
    public function evaluate(array $lessons, int $lessonCount, bool $byBlock, bool $alertExcused, bool $reviewExcused): array
    {
        $alerts = $checkpoints = [];
        $start = 1;
        $absent = $excused = $pending = 0;
        $last = min($lessonCount, $lessons === [] ? 0 : max(array_keys($lessons)));
        for ($number = 1; $number <= $last; $number++) {
            match ($lessons[$number] ?? AttendanceStatus::Unmarked) {
                AttendanceStatus::Present => null,
                AttendanceStatus::Absent => $absent++,
                AttendanceStatus::Excused => $excused++,
                AttendanceStatus::Unmarked => $pending++,
            };
            $alertCount = $absent + ($alertExcused ? $excused : 0);
            $reviewCount = $absent + ($reviewExcused ? $excused : 0);
            if ($pending === 0 && $alertCount >= 3 && ! isset($alerts[$start])) {
                $alerts[$start] = $number;
            }
            if ($number % 6 === 0 || $number === $lessonCount) {
                $checkpoints[] = compact('start', 'number', 'absent', 'excused', 'pending', 'alertCount', 'reviewCount') + [
                    'final' => $number === $lessonCount, 'review' => $pending === 0 && $reviewCount > 3,
                ];
                if ($byBlock) {
                    $start = $number + 1;
                    $absent = $excused = $pending = 0;
                }
            }
        }

        return compact('alerts', 'checkpoints');
    }
}
