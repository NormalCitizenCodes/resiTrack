<?php

namespace App\Models;

use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Database\Factories\ResidentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property-read string $full_name
 * @property-read int|null $age
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $philsys_card_no
 * @property int|null $barangay_id
 * @property bool $is_active
 * @property Carbon|null $date_of_birth
 * @property Carbon|null $registered_at
 * @property Carbon|null $residency_start_date
 * @property Carbon|null $pregnancy_expected_month
 * @property Carbon|null $profiled_at
 */
class Resident extends Model
{
    /** @use HasFactory<ResidentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // A household leader who moves to another household, is deactivated, or turns out to be
        // under 18 no longer leads. The family then picks again, so the household is left without one.
        static::updated(function (Resident $resident): void {
            if (! $resident->wasChanged(['household_id', 'is_active', 'date_of_birth'])) {
                return;
            }

            Household::query()->where('leader_resident_id', $resident->id)->get()->each(function (Household $household) use ($resident): void {
                if (Household::canLead($resident, $household)) {
                    return;
                }

                $household->update(['leader_resident_id' => null]);

                AuditLogger::record('update', 'households', $household->id, null, [
                    'household_number' => $household->household_number,
                    'changed' => 'household head removed, '.$resident->full_name.' no longer qualifies',
                ]);
            });
        });
    }

    private const ID_PREFIX = 'RES';

    /** RES + 3-digit barangay + 2-digit year + 5-digit number. */
    private const ID_LENGTH = 13;

    protected $fillable = [
        'household_id',
        'mother_resident_id',
        'father_resident_id',
        'guardian_resident_id',
        'resident_id',
        'barangay_id',
        'philsys_card_no',
        'last_name',
        'first_name',
        'middle_name',
        'suffix',
        'date_of_birth',
        'place_of_birth',
        'sex',
        'civil_status',
        'religion',
        'citizenship',
        'contact_number',
        'email',
        'address',
        'residency_start_date',
        'occupation',
        'employment_status',
        'education_level',
        'education_status',
        'monthly_income',
        'is_pwd',
        'is_solo_parent',
        'is_osy',
        'is_senior_citizen',
        'is_pregnant',
        'pregnancy_expected_month',
        'pregnancy_source',
        'is_active',
        'is_duplicate_flagged',
        'transferred_to_barangay',
        'transfer_date',
        'transfer_status',
        'registered_at',
        'profiled_by_user_id',
        'profiled_at',
        'address_region_code',
        'address_province_code',
        'address_city_code',
        'address_barangay_code',
        'address_street',
        'address_zip',
        'birth_region_code',
        'birth_province_code',
        'birth_city_code',
        'birth_barangay_code',
        'previous_region_code',
        'previous_province_code',
        'previous_city_code',
        'previous_barangay_code',
        'previous_street',
        'previous_zip',
        'previous_address',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'transfer_date' => 'date',
            'residency_start_date' => 'date',
            'registered_at' => 'datetime',
            'profiled_at' => 'datetime',
            'monthly_income' => 'decimal:2',
            'is_pwd' => 'boolean',
            'is_solo_parent' => 'boolean',
            'is_osy' => 'boolean',
            'is_senior_citizen' => 'boolean',
            'is_pregnant' => 'boolean',
            'pregnancy_expected_month' => 'date',
            'is_active' => 'boolean',
            'is_duplicate_flagged' => 'boolean',
        ];
    }

    protected $appends = ['full_name', 'age', 'years_of_residency'];

    public function fullName(): Attribute
    {
        return Attribute::get(function (): string {
            return trim(collect([
                $this->first_name,
                $this->middle_name,
                $this->last_name,
                $this->suffix,
            ])->filter()->implode(' '));
        });
    }

    /**
     * Age in years derived from date of birth.
     */
    public function age(): Attribute
    {
        return Attribute::get(function (): ?int {
            return $this->date_of_birth?->age;
        });
    }

    /**
     * Whole years the resident has lived in the barangay, counted from
     * residency_start_date. Null when no start date is recorded.
     */
    public function yearsOfResidency(): Attribute
    {
        return Attribute::get(function (): ?int {
            if (! $this->residency_start_date) {
                return null;
            }

            return max(0, (int) floor($this->residency_start_date->diffInYears(now())));
        });
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return BelongsTo<Resident, $this> */
    public function mother(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'mother_resident_id');
    }

    /** @return BelongsTo<Resident, $this> */
    public function father(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'father_resident_id');
    }

    /**
     * Who raises them when it is not (only) their parents, for example a grandparent.
     *
     * @return BelongsTo<Resident, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'guardian_resident_id');
    }

    /** The Family filter's choices, as the Residents list offers them. */
    public const FAMILY_FILTERS = ['unlinked', 'young_children', 'school_children', 'guardian_care', 'guardians'];

    /**
     * The Residents list's Family filter, from the mother, father and guardian links:
     * children under 18 with no link yet, parents of a child aged 0 to 5 or 6 to 17,
     * children raised by a guardian, and the guardians. Only active children count.
     *
     * @param  Builder<Resident>  $query
     * @return Builder<Resident>
     */
    public function scopeFamily(Builder $query, string $filter): Builder
    {
        // Age N or younger means born after this date (today N + 1 years ago).
        $bornAfter = fn (int $age) => now()->subYears($age + 1)->toDateString();
        $hasChild = fn (string $olderThan, ?string $youngerThan = null) => $query->whereExists(fn ($child) => $child
            ->from('residents as child')
            ->where(fn ($link) => $link->whereColumn('child.mother_resident_id', 'residents.id')->orWhereColumn('child.father_resident_id', 'residents.id'))
            ->where('child.is_active', true)
            ->whereDate('child.date_of_birth', '>', $olderThan)
            ->when($youngerThan, fn ($q, $date) => $q->whereDate('child.date_of_birth', '<=', $date)));

        return match ($filter) {
            'unlinked' => $query->whereDate('date_of_birth', '>', $bornAfter(17))
                ->whereNull('mother_resident_id')->whereNull('father_resident_id')->whereNull('guardian_resident_id'),
            'young_children' => $hasChild($bornAfter(5)),
            'school_children' => $hasChild($bornAfter(17), now()->subYears(6)->toDateString()),
            'guardian_care' => $query->whereNotNull('guardian_resident_id'),
            'guardians' => $query->whereExists(fn ($child) => $child
                ->from('residents as child')
                ->whereColumn('child.guardian_resident_id', 'residents.id')
                ->where('child.is_active', true)),
            default => $query,
        };
    }

    /** The Residents list's age groups, as [youngest, oldest] (null means no upper limit). */
    public const AGE_GROUPS = ['0_5' => [0, 5], '6_17' => [6, 17], '18_59' => [18, 59], '60_up' => [60, null]];

    /**
     * The words of a search box, so "Corbin Eichmann", "eichmann, corbin" and "corb eich"
     * all work. Capped at six words to keep the query small.
     *
     * @return list<string>
     */
    public static function searchWords(string $term): array
    {
        // % and a lone _ are wildcards to the database, never part of what people look for.
        $words = preg_split('/[\s,%]+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_filter($words, fn (string $word) => trim($word, '_') !== '')), 0, 6);
    }

    /**
     * Residents a search box points at: every word typed must match part of the name (first,
     * middle, last or suffix) or the resident ID, and with $contact also the PhilSys number
     * or email. Capital letters never matter, on SQLite or Postgres.
     *
     * @param  Builder<Resident>  $query
     * @return Builder<Resident>
     */
    public function scopeMatching(Builder $query, string $term, bool $contact = true): Builder
    {
        foreach (self::searchWords($term) as $word) {
            $query->where(fn (Builder $inner) => $inner
                ->whereLike('first_name', "%{$word}%")
                ->orWhereLike('middle_name', "%{$word}%")
                ->orWhereLike('last_name', "%{$word}%")
                ->orWhereLike('suffix', "%{$word}%")
                ->orWhereLike('resident_id', '%'.(self::normalizeOfficialId($word) ?: $word).'%')
                ->when($contact, fn (Builder $more) => $more
                    ->orWhereLike('philsys_card_no', "%{$word}%")
                    ->orWhereLike('email', "%{$word}%")));
        }

        return $query;
    }

    /**
     * Residents aged $min to $max today (a null $max means no upper limit). Someone with no
     * birth date recorded is left out.
     *
     * @param  Builder<Resident>  $query
     * @return Builder<Resident>
     */
    public function scopeAgeBetween(Builder $query, int $min, ?int $max): Builder
    {
        return $query->whereNotNull('date_of_birth')
            ->whereDate('date_of_birth', '<=', now()->subYears($min)->toDateString())
            ->when($max !== null, fn (Builder $q) => $q->whereDate('date_of_birth', '>', now()->subYears($max + 1)->toDateString()));
    }

    /**
     * A name as it is compared, not shown: no accents, capitals, punctuation or extra spaces, so
     * Peña, PEÑA, Pena and "pena " are one name.
     */
    public static function foldName(?string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $name))));
    }

    /** The digits of a PhilSys number, or null when there are too few to identify anyone. */
    public static function philsysDigits(?string $number): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $number);

        return strlen($digits) >= 6 ? $digits : null;
    }

    /**
     * Residents with this PhilSys number however it was typed (spaces or hyphens).
     *
     * @param  Builder<Resident>  $query
     */
    public function scopeWithPhilsys(Builder $query, string $digits): void
    {
        $query->whereRaw("replace(replace(coalesce(philsys_card_no, ''), '-', ''), ' ', '') = ?", [$digits]);
    }

    /** Same first and last name, whatever the accents, capitals or spacing. */
    public function hasSameNameAs(?string $firstName, ?string $lastName): bool
    {
        return self::foldName($this->first_name) === self::foldName($firstName)
            && self::foldName($this->last_name) === self::foldName($lastName);
    }

    /** @return HasOne<User, $this> */
    public function portalAccount(): HasOne
    {
        return $this->hasOne(User::class, 'resident_id');
    }

    /** @return BelongsTo<User, $this> */
    public function profiledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profiled_by_user_id');
    }

    /**
     * The next resident ID for a barangay, like RES0182600045: RES, the barangay's
     * three-digit code, the two-digit registration year, then a five-digit running
     * number that counts every resident of that barangay and never resets. The
     * widths are fixed, so the compact form can only be read one way.
     */
    public static function nextOfficialId(int $barangayId, CarbonInterface|string|null $at = null): string
    {
        $code = self::barangayCode($barangayId);
        $year = Carbon::parse($at ?? now())->format('y');

        // Fixed width, so the highest number is also the highest string.
        $last = (string) self::query()
            ->where('resident_id', 'like', self::ID_PREFIX.$code.'%')
            ->whereRaw('length(resident_id) = ?', [self::ID_LENGTH])
            ->max(DB::raw('substr(resident_id, '.(strlen(self::ID_PREFIX) + 3 + 2 + 1).')'));

        return sprintf('%s%s%s%05d', self::ID_PREFIX, $code, $year, ((int) $last) + 1);
    }

    /**
     * The barangay's part of an ID: the last three digits of its PSGC code (unique
     * within a city, and what the PWD ID uses). A barangay not yet linked to a PSGC
     * code falls back to its own number, which still cannot collide because the
     * running number is counted per code.
     */
    private static function barangayCode(int $barangayId): string
    {
        $psgc = (string) Barangay::query()->whereKey($barangayId)->value('psgc_code');

        return strlen($psgc) >= 3 ? substr($psgc, -3) : sprintf('%03d', $barangayId % 1000);
    }

    /** Uppercase letters and digits only, so RES 018 26 00045 and res-018-26-00045 mean the same ID. */
    public static function normalizeOfficialId(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    /** RES 018 26 00045, for reading. The stored and typed form is the compact one. */
    public static function formatOfficialId(?string $id): ?string
    {
        if ($id !== null && preg_match('/^RES(\d{3})(\d{2})(\d{5})$/', $id, $parts)) {
            return "RES {$parts[1]} {$parts[2]} {$parts[3]}";
        }

        return $id;
    }

    /**
     * The stored spellings an ID typed by a person can match: with or without spaces
     * or hyphens (the exact text is also tried, for an ID kept in an older form).
     * Use with whereIn('resident_id', ...).
     *
     * @return array<int, string>
     */
    public static function officialIdSpellings(string $typed): array
    {
        return array_values(array_unique([strtoupper(trim($typed)), self::normalizeOfficialId($typed)]));
    }

    /**
     * A resident as the family pickers show them: the name, then the resident ID, age and household number.
     *
     * @return array{id: int, name: string, detail: string}
     */
    public function pickerOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->full_name,
            'detail' => collect([
                self::formatOfficialId($this->resident_id),
                $this->age !== null ? "{$this->age} years old" : null,
                $this->household?->getAttribute('household_number'),
            ])->filter()->implode(' · '),
        ];
    }

    public function assignOfficialId(): void
    {
        DB::transaction(function () {
            // Two people registering in one barangay at once must not read the same "last" number.
            Barangay::query()->whereKey($this->barangay_id)->lockForUpdate()->first();

            $this->update([
                'resident_id' => self::nextOfficialId((int) $this->barangay_id, $this->registered_at ?? $this->created_at),
            ]);
        });
    }

    /** @return BelongsTo<Barangay, $this> */
    public function transferBarangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'transferred_to_barangay');
    }

    /**
     * The sectors barangay staff have verified ("Senior Citizen Beneficiary"). Only these count
     * for programs, announcements, notifications, reports and the ID card, so code that asks
     * which sectors a resident is in gets the verified answer by default.
     *
     * @return BelongsToMany<VulnerabilitySector, $this, Pivot, 'pivot'>
     */
    public function sectors(): BelongsToMany
    {
        return $this->sectorTags()->wherePivotNotNull('verified_at');
    }

    /**
     * Every sector the rules matched, verified or not. An unverified one is shown as eligible
     * ("Eligible Senior Citizen") and waits on the sector list for staff to verify it. Use this
     * only to show or classify tags, never to decide who gets something.
     *
     * @return BelongsToMany<VulnerabilitySector, $this, Pivot, 'pivot'>
     */
    public function sectorTags(): BelongsToMany
    {
        return $this->belongsToMany(VulnerabilitySector::class, 'resident_sectors', 'resident_id', 'sector_id')
            ->withPivot('assigned_at', 'verified_at', 'verified_by')
            ->withTimestamps();
    }

    /**
     * The same tags as rows, each with its sector, state and who verified it, for display.
     *
     * @return HasMany<ResidentSector, $this>
     */
    public function sectorMemberships(): HasMany
    {
        return $this->hasMany(ResidentSector::class);
    }

    /** @return HasMany<ProgramApplication, $this> */
    public function programApplications(): HasMany
    {
        return $this->hasMany(ProgramApplication::class);
    }

    /** @return HasMany<Beneficiary, $this> */
    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    /** @return HasMany<DocumentRequest, $this> */
    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /** @return HasMany<Concern, $this> */
    public function concerns(): HasMany
    {
        return $this->hasMany(Concern::class);
    }

    /**
     * Short signature printed in the ID card's QR code, so a guessed or typed
     * resident number alone does not verify. Tied to APP_KEY: rotating the key
     * invalidates every printed code, which is the point.
     */
    public static function idSignature(string $residentId): string
    {
        return substr(hash_hmac('sha256', 'resident-id|'.$residentId, (string) config('app.key')), 0, 16);
    }
}
