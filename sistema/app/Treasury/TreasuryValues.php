<?php

namespace App\Treasury;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TreasuryValues
{
    public static function cents(?string $value, string $field = 'amount'): ?int
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/^R\$\s*/u', '', trim($value));
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/D', $value)) {
            $value = str_replace('.', '', $value);
        }
        if (preg_match('/^(\d{1,10})(?:[,.](\d{1,2}))?$/D', $value, $parts)) {
            $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($cents > 0) {
                return $cents;
            }
        }

        throw ValidationException::withMessages([$field => 'Informe um valor em reais maior que zero, por exemplo 120,50.']);
    }

    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function money(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    public static function name(string $value): string
    {
        return Str::squish(Str::lower(Str::ascii($value)));
    }

    public static function taxId(?string $value, string $field = 'cnpj', bool $allowCpf = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = self::compactTaxId($value);
        if (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/D', $normalized) || ($allowCpf && preg_match('/^\d{11}$/D', $normalized))) {
            return $normalized;
        }

        throw ValidationException::withMessages([$field => $allowCpf ? 'Informe um CPF ou CNPJ completo.' : 'Informe um CNPJ completo.']);
    }

    public static function compactTaxId(string $value): string
    {
        return strtoupper(str_replace(['.', '/', '-', ' '], '', $value));
    }
}
