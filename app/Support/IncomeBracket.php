<?php

namespace App\Support;

/**
 * Monthly income is asked as a range, not an exact amount: people rarely know the exact figure,
 * a range feels less intrusive, and no rule or report needs more. The `monthly_income` column
 * keeps the amount where the chosen range starts (0, 5000, 10000, ...), so records typed as exact
 * amounts before the ranges existed still fall into the right range. Always show the range
 * (`label`), never the stored number, which would look like an exact income.
 *
 * The same list is in resources/js/lib/income.ts; change both together.
 */
final class IncomeBracket
{
    /** Where each range starts => how it reads. */
    public const BRACKETS = [
        0 => 'Below ₱5,000',
        5000 => '₱5,000 to ₱9,999',
        10000 => '₱10,000 to ₱19,999',
        20000 => '₱20,000 to ₱29,999',
        30000 => '₱30,000 to ₱49,999',
        50000 => '₱50,000 and above',
    ];

    /** The start of the range an amount falls in, or null when no income was given. */
    public static function floorOf(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || ! is_numeric($amount)) {
            return null;
        }

        $floor = 0;

        foreach (array_keys(self::BRACKETS) as $start) {
            if ((float) $amount >= $start) {
                $floor = $start;
            }
        }

        return $floor;
    }

    public static function label(mixed $amount): ?string
    {
        $floor = self::floorOf($amount);

        return $floor === null ? null : self::BRACKETS[$floor];
    }
}
