<?php

namespace App\Topics;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class NoPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/(?<![0-9])(?:\+55[ \t.-]*)?(?:(?:\([1-9][0-9]\)|[1-9][0-9])[ \t.-]*)?(?:9[0-9]{4}|[2-9][0-9]{3})[ \t.-]*[0-9]{4}(?![0-9])/u', $value)) {
            $fail('Remova o número de telefone deste campo.');
        }
    }
}
