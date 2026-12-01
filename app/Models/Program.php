<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $barangay_id
 * @property int|null $agency_id
 * @property string $title
 * @property string $status
 * @property int $slots_available
 * @property int $slots_filled
 * @property CarbonInterface|null $end_date
 */
class Program extends Model
{
    protected $fillable = [
        'agency_id',
        'barangay_id',
        'posted_by',
        'title',
        'description',
        'eligibility_criteria',
        'slots_available',
        'slots_filled',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /** @return BelongsTo<PartnerAgency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(PartnerAgency::class, 'agency_id');
    }

    /**
     * Null means city-wide - open to residents of every barangay.
     *
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsToMany<VulnerabilitySector, $this> */
    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(VulnerabilitySector::class, 'program_sectors', 'program_id', 'sector_id')
            ->withTimestamps();
    }

    /** @return HasMany<ProgramApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(ProgramApplication::class);
    }

    /** @return HasMany<Beneficiary, $this> */
    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    /** Zero slots means the agency set no limit. */
    public function isFull(): bool
    {
        return $this->slots_available > 0 && $this->slots_filled >= $this->slots_available;
    }

    /** Why nobody can apply right now, or null when they can. Dates are Philippine days. */
    public function closedReason(): ?string
    {
        return match (true) {
            $this->status !== 'active' => 'This program is not accepting applications.',
            $this->end_date !== null && $this->end_date->toDateString() < now('Asia/Manila')->toDateString() => 'The application period for this program has ended.',
            $this->isFull() => 'All slots for this program are already filled.',
            default => null,
        };
    }

    /**
     * The people of this program an agency account deals with: an account tied to one barangay
     * sees that barangay's residents only, even on a city-wide program.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  applications or beneficiaries
     * @return Builder<TModel>
     */
    public static function limitToBarangayOf(Builder $query, User $user): Builder
    {
        return $query->when(
            $user->role === User::ROLE_PARTNER_AGENCY && $user->barangay_id !== null,
            fn (Builder $q) => $q->whereHas('resident', fn (Builder $r) => $r->where('barangay_id', $user->barangay_id)),
        );
    }

    /** Who may open the page of a program that is not open: its owner and the people it concerns. */
    public function isVisibleTo(?User $user): bool
    {
        if ($this->status === 'active' || $this->isManagedBy($user)) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return ($user->isBarangayStaff() && ($this->barangay_id === null || $this->barangay_id === $user->barangay_id))
            || ($user->resident_id !== null && $this->applications()->where('resident_id', $user->resident_id)->exists());
    }

    /**
     * The owning agency (within its barangay, if it has one) or a super admin.
     * The same rule ProgramController and ProgramApplicationController apply.
     */
    public function isManagedBy(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($user->role === User::ROLE_PARTNER_AGENCY
                && $this->agency_id === $user->agency_id
                && ($user->barangay_id === null || $this->barangay_id === null || $this->barangay_id === $user->barangay_id));
    }

    /** @return HasMany<ProgramClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(ProgramClaim::class);
    }

    /** @return HasMany<ProgramSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(ProgramSchedule::class)->orderBy('starts_at');
    }
}
