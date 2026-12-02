<?php

namespace App\Support;

/**
 * How alike two names are, from 0 (nothing in common) to 1 (the same).
 *
 * This is the Jaro-Winkler comparator, made for matching the names of people in census records
 * where the same person is often typed two ways (Jaro, 1989; Winkler, 1990). It counts the letters
 * the two names share in roughly the same position, takes a little off for swapped letters, and
 * gives a little back when the names start the same way, because typing mistakes are rarer at the
 * start of a name.
 */
class JaroWinkler
{
    /** Winkler's settings: the first 4 letters count, 0.1 each, and only for names already alike. */
    private const PREFIX_LETTERS = 4;

    private const PREFIX_SCALE = 0.1;

    private const BOOST_ABOVE = 0.7;

    public static function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return $a === '' ? 0.0 : 1.0;
        }

        $jaro = self::jaro($a, $b);

        if ($jaro <= self::BOOST_ABOVE) {
            return $jaro;
        }

        $prefix = 0;
        $limit = min(self::PREFIX_LETTERS, strlen($a), strlen($b));

        while ($prefix < $limit && $a[$prefix] === $b[$prefix]) {
            $prefix++;
        }

        return $jaro + $prefix * self::PREFIX_SCALE * (1 - $jaro);
    }

    private static function jaro(string $a, string $b): float
    {
        $lengthA = strlen($a);
        $lengthB = strlen($b);

        if ($lengthA === 0 || $lengthB === 0) {
            return 0.0;
        }

        // A letter matches only one that sits close to the same place in the other name.
        $reach = max(0, intdiv(max($lengthA, $lengthB), 2) - 1);
        $usedA = array_fill(0, $lengthA, false);
        $usedB = array_fill(0, $lengthB, false);
        $matches = 0;

        for ($i = 0; $i < $lengthA; $i++) {
            $last = min($lengthB - 1, $i + $reach);

            for ($j = max(0, $i - $reach); $j <= $last; $j++) {
                if (! $usedB[$j] && $a[$i] === $b[$j]) {
                    $usedA[$i] = $usedB[$j] = true;
                    $matches++;

                    break;
                }
            }
        }

        if ($matches === 0) {
            return 0.0;
        }

        // Matched letters that come in a different order are swaps; two of them make one.
        $outOfOrder = 0;
        $j = 0;

        for ($i = 0; $i < $lengthA; $i++) {
            if (! $usedA[$i]) {
                continue;
            }

            while (! $usedB[$j]) {
                $j++;
            }

            if ($a[$i] !== $b[$j]) {
                $outOfOrder++;
            }

            $j++;
        }

        return ($matches / $lengthA + $matches / $lengthB + ($matches - $outOfOrder / 2) / $matches) / 3;
    }
}
