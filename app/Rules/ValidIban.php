<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidIban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', (string) $value));

        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) || ! self::checksumMatches($iban)) {
            $fail('Toto nie je platný IBAN.');
        }
    }

    private static function checksumMatches(string $iban): bool
    {
        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $digits = preg_replace_callback('/[A-Z]/', fn (array $m): string => (string) (ord($m[0]) - 55), $rearranged);

        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }
}
