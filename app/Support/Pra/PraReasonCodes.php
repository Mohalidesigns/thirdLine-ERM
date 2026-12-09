<?php

namespace App\Support\Pra;

use Illuminate\Validation\ValidationException;

/**
 * The reason-code vocabulary for returns, clarification requests and withdrawals
 * (ADR 0032 D5). Configured in `config/pra.php` under `reason_codes.*`.
 */
final class PraReasonCodes
{
    public const KINDS = ['return', 'clarification', 'withdrawal'];

    /** @return array<string, string> code => label */
    public static function options(string $kind): array
    {
        return (array) config("pra.reason_codes.{$kind}", []);
    }

    /** @return list<string> */
    public static function codes(string $kind): array
    {
        return array_map('strval', array_keys(self::options($kind)));
    }

    /**
     * The code, or a ValidationException on `reason_code` when it is missing or
     * not in the configured list.
     */
    public static function require(string $kind, ?string $code): string
    {
        $code = trim((string) $code);

        if ($code === '' || ! in_array($code, self::codes($kind), true)) {
            throw ValidationException::withMessages([
                'reason_code' => ['A valid reason code is required.'],
            ]);
        }

        return $code;
    }
}
