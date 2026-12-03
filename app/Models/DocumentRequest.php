<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $resident_id
 * @property int $barangay_id
 * @property int|null $requested_by
 * @property string|null $reference_no
 * @property string $type
 * @property string $status
 * @property string|null $remarks
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable|null $delay_notified_at
 * @property CarbonImmutable|null $pickup_reminded_at
 * @property CarbonImmutable|null $unclaimed_at
 */
class DocumentRequest extends Model
{
    public const TYPES = ['residency', 'indigency', 'clearance'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_RELEASED = 'released';

    public const STATUS_REJECTED = 'rejected';

    /** Ready but never picked up, closed by documents:follow-up. Staff can still release it. */
    public const STATUS_UNCLAIMED = 'unclaimed';

    /**
     * After this many days without a step, the resident is told (a request still being prepared,
     * or a certificate still waiting at the hall) and staff see it as overdue.
     */
    public const FOLLOW_UP_DAYS = 7;

    /** A certificate ready this many days and not picked up is closed as not claimed. */
    public const UNCLAIMED_AFTER_DAYS = 30;

    /** Readable names, used in notifications and on the staff pages. */
    public const TYPE_LABELS = [
        'residency' => 'Certificate of Residency',
        'indigency' => 'Certificate of Indigency',
        'clearance' => 'Barangay Clearance',
    ];

    protected $fillable = [
        'reference_no',
        'resident_id',
        'barangay_id',
        'requested_by',
        'type',
        'purpose',
        'status',
        'remarks',
        'handled_by',
        'ready_at',
        'released_at',
        'delay_notified_at',
        'pickup_reminded_at',
        'unclaimed_at',
        'skip_follow_up',
    ];

    protected function casts(): array
    {
        return [
            'ready_at' => 'datetime',
            'released_at' => 'datetime',
            'delay_notified_at' => 'datetime',
            'pickup_reminded_at' => 'datetime',
            'unclaimed_at' => 'datetime',
            'skip_follow_up' => 'boolean',
        ];
    }

    /** @return BelongsTo<Resident, $this> */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }

    /** What the resident is told when it is marked ready, with the staff's note if there is one. */
    public function readyMessage(): string
    {
        return "Request {$this->reference_no} is ready for pickup at the Barangay Hall. Bring a valid ID. Please pick it up within ".self::UNCLAIMED_AFTER_DAYS.' days.'
            .($this->remarks ? "\n".$this->remarks : '');
    }

    /** Set once the row has an id, like RES-/HH- ids: DOC-2026-000012. */
    public function assignReferenceNo(): void
    {
        $this->update(['reference_no' => sprintf('DOC-%d-%06d', ($this->created_at ?? now())->year, $this->id)]);
    }
}
