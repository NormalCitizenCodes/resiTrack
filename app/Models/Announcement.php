<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Announcement extends Model
{
    /** The types staff choose from. An emergency stands out and stays on top while it lasts. */
    public const CATEGORIES = ['emergency', 'program', 'event', 'health', 'general'];

    protected $fillable = [
        'posted_by',
        'barangay_id',
        'title',
        'content',
        'category',
        'posted_at',
        'expires_at',
        'edited_at',
    ];

    protected $attributes = [
        'category' => 'general',
    ];

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'expires_at' => 'datetime',
            'edited_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * No sectors attached means broadcast to every resident in the barangay.
     */
    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(VulnerabilitySector::class, 'announcement_sectors', 'announcement_id', 'sector_id')
            ->withTimestamps();
    }

    /**
     * Posts that have not expired yet.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
    }

    /**
     * Active emergencies first, then the newest.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeEmergenciesFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw("case when category = 'emergency' and (expires_at is null or expires_at >= ?) then 0 else 1 end", [now()])
            ->latest('posted_at')
            ->latest('id');
    }
}
