<?php

namespace App\Models;

use App\Services\AuditLogger;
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

    /** Not accepted (a fake or wrong-barangay sign-up). Staff can still send it back for changes. */
    public const STATUS_REJECTED = 'rejected';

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
        'previous_region_code', 'previous_province_code', 'previous_city_code', 'previous_barangay_code',
        'previous_street', 'previous_zip', 'previous_address',
    ];

    /** What the resident says about their household. */
    public const HOUSEHOLD_REGISTERED = 'registered';

    public const HOUSEHOLD_NEW = 'new';

    public const HOUSEHOLD_UNSURE = 'unsure';

    /** How they are related to the household head: a clue for staff, never stored on the record. */
    public const RELATIONSHIPS = ['spouse', 'child', 'parent', 'sibling', 'grandchild', 'relative', 'boarder', 'other'];

    /**
     * Drops answers to questions the resident's final choice no longer asks, so staff never match
     * on a household number left over from a choice they changed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutStaleHousehold(array $data): array
    {
        $stale = ($data['household_status'] ?? null) === self::HOUSEHOLD_NEW
            ? ['household_number']
            : ['household_zone_id', 'household_member_count'];

        if ($data['is_household_head'] ?? false) {
            array_push($stale, 'household_head_name', 'household_relationship');
        }

        return [...$data, ...array_fill_keys($stale, null)];
    }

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

    /**
     * Removes the uploaded files (IDs, certificates), keeping the form itself.
     *
     * @return int how many were removed
     */
    public function purgeDocuments(string $why): int
    {
        $count = $this->documents()->get()->each->delete()->count();

        if ($count > 0) {
            AuditLogger::record('purge', 'registration_documents', $this->id, null, [
                'name' => $this->user?->name,
                'count' => $count,
                'why' => $why,
            ]);
        }

        return $count;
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
