<?php

namespace App\Announcements;

enum PhoneOutcome: string
{
    case NoContact = 'no_contact';
    case MessageLeft = 'message_left';
    case GuidanceGiven = 'guidance_given';
    case AwarenessDeclared = 'awareness_declared';

    public function label(): string
    {
        return match ($this) {
            self::NoContact => 'Sem contato',
            self::MessageLeft => 'Mensagem deixada',
            self::GuidanceGiven => 'Orientação transmitida',
            self::AwarenessDeclared => 'Ciência assistida declarada',
        };
    }
}
