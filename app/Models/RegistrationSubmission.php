<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A self-registered resident's RBI form with their supporting documents, waiting for the
 * barangay secretary or a BHW to review it. Approving it creates the resident record.
 *
 * @property int $id
 * @property int $user_id
 * @property int $barangay_id
 * @property string $status
 * @property array<string, mixed> $data
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property int|null $resident_id
 * @property Carbon|null $submitted_at
 */
class RegistrationSubmission extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_APPROVED = 'approved';

    /** Proof a resident can attach, and what each proves. */
    public const DOCUMENT_TYPES = [
        'valid_id' => 'Valid ID',
        'pwd_id' => 'PWD ID or medical certificate',
        'solo_parent_id' => 'Solo Parent ID',
        'prenatal_record' => 'Prenatal record',
        'other' => 'Other supporting document',
    ];

    /** The sector a resident claims => the document that has to come with the claim. */
    public const CLAIM_DOCUMENTS = [
        'is_pwd' => 'pwd_id',
        'is_solo_parent' => 'solo_parent_id',
        'is_pregnant' => 'prenatal_record',
    ];

    /** The RBI fields a resident fills in, copied onto the resident record on approval. */
    public const RESIDENT_FIELDS = [
        'philsys_card_no', 'last_name', 'first_name', 'middle_name', 'suffix', 'date_of_birth',
        'place_of_birth', 'sex', 'civil_status', 'religion', 'citizenship', 'contact_number',
        'address', 'residency_start_date', 'occupation', 'employment_status', 'education_level',
        'education_status', 'monthly_income', 'is_pwd', 'is_solo_parent',
        'address_region_code', 'address_province_code', 'address_city_code', 'address_barangay_code',
        'address_street', 'address_zip',
        'birth_region_code', 'birth_province_code', 'birth_city_code', 'birth_barangay_code',
    ];

    protected $fillable = [
        'user_id',
        'barangay_id',
        'status',
        'data',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'resident_id',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<RegistrationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(RegistrationDocument::class, 'submission_id');
    }
}
