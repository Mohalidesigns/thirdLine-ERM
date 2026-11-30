<?php

namespace App\Support;

/**
 * A measured number with its unit, as a reader would write it.
 *
 * `unit_of_measure` is a free string holding machine codes as often as words
 * ("percentage", "per_10k_accounts"); the PDFs printed it as stored.
 */
final class MeasuredValue
{
    public static function format(int|float|string $value, ?string $unit): string
    {
        $number = number_format((float) $value, 2);
        $unit = trim(str_replace('_', ' ', (string) $unit));

        return match (strtolower($unit)) {
            '' => $number,
            '%', 'percent', 'percentage', 'pct' => $number.'%',
            default => $number.' '.$unit,
        };
    }
}
