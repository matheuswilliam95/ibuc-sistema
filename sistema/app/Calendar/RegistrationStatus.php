<?php

namespace App\Calendar;

enum RegistrationStatus: string
{
    case Confirmed = 'confirmed';
    case Waiting = 'waiting';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmada',
            self::Waiting => 'Na lista de espera',
            self::Cancelled => 'Cancelada pelo evento',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Confirmed => 'success',
            self::Waiting => 'warning',
            self::Cancelled => 'danger',
        };
    }
}
