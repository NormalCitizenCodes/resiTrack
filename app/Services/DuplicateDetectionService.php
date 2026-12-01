<?php

namespace App\Services;

use App\Models\DuplicateAlert;
use App\Models\Resident;
use Illuminate\Support\Carbon;

/**
 * Detects duplicate resident records and cross-barangay transfers.
 *
 * Matching runs across ALL barangays so a resident already registered elsewhere
 * (or who has transferred) is surfaced rather than silently duplicated. Matches
 * are ranked by a similarity score and recorded as duplicate_alerts for staff
 * to review and resolve.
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
        $matches = [];

        $base = Resident::query()->where('id', '!=', $resident->id);

        // Names are compared in PHP with Resident::foldName: the databases disagree about accents
        // and capitals, and each query below already narrows to a handful of people.
        $sameName = fn (Resident $other): bool => $other->hasSameNameAs($resident->first_name, $resident->last_name);
        $add = function (Resident $other, string $basis, float $score) use (&$matches): void {
            $matches[$other->id] ??= ['resident' => $other, 'basis' => $basis, 'score' => $score];
        };

        // 1. Strongest signal: the same PhilSys card number, however it was typed.
        if (($digits = Resident::philsysDigits($resident->philsys_card_no)) !== null) {
            (clone $base)->withPhilsys($digits)->get()
                ->each(fn (Resident $other) => $add($other, 'philsys', 1.0));
        }

        // 2. Same first + last name and date of birth.
        if ($resident->date_of_birth) {
            (clone $base)
                ->whereDate('date_of_birth', $resident->date_of_birth)
                ->get()
                ->filter($sameName)
                ->each(fn (Resident $other) => $add($other, 'name_dob', 0.9));
        }

        // 3. Same first + last name and same address / household.
        if ($resident->address || $resident->household_id) {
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
                ->filter($sameName)
                ->each(fn (Resident $other) => $add($other, 'name_address', 0.7));
        }

        return array_values($matches);
    }

    /**
     * Record an alert (idempotent on the unordered resident pair).
     */
    private function recordAlert(Resident $a, Resident $b, string $basis, float $score): bool
    {
        // Order the pair so the unique (id_1,id_2) constraint dedupes symmetric matches.
        $low = min($a->id, $b->id);
        $high = max($a->id, $b->id);

        $exists = DuplicateAlert::query()
            ->where('resident_id_1', $low)
            ->where('resident_id_2', $high)
            ->exists();

        if ($exists) {
            return false;
        }

        DuplicateAlert::create([
            'resident_id_1' => $low,
            'resident_id_2' => $high,
            'similarity_score' => $score,
            'match_basis' => $basis,
            'status' => 'pending',
            'detected_at' => Carbon::now(),
        ]);

        return true;
    }
}
