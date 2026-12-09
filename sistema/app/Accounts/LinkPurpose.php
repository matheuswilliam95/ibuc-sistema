<?php

namespace App\Accounts;

enum LinkPurpose: string
{
    case Invitation = 'invite';
    case StaffInvitation = 'staff';
    case Verification = 'verify';
    case PasswordReset = 'reset';

    public function minutes(): int
    {
        return match ($this) {
            self::Invitation, self::StaffInvitation => 48 * 60,
            self::Verification => 60,
            self::PasswordReset => 30,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Invitation => 'Convite para criar conta',
            self::StaffInvitation => 'Convite para colaborar no IBUC',
            self::Verification => 'Confirmação de e-mail',
            self::PasswordReset => 'Redefinição de senha',
        };
    }

    public function route(): string
    {
        return match ($this) {
            self::Invitation => 'accounts.invitation',
            self::StaffInvitation => 'accounts.staff-invitation',
            self::Verification => 'accounts.verification',
            self::PasswordReset => 'accounts.reset',
        };
    }
}
