<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One sector tag on one resident. The rules add it as eligible (verified_at null); barangay
 * staff verify it, after which it counts for programs, announcements and reports.
 *
 * @property int $resident_id
 * @property int $sector_id
 * @property Carbon|null $assigned_at
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 */
class ResidentSector extends Model
{
    protected $fillable = [
        'resident_id',
        'sector_id',
        'assigned_at',
        'verified_at',
        'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** @return BelongsTo<Resident, $this> */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /** @return BelongsTo<VulnerabilitySector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(VulnerabilitySector::class, 'sector_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @param  Builder<ResidentSector>  $query
     * @return Builder<ResidentSector>
     */
    public function scopeVerified(Builder $query, bool $verified = true): Builder
    {
        return $verified ? $query->whereNotNull('resident_sectors.verified_at') : $query->whereNull('resident_sectors.verified_at');
    }
}
