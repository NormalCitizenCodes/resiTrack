<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncementUserState extends Model
{
    protected $table = 'announcement_user';

    protected $fillable = [
        'announcement_id',
        'user_id',
        'read_at',
        'pinned_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'pinned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Announcement, $this> */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
