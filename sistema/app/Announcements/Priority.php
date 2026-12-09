<?php

namespace App\Announcements;

enum Priority: string
{
    case Info = 'info';
    case Important = 'important';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Informativo',
            self::Important => 'Importante',
            self::Critical => 'Crítico',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Info => 'info',
            self::Important => 'warning',
            self::Critical => 'danger',
        };
    }
}
