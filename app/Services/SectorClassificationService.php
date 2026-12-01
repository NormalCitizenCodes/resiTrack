<?php

namespace App\Services;

use App\Models\Resident;
use App\Models\SectorCriteria;
use App\Models\VulnerabilitySector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rule-based compound-vulnerability classification.
 *
 * Each vulnerability sector owns a set of criteria (sector_criteria). A resident
 * belongs to a sector when ALL of that sector's criteria evaluate to true against
 * the resident's attributes. A resident may belong to several sectors at once
 * (compound vulnerability), which is the core analytical contribution of resiTrack.
 */
class SectorClassificationService
{
    /**
     * Map of sector code => resident boolean flag kept in sync with membership.
     */
    private const FLAG_MAP = [
        'SENIOR' => 'is_senior_citizen',
        'PWD' => 'is_pwd',
        'OSY' => 'is_osy',
        'SOLO_PARENT' => 'is_solo_parent',
        'PREGNANT' => 'is_pregnant',
    ];

    /**
     * Human-readable labels for criteria fields, used by explain().
     */
    private const FIELD_LABELS = [
        'is_pwd' => 'PWD status',
        'is_solo_parent' => 'Solo parent status',
        'is_pregnant' => 'Pregnancy status',
        'education_status' => 'School enrollment status',
        'employment_status' => 'Employment status',
    ];

    /** @var Collection<int|string, VulnerabilitySector>|null */
    private ?Collection $sectorsByCode = null;

    /** How a "yes" reads to the resident, instead of "PWD status is marked yes". */
    private const YES_PHRASES = [
        'is_pwd' => 'Registered as a person with disability',
        'is_solo_parent' => 'Registered as a solo parent',
    ];

    /** How a stored value reads, instead of the code saved in the database. */
    private const VALUE_PHRASES = [
        'education_status' => ['not_enrolled' => 'Not enrolled in school', 'enrolled' => 'Enrolled in school'],
    ];

    /**
     * Classify a resident, sync the resident_sectors pivot and boolean flags.
     *
     * A tag the rules newly match starts as eligible and waits for staff to verify it, unless
     * $verifiedBy is given: data a staff member entered themselves (the in-person form, a staff
     * edit) is verified by that person. A tag the resident already had keeps its verification,
     * and a tag they no longer match is removed, verified or not.
     *
     * @return array<int, string> the sector codes the resident now belongs to (verified or eligible)
     */
    public function classify(Resident $resident, ?int $verifiedBy = null, bool $verify = false): array
    {
        $matched = $this->matchingSectors($resident);
        $existing = $resident->sectorTags()->pluck('vulnerability_sectors.id')->all();
        $verify = $verify || $verifiedBy !== null;

        $now = Carbon::now();
        $resident->sectorTags()->sync(
            $matched->mapWithKeys(fn (VulnerabilitySector $sector) => [
                $sector->id => ['assigned_at' => $now]
                    + ($verify && ! in_array($sector->id, $existing, true) ? ['verified_at' => $now, 'verified_by' => $verifiedBy] : []),
            ])->all()
        );
        $matchedCodes = $matched->pluck('code')->all();

        // Keep the denormalised boolean flags aligned with sector membership.
        foreach (self::FLAG_MAP as $code => $flag) {
            $resident->{$flag} = in_array($code, $matchedCodes, true);
        }
        $resident->saveQuietly();

        return $matchedCodes;
    }

    /**
     * Birthdays change sectors with nobody saving the record: someone past 24 is no longer an
     * out-of-school youth, and someone who turned 60 becomes an eligible senior. Finds the active
     * residents whose age no longer agrees with their tags and classifies them again: a tag they
     * outgrew goes (a program already approved stays), a new one starts as eligible and waits for
     * staff. Run once a day.
     *
     * @return int how many residents changed
     */
    public function refreshForAge(): int
    {
        $changed = 0;

        foreach (VulnerabilitySector::with('criteria')->get() as $sector) {
            $oldest = $sector->criteria->where('criteria_operator', 'age_lte')->min(fn (SectorCriteria $rule) => (int) $rule->criteria_value);
            $youngest = $sector->criteria->where('criteria_operator', 'age_gte')->max(fn (SectorCriteria $rule) => (int) $rule->criteria_value);

            if ($oldest === null && $youngest === null) {
                continue;
            }

            Resident::query()
                ->where('is_active', true)
                ->where(fn ($query) => $query
                    // Tagged, whatever their age, or of the right age and not tagged yet.
                    ->whereHas('sectorTags', fn ($tags) => $tags->whereKey($sector->id))
                    ->orWhere(fn ($inner) => $inner->ageBetween($youngest ?? 0, $oldest)
                        ->whereDoesntHave('sectorTags', fn ($tags) => $tags->whereKey($sector->id))))
                ->with('sectorTags:id,code')
                ->chunkById(200, function (Collection $residents) use ($sector, &$changed): void {
                    foreach ($residents as $resident) {
                        $tagged = $resident->sectorTags->contains('id', $sector->id);

                        if ($tagged === $this->residentMatchesSector($resident, $sector->criteria)) {
                            continue;
                        }

                        $this->classify($resident);

                        AuditLogger::record('update', 'residents', $resident->id, null, [
                            'name' => $resident->full_name,
                            'source' => 'system',
                            'sector' => $sector->shortName(),
                            'sector_change' => $tagged ? 'removed' : 'eligible',
                        ], asSystem: true);

                        $changed++;
                    }
                });
        }

        return $changed;
    }

    /**
     * Plain-English reasons for each sector a resident currently belongs to -
     * surfaced on the resident's own dashboard so classification isn't an
     * invisible backend rule. Only covers sectors the resident is already in
     * (mirrors the pivot populated by classify()), not a re-evaluation.
     *
     * @return array<string, array<int, string>> sector code => reason strings
     */
    public function explain(Resident $resident): array
    {
        // Read once: a list explains every row with the same service.
        $sectors = $this->sectorsByCode ??= VulnerabilitySector::with('criteria')->get()->keyBy('code');
        $reasons = [];

        // Eligible tags too: a resident waiting for verification should still see why they qualify.
        foreach ($resident->sectorTags as $membership) {
            $criteria = $sectors->get($membership->code)?->criteria ?? collect();
            $reasons[$membership->code] = $criteria
                ->map(fn (SectorCriteria $criterion) => $this->describe($resident, $criterion))
                ->filter()
                ->values()
                ->all();
        }

        return $reasons;
    }

    /**
     * The sectors a resident's details match, without saving anything. Works on a resident not
     * yet in the database, so a registration under review can show the tags it would get.
     *
     * @return Collection<int, VulnerabilitySector>
     */
    public function matchingSectors(Resident $resident): Collection
    {
        return VulnerabilitySector::with('criteria')->orderBy('id')->get()
            ->filter(fn (VulnerabilitySector $sector) => $this->residentMatchesSector($resident, $sector->criteria))
            ->values();
    }

    private function describe(Resident $resident, SectorCriteria $criterion): ?string
    {
        $field = $criterion->criteria_field;
        $value = $criterion->criteria_value;
        $label = self::FIELD_LABELS[$field] ?? str_replace('_', ' ', $field);

        // Pregnancy is time-limited, so say when it is due, who reported it, and when the tag clears.
        if ($field === 'is_pregnant' && $criterion->criteria_operator === 'is_true') {
            $month = $resident->pregnancy_expected_month;

            if ($month === null) {
                return 'Pregnancy is marked yes. Add the expected month of delivery so the tag can clear by itself.';
            }

            $who = $resident->pregnancy_source === 'self' ? 'reported by the resident' : 'recorded by staff';

            return 'Expected delivery in '.$month->format('F Y').", {$who}. The tag clears by itself on ".PregnancyStatus::endsOn($month)->format('F j, Y').'.';
        }

        return match ($criterion->criteria_operator) {
            'age_gte' => "Age {$this->age($resident)} ({$value} or older)",
            'age_lte' => "Age {$this->age($resident)} ({$value} or younger)",
            'is_true' => self::YES_PHRASES[$field] ?? ucfirst($label).' is marked yes',
            'is_false' => ucfirst($label).' is marked no',
            'equals', 'in' => self::VALUE_PHRASES[$field][(string) $resident->{$field}] ?? ucfirst($label).': '.str_replace('_', ' ', (string) $resident->{$field}),
            'not_equals' => ucfirst($label).' is not '.str_replace('_', ' ', (string) $value),
            default => null,
        };
    }

    /**
     * A resident matches a sector when every criterion for that sector passes.
     *
     * @param  Collection<int, SectorCriteria>  $criteria
     */
    private function residentMatchesSector(Resident $resident, Collection $criteria): bool
    {
        if ($criteria->isEmpty()) {
            return false;
        }

        foreach ($criteria as $criterion) {
            if (! $this->evaluate($resident, $criterion)) {
                return false;
            }
        }

        return true;
    }

    private function evaluate(Resident $resident, SectorCriteria $criterion): bool
    {
        $field = $criterion->criteria_field;
        $operator = $criterion->criteria_operator;
        $value = $criterion->criteria_value;

        return match ($operator) {
            'age_gte' => $this->age($resident) !== null && $this->age($resident) >= (int) $value,
            'age_lte' => $this->age($resident) !== null && $this->age($resident) <= (int) $value,
            'is_true' => (bool) $resident->{$field} === true,
            'is_false' => (bool) $resident->{$field} === false,
            'equals' => $this->normalise($resident->{$field}) === $this->normalise($value),
            'not_equals' => $this->normalise($resident->{$field}) !== $this->normalise($value),
            'in' => in_array($this->normalise($resident->{$field}), array_map(
                fn ($v) => $this->normalise($v),
                explode('|', $value)
            ), true),
            default => false,
        };
    }

    private function age(Resident $resident): ?int
    {
        return $resident->date_of_birth?->age;
    }

    private function normalise(mixed $value): string
    {
        return strtolower(trim((string) $value));
    }
}
