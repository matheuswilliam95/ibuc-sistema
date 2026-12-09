<?php

namespace App\Attendance;

enum AttendanceStatus: string
{
    case Unmarked = 'unmarked';
    case Present = 'present';
    case Absent = 'absent';
    case Excused = 'excused';

    public function label(): string
    {
        return match ($this) {
            self::Unmarked => 'Não lançado',
            self::Present => 'Presente',
            self::Absent => 'Falta',
            self::Excused => 'Falta justificada',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unmarked => 'neutral',
            self::Present => 'success',
            self::Absent => 'danger',
            self::Excused => 'info',
        };
    }
}
