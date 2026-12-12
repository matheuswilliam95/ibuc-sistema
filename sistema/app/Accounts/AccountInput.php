<?php

namespace App\Accounts;

use Closure;
use Illuminate\Validation\Rules\Password;

final class AccountInput
{
    public const MIN_PASSWORD_LENGTH = 8;

    public static function email(mixed $email): string
    {
        return is_string($email) ? strtolower(trim($email)) : '';
    }

    public static function loginEmailRules(): array
    {
        return ['required', 'string', 'max:254', 'email:rfc'];
    }

    public static function emailRules(): array
    {
        return [...self::loginEmailRules(), 'ends_with:@example.invalid'];
    }

    public static function passwordRules(): array
    {
        return [
            'required', 'string', 'confirmed', Password::min(self::MIN_PASSWORD_LENGTH),
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Use uma senha de até 72 bytes.');
                }
            },
        ];
    }
}
