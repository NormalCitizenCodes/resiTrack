<?php

namespace App\Services;

use App\Models\DuplicateAlert;
use App\Models\Resident;
use Illuminate\Support\Carbon;

/**
 * Detects duplicate resident records and cross-barangay transfers.
 *
 * Matching runs across ALL barangays so a resident already registered elsewhere
 * (or who has transferred) is surfaced rather than silently duplicated. Each
 * pair is scored field by field by DuplicateScore, and the pairs that score
 * high enough are recorded as duplicate_alerts for staff to review and resolve.
 */
class DuplicateDetectionService
{
    /**
     * Scan for potential duplicates/transfers of the given resident and record alerts.
     *
     * @return int number of new alerts created
     */
    public function scan(Resident $resident): int
    {
        $candidates = $this->findCandidates($resident);
        $created = 0;

        foreach ($candidates as $match) {
            /** @var Resident $other */
            $other = $match['resident'];
            $basis = $match['basis'];
            $score = $match['score'];

            // Cross-barangay match is treated as a potential transfer, not a duplicate.
            if ($other->barangay_id !== $resident->barangay_id) {
                $basis = 'cross_barangay_transfer';
            }

            if ($this->recordAlert($resident, $other, $basis, $score)) {
                $created++;
            }
        }

        if ($created > 0) {
            $resident->is_duplicate_flagged = true;
            $resident->saveQuietly();
        }

        return $created;
    }

    /**
     * @return array<int, array{resident: Resident, basis: string, score: float}>
     */
    private function findCandidates(Resident $resident): array
    {
        $base = Resident::query()->where('id', '!=', $resident->id);

        // Nobody is compared with the whole city. These three queries pick the few records worth a
        // look (the "blocking" step of record linkage); DuplicateScore then compares each one field
        // by field. Names are compared there, in PHP, because the databases disagree about accents
        // and capitals.
        $pool = collect();

        // 1. The same PhilSys card number, however it was typed.
        if (($digits = Resident::philsysDigits($resident->philsys_card_no)) !== null) {
            $pool = $pool->concat((clone $base)->withPhilsys($digits)->get());
        }

        // 2. The same date of birth.
        if ($resident->date_of_birth) {
            $pool = $pool->concat((clone $base)->whereDate('date_of_birth', $resident->date_of_birth)->get());
        }

        // 3. The same household or address, where a mistyped birth date would otherwise hide a double.
        if ($resident->address || $resident->household_id) {
            $pool = $pool->concat(
                (clone $base)
                    ->where(function ($q) use ($resident) {
                        if ($resident->household_id) {
                            $q->where('household_id', $resident->household_id);
                        }
                        if ($resident->address) {
                            $q->orWhere('address', $resident->address)
                                ->orWhereRaw('LOWER(TRIM(address)) = ?', [strtolower(trim($resident->address))]);
                        }
                    })
                    ->get()
            );
        }

        $matches = [];

        foreach ($pool->unique('id') as $other) {
            $match = DuplicateScore::compare($resident, $other);

            if ($match['alert']) {
                $matches[] = ['resident' => $other, 'basis' => $match['basis'], 'score' => $match['score']];
            }
        }

        return $matches;
    }

    /**
     * Record an alert (idempotent on the unordered resident pair).
     */
    private function recordAlert(Resident $a, Resident $b, string $basis, float $score): bool
    {
        // Order the pair so the unique (id_1,id_2) constraint dedupes symmetric matches.
        $low = min($a->id, $b->id);
        $high = max($a->id, $b->id);

        // "Insert unless the pair is already there", in one statement: two saves of the same pair at
        // the same moment (the live site answers several requests at once) then make one alert, and
        // the second save carries on instead of failing on the unique pair.
        $now = Carbon::now();

        return DuplicateAlert::query()->insertOrIgnore([
            'resident_id_1' => $low,
            'resident_id_2' => $high,
            'similarity_score' => $score,
            'match_basis' => $basis,
            'status' => 'pending',
            'detected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]) > 0;
    }
}
