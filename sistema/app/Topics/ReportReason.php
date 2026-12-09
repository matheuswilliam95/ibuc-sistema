<?php

namespace App\Topics;

enum ReportReason: string
{
    case Privacy = 'privacy';
    case Conduct = 'conduct';
    case Inappropriate = 'inappropriate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Privacy => 'Exposição de dados pessoais',
            self::Conduct => 'Desrespeito',
            self::Inappropriate => 'Conteúdo inadequado',
            self::Other => 'Outro motivo',
        };
    }
}
