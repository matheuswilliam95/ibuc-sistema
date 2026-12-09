<?php

namespace App\Announcements;

enum Audience: string
{
    case Community = 'community';
    case Staff = 'staff';
    case Families = 'families';

    public function label(): string
    {
        return match ($this) {
            self::Community => 'Famílias e colaboradores',
            self::Staff => 'Colaboradores',
            self::Families => 'Famílias',
        };
    }
}
