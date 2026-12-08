<?php

namespace App\Accounts;

enum LinkPurpose: string
{
    case Invitation = 'invite';
    case Verification = 'verify';
    case PasswordReset = 'reset';

    public function minutes(): int
    {
        return match ($this) {
            self::Invitation => 48 * 60,
            self::Verification => 60,
            self::PasswordReset => 30,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Invitation => 'Convite para criar conta',
            self::Verification => 'Confirmação de e-mail',
            self::PasswordReset => 'Redefinição de senha',
        };
    }

    public function route(): string
    {
        return match ($this) {
            self::Invitation => 'accounts.invitation',
            self::Verification => 'accounts.verification',
            self::PasswordReset => 'accounts.reset',
        };
    }
}
