<?php

namespace App\Services;

use App\Models\Resident;
use App\Support\JaroWinkler;

/**
 * How likely two resident records are the same person, worked out field by field.
 *
 * The method is record linkage (Fellegi and Sunter, 1969; Christen, 2012): compare each field,
 * give each field a weight for how well it tells people apart, add the weights up, and sort the
 * pair into "likely", "possible" or "not a match", with a person reviewing what the system finds.
 * Each field is the same (full points), close (half) or different (none). A field that is blank on
 * either record is left out, so it counts neither for nor against. The score is the points earned
 * out of the points of the fields that were compared.
 *
 * Names are compared with the Jaro-Winkler measure (Winkler, 1990), so Jon and John, or Reyes and
 * Reyez, count as close. The weights follow how rarely two different people agree on a field by
 * chance: a birth date almost never, a name sometimes, sex half the time.
 */
class DuplicateScore
{
    /** At this score staff are asked to look at the pair. */
    public const ALERT_AT = 0.70;

    /** At this score the pair is called a likely duplicate, below it a possible one. */
    public const LIKELY_AT = 0.80;

    /** Two names this alike (Jaro-Winkler) are one name typed two ways. */
    public const CLOSE_NAME = 0.90;

    /** The most points each field can give. */
    public const WEIGHTS = [
        'first_name' => 20,
        'last_name' => 20,
        'middle_name' => 10,
        'date_of_birth' => 30,
        'sex' => 5,
        'address' => 15,
        'philsys' => 40,
    ];

    private const HALF = 0.5;

    /**
     * @return array{
     *     score: float,
     *     level: string,
     *     alert: bool,
     *     basis: string,
     *     points: float,
     *     possible: int,
     *     fields: list<array{field: string, state: string, similarity: float|null, points: float, max: int}>
     * }
     */
    public static function compare(Resident $a, Resident $b): array
    {
        $sex = self::sex($a, $b);
        $first = self::name($a->first_name, $b->first_name);
        $last = self::name($a->last_name, $b->last_name);

        // Mario and Maria, Juan and Juana, Jose and Josefa: one letter apart, and two different
        // people when one is male and the other female. A close first name needs the same sex.
        if ($first[0] === 'close' && $sex === 'different') {
            $first = ['different', $first[1]];
        }

        $states = [
            'first_name' => $first,
            'last_name' => $last,
            'middle_name' => self::middleName($a->getAttribute('middle_name'), $b->getAttribute('middle_name')),
            'date_of_birth' => [self::birthDate($a, $b), null],
            'sex' => [$sex, null],
            'address' => [self::address($a, $b), null],
            'philsys' => [self::philsys($a, $b), null],
        ];

        $fields = [];
        $points = 0.0;
        $possible = 0;

        foreach ($states as $field => [$state, $similarity]) {
            $max = self::WEIGHTS[$field];
            $compared = in_array($state, ['same', 'close', 'different'], true);
            $earned = match ($state) {
                'same' => (float) $max,
                'close' => $max * self::HALF,
                default => 0.0,
            };

            if ($compared) {
                $points += $earned;
                $possible += $max;
            }

            $fields[] = [
                'field' => $field,
                'state' => $state,
                'similarity' => $similarity === null ? null : round($similarity, 2),
                'points' => $earned,
                'max' => $max,
            ];
        }

        $sameId = $states['philsys'][0] === 'same';
        $namesAlike = $first[0] !== 'different' && $last[0] !== 'different';

        // One PhilSys number on two records is settled by the number alone.
        $score = $sameId ? 1.0 : ($possible > 0 ? round($points / $possible, 2) : 0.0);
        $alert = $sameId || ($namesAlike && $score >= self::ALERT_AT);

        return [
            'score' => $score,
            'level' => match (true) {
                $sameId => 'same_id',
                ! $alert => 'unlikely',
                $score >= self::LIKELY_AT => 'likely',
                default => 'possible',
            },
            'alert' => $alert,
            'basis' => match (true) {
                $sameId => 'philsys',
                $states['date_of_birth'][0] === 'same' => 'name_dob',
                default => 'name_address',
            },
            'points' => $points,
            'possible' => $possible,
            'fields' => $fields,
        ];
    }

    /**
     * The same name, a close one, or a different one, with how alike the two are.
     *
     * @return array{string, float|null}
     */
    private static function name(?string $a, ?string $b): array
    {
        $a = Resident::foldName($a);
        $b = Resident::foldName($b);

        if ($a === '' || $b === '') {
            return ['blank', null];
        }

        if ($a === $b) {
            return ['same', 1.0];
        }

        $similarity = JaroWinkler::similarity($a, $b);
        $lengths = [strlen($a), strlen($b)];

        // A typing slip changes a letter or two. Peña and Penafiel start alike but are two names.
        $typedTwoWays = round($similarity, 3) >= self::CLOSE_NAME && abs($lengths[0] - $lengths[1]) <= 2;
        // One letter off in a short name scores low on its own: Cruz and Crus, Mark and Marc.
        $oneLetterOff = min($lengths) >= 4 && levenshtein($a, $b) === 1;
        // Maria on one record and Maria Luisa on the other: a second given name left out.
        $partOfTheOther = array_diff(explode(' ', $a), explode(' ', $b)) === [] || array_diff(explode(' ', $b), explode(' ', $a)) === [];

        return [$typedTwoWays || $oneLetterOff || $partOfTheOther ? 'close' : 'different', $similarity];
    }

    /**
     * Like a name, and an initial counts as close to the name it starts (D. and Dela Cruz).
     *
     * @return array{string, float|null}
     */
    private static function middleName(mixed $a, mixed $b): array
    {
        $foldedA = Resident::foldName(self::text($a));
        $foldedB = Resident::foldName(self::text($b));
        $result = self::name($foldedA, $foldedB);

        if ($result[0] === 'different' && (strlen($foldedA) === 1 || strlen($foldedB) === 1) && $foldedA[0] === $foldedB[0]) {
            return ['close', $result[1]];
        }

        return $result;
    }

    /** Close when only the day, the month or the year differs, or the day and month were swapped. */
    private static function birthDate(Resident $a, Resident $b): string
    {
        if ($a->date_of_birth === null || $b->date_of_birth === null) {
            return 'blank';
        }

        $one = [$a->date_of_birth->year, $a->date_of_birth->month, $a->date_of_birth->day];
        $two = [$b->date_of_birth->year, $b->date_of_birth->month, $b->date_of_birth->day];

        if ($one === $two) {
            return 'same';
        }

        $partsThatDiffer = count(array_diff_assoc($one, $two));
        $swapped = $one[0] === $two[0] && $one[1] === $two[2] && $one[2] === $two[1];

        return $partsThatDiffer === 1 || $swapped ? 'close' : 'different';
    }

    private static function sex(Resident $a, Resident $b): string
    {
        $one = self::text($a->getAttribute('sex'));
        $two = self::text($b->getAttribute('sex'));

        if ($one === '' || $two === '') {
            return 'blank';
        }

        return $one === $two ? 'same' : 'different';
    }

    /**
     * The same household or the same typed address. Records of two barangays are not compared on
     * this: a person who moved has a new address by definition, and that is the case to catch.
     */
    private static function address(Resident $a, Resident $b): string
    {
        if ($a->barangay_id !== $b->barangay_id) {
            return 'not_compared';
        }

        $houseA = $a->getAttribute('household_id');
        $houseB = $b->getAttribute('household_id');
        $textA = Resident::foldName(self::text($a->getAttribute('address')));
        $textB = Resident::foldName(self::text($b->getAttribute('address')));

        if (($houseA !== null && $houseA === $houseB) || ($textA !== '' && $textA === $textB)) {
            return 'same';
        }

        if (($houseA !== null && $houseB !== null) || ($textA !== '' && $textB !== '')) {
            return 'different';
        }

        return 'blank';
    }

    /** Two different PhilSys numbers are strong evidence of two people, so they count against. */
    private static function philsys(Resident $a, Resident $b): string
    {
        $one = Resident::philsysDigits($a->philsys_card_no);
        $two = Resident::philsysDigits($b->philsys_card_no);

        if ($one === null || $two === null) {
            return 'blank';
        }

        return $one === $two ? 'same' : 'different';
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
