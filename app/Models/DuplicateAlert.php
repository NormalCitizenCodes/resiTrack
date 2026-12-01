<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateAlert extends Model
{
    protected $fillable = [
        'resident_id_1',
        'resident_id_2',
        'similarity_score',
        'match_basis',
        'status',
        'resolved_by',
        'detected_at',
        'resolved_at',
        'escalated_at',
        'escalated_by',
        'escalation_note',
    ];

    protected function casts(): array
    {
        return [
            'similarity_score' => 'float',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function escalator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'escalated_by');
    }

    /** @return BelongsTo<Resident, $this> */
    public function residentOne(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'resident_id_1');
    }

    /** @return BelongsTo<Resident, $this> */
    public function residentTwo(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'resident_id_2');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Restrict to alerts where EITHER matched resident belongs to the barangay,
     * so a receiving barangay still sees an incoming transfer. A null barangay
     * (super admin / city-wide) applies no restriction.
     *
     * @param  Builder<DuplicateAlert>  $query
     * @return Builder<DuplicateAlert>
     */
    public function scopeInBarangay(Builder $query, ?int $barangayId): Builder
    {
        if ($barangayId === null) {
            return $query;
        }

        return $query->where(function ($outer) use ($barangayId) {
            $outer->whereHas('residentOne', fn ($r) => $r->where('barangay_id', $barangayId))
                ->orWhereHas('residentTwo', fn ($r) => $r->where('barangay_id', $barangayId));
        });
    }
}
