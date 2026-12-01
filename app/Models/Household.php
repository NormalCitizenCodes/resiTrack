<?php

namespace App\Models;

use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use HasFactory;

    protected $fillable = [
        'household_id',
        'barangay_id',
        'zone_id',
        'leader_resident_id',
        'household_number',
        'address',
        'latitude',
        'longitude',
        'house_materials',
        'house_ownership',
        'water_source',
        'electricity_source',
        'waste_management',
        'toilet_facility',
        'member_count',
        'monthly_income',
        'is_4ps_beneficiary',
        'address_region_code',
        'address_province_code',
        'address_city_code',
        'address_barangay_code',
        'address_street',
        'address_zip',
    ];

    protected function casts(): array
    {
        return [
            'monthly_income' => 'decimal:2',
            'is_4ps_beneficiary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return BelongsTo<BarangayZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(BarangayZone::class, 'zone_id');
    }

    /** @return HasMany<Resident, $this> */
    public function residents(): HasMany
    {
        return $this->hasMany(Resident::class);
    }

    /**
     * The member the family chose to represent it.
     *
     * @return BelongsTo<Resident, $this>
     */
    public function leader(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'leader_resident_id');
    }

    /** Leaders must be an active member of the household from its own barangay, and an adult (18 or older). */
    public const LEADER_MIN_AGE = 18;

    public static function canLead(Resident $resident, self $household): bool
    {
        // Compared as numbers: a form fills household_id as text, and '12' === 12 is false.
        return (int) $resident->household_id === (int) $household->id
            && (int) $resident->barangay_id === (int) $household->barangay_id
            && $resident->is_active
            && $resident->age !== null
            && $resident->age >= self::LEADER_MIN_AGE;
    }

    /**
     * Households a search term points at. The barangay says "the Pollich household", so any
     * member's name finds it (first, middle or last), as do the number and the address. Every
     * word typed must match one of those, and capital letters never matter.
     *
     * @param  Builder<Household>  $query
     * @return Builder<Household>
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        foreach (Resident::searchWords($term) as $word) {
            $query->where(fn (Builder $inner) => $inner
                ->whereLike('household_number', "%{$word}%")
                ->orWhereLike('address', "%{$word}%")
                ->orWhereHas('residents', fn (Builder $member) => $member->where(fn (Builder $name) => $name
                    ->whereLike('first_name', "%{$word}%")
                    ->orWhereLike('middle_name', "%{$word}%")
                    ->orWhereLike('last_name', "%{$word}%"))));
        }

        return $query;
    }

    /** A household number as it is compared: "HH-000012", "hh 000012" and "HH000012" are the same. */
    public static function normalizeNumber(string $number): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $number));
    }

    /**
     * Households a number points at: the number staff gave it, or its generated ID, with or without
     * the HH. Numbers given before they had to be unique can repeat, so more than one can match.
     *
     * @param  Builder<Household>  $query
     * @return Builder<Household>
     */
    public function scopeWithNumber(Builder $query, string $number): Builder
    {
        $number = self::normalizeNumber($number);
        $spellings = [$number, 'hh'.$number];

        return $query->where(fn (Builder $inner) => $inner
            ->whereRaw("replace(replace(lower(coalesce(household_number, '')), '-', ''), ' ', '') in (?, ?)", $spellings)
            ->orWhereRaw("replace(replace(lower(coalesce(household_id, '')), '-', ''), ' ', '') in (?, ?)", $spellings));
    }

    /** Whether another household of the barangay already goes by this number. */
    public static function numberTaken(string $number, ?int $barangayId, ?int $exceptId = null): bool
    {
        return self::query()
            ->where('barangay_id', $barangayId)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereRaw("replace(replace(lower(coalesce(household_number, '')), '-', ''), ' ', '') = ?", [self::normalizeNumber($number)])
            ->exists();
    }

    /** The generated ID every household gets, like HH-000012. */
    public function assignPublicId(): void
    {
        $this->update(['household_id' => sprintf('HH-%06d', $this->id)]);
    }

    /**
     * Members whose name has every word of a search, for the list to say why a household
     * matched ("Corbin" finds the Eichmann household). Needs `residents` loaded with names.
     *
     * @return list<string>
     */
    public function membersMatching(string $term): array
    {
        $words = Resident::searchWords($term);

        return $this->residents
            ->filter(fn (Resident $member) => $words !== [] && collect($words)->every(fn ($word) => mb_stripos($member->full_name, $word) !== false))
            ->map(fn (Resident $member) => $member->full_name)
            ->values()
            ->all();
    }

    /**
     * What a household picker shows for a choice. Needs `leader` and `residents` loaded.
     *
     * @return array{id: int, household_number: string|null, address: string|null, family_name: string|null}
     */
    public function pickerOption(): array
    {
        return [
            'id' => $this->id,
            'household_number' => $this->household_number,
            'address' => $this->address,
            'family_name' => $this->familyName(),
        ];
    }

    /**
     * How the barangay refers to the household: the leader's surname, or failing that the
     * most common surname among the members. Needs `leader` and `residents` loaded.
     */
    public function familyName(): ?string
    {
        $leader = $this->leader?->last_name;

        if (is_string($leader) && $leader !== '') {
            return $leader;
        }

        $common = $this->residents->pluck('last_name')->filter()->countBy()->sortDesc()->keys()->first();

        return is_string($common) ? $common : null;
    }

    /** @return HasMany<HouseholdWellbeingAssessment, $this> */
    public function wellbeingAssessments(): HasMany
    {
        return $this->hasMany(HouseholdWellbeingAssessment::class);
    }

    /** @return HasOne<HouseholdWellbeingAssessment, $this> */
    public function currentWellbeing(): HasOne
    {
        return $this->hasOne(HouseholdWellbeingAssessment::class)->latestOfMany(['assessment_date', 'id']);
    }
}
