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
 * @property CarbonInterface|null $posted_at
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $edited_at
 */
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

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * Each user's read/pinned state for this post.
     *
     * @return HasMany<AnnouncementUserState, $this>
     */
    public function userStates(): HasMany
    {
        return $this->hasMany(AnnouncementUserState::class);
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * No sectors attached means broadcast to every resident in the barangay.
     *
     * @return BelongsToMany<VulnerabilitySector, $this>
     */
    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(VulnerabilitySector::class, 'announcement_sectors', 'announcement_id', 'sector_id')
            ->withTimestamps();
    }

    /**
     * Posts for one barangay: its own and the city-wide ones (no barangay). A null barangay, an
     * account for the whole city, sees every post.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeReaching(Builder $query, ?int $barangayId): Builder
    {
        return $barangayId === null
            ? $query
            : $query->where(fn (Builder $q) => $q->whereNull('barangay_id')->orWhere('barangay_id', $barangayId));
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
     * Active emergencies first, then the posts this user pinned, then the newest.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopePrioritizedFor(Builder $query, int $userId): Builder
    {
        return $query
            ->orderByRaw("case when category = 'emergency' and (expires_at is null or expires_at >= ?) then 0 else 1 end", [now()])
            ->orderByRaw('exists (select 1 from announcement_user where announcement_user.announcement_id = announcements.id and announcement_user.user_id = ? and announcement_user.pinned_at is not null) desc', [$userId])
            ->latest('posted_at')
            ->latest('id');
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
