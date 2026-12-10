<?php

namespace App\Announcements;

enum AnnouncementKind: string
{
    case Notice = 'notice';
    case Guidance = 'guidance';

    public function label(): string
    {
        return match ($this) {
            self::Notice => 'Aviso',
            self::Guidance => 'Orientação',
        };
    }
}
