<?php

namespace App\Organization;

use App\Models\AccessAssignment;

enum ResponsibilityArea: int
{
    case Directorate = 1;
    case Secretariat = 2;
    case Media = 3;
    case Sponsorship = 4;
    case Door = 5;
    case Assistants = 6;
    case Treasury = 7;
    case Events = 8;
    case Assets = 9;
    case Canteen = 10;
    case Pedagogy = 11;
    case Teachers = 12;

    public function label(): string
    {
        return match ($this) {
            self::Directorate => 'Diretoria do Núcleo',
            self::Secretariat => 'Secretaria',
            self::Media => 'Marketing e Mídia',
            self::Sponsorship => 'Patrocínio',
            self::Door => 'Porteiros',
            self::Assistants => 'Assistentes',
            self::Treasury => 'Tesouraria',
            self::Events => 'Eventos',
            self::Assets => 'Patrimônio',
            self::Canteen => 'Cantina',
            self::Pedagogy => 'Coordenação Pedagógica',
            self::Teachers => 'Professores',
        };
    }

    public function branch(): self
    {
        return match ($this) {
            self::Pedagogy, self::Teachers => self::Pedagogy,
            default => self::Directorate,
        };
    }

    public function operationalRole(): ?string
    {
        return match ($this) {
            self::Directorate => 'local_director',
            self::Secretariat => 'secretary',
            self::Pedagogy => 'coordinator',
            self::Teachers => 'teacher',
            default => null,
        };
    }

    public function usesClassrooms(): bool
    {
        return $this === self::Teachers || $this === self::Pedagogy;
    }

    public function canManage(AccessAssignment $binding): bool
    {
        return $binding->role === 'regional_director' || ($binding->role === 'local_director' && $this !== self::Directorate);
    }
}
