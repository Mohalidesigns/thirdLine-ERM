<?php

namespace App\Support;

/**
 * Naira amounts for a headline tile, where the exact figure does not fit.
 *
 * A bank's gross loss in full ("₦1,820,800,000.00") is wider than a quarter of
 * an A4 page at headline size, and pushed the other tiles out of line. The
 * tile shows the short form and prints the exact amount beneath it — the short
 * form is never the only figure on the page.
 */
final class NairaFigure
{
    public static function exact(int|float|string|null $kobo): string
    {
        return Money::of((int) $kobo, 'NGN')->format();
    }

    /** ₦1.82bn, ₦45.30m; below a million, the exact amount. */
    public static function headline(int|float|string|null $kobo): string
    {
        $naira = ((int) $kobo) / 100;
        $size = abs($naira);

        if ($size < 1e6) {
            return self::exact($kobo);
        }

        // Chosen on the rounded value, so ₦999,999,999 reads ₦1.00bn and
        // never ₦1,000.00m.
        foreach ([['tn', 1e12], ['bn', 1e9], ['m', 1e6]] as [$unit, $scale]) {
            if (round($size / $scale, 2) >= 1) {
                return ($naira < 0 ? '-' : '').'₦'.number_format($size / $scale, 2).$unit;
            }
        }

        return self::exact($kobo);
    }

    /** Whether headline() dropped anything the reader should also be shown. */
    public static function isAbbreviated(int|float|string|null $kobo): bool
    {
        return self::headline($kobo) !== self::exact($kobo);
    }
}
