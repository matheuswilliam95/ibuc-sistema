<?php

namespace App\Support;

final class FamilyIntakeFields
{
    public static function birthDate(string $input): string
    {
        return preg_replace('/\A([0-9]{2})(\/?)([0-9]{2})\2([0-9]{4})\z/', '$4-$3-$1', $input);
    }

    public static function phone(string $input): ?string
    {
        $compact = preg_replace('/[(). -]/', '', $input);
        $phone = match (true) {
            preg_match('/\A[1-9]\d{9,10}\z/', $compact) === 1 => '+55'.$compact,
            preg_match('/\A55[1-9]\d{9,10}\z/', $compact) === 1 => '+'.$compact,
            default => $compact,
        };
        $pattern = str_starts_with($phone, '+55') ? '/\A\+55[1-9]\d{9,10}\z/' : '/\A\+[1-9]\d{9,14}\z/';

        return preg_match($pattern, $phone) === 1 ? $phone : null;
    }
}
