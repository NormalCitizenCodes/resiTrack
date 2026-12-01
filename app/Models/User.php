<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property int|null $barangay_id
 * @property int|null $agency_id
 * @property int|null $resident_id
 * @property string|null $registration_id
 * @property string|null $google_id
 * @property bool $is_active
 * @property bool $must_change_password
 * @property Carbon|null $deactivated_at
 * @property int|null $deactivated_by
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'first_name', 'last_name', 'barangay_id', 'agency_id', 'resident_id', 'registration_id', 'google_id', 'is_active', 'deactivated_at', 'deactivated_by', 'last_login_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailTrait, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_BARANGAY_ADMIN = 'barangay_admin';

    public const ROLE_BHW = 'bhw';

    public const ROLE_PARTNER_AGENCY = 'partner_agency';

    public const ROLE_RESIDENT = 'resident';

    /**
     * The DB column defaults to true, but that only takes effect on INSERT -
     * an in-memory instance (e.g. the object CreateNewUser::create() hands
     * straight to Auth::login() during self-registration) never sees it
     * unless it's also set here, or EnsureAccountIsActive would immediately
     * log a freshly registered user back out.
     */
    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
    ];

    protected static function booted(): void
    {
        // The database would drop the document rows by itself and leave their files behind.
        static::deleting(function (User $user): void {
            $user->registrationSubmission?->purgeDocuments('the account was deleted');
        });
    }

    /**
     * Self-registered accounts still waiting for barangay staff to do something: no resident
     * record yet, and not one the barangay decided not to accept.
     *
     * @param  Builder<User>  $query
     */
    public function scopeAwaitingProfiling(Builder $query, ?int $barangayId): void
    {
        $query->where('role', self::ROLE_RESIDENT)
            ->whereNull('resident_id')
            ->whereNotNull('registration_id')
            ->where('is_active', true)
            ->where('barangay_id', $barangayId)
            ->whereDoesntHave('registrationSubmission', fn ($form) => $form->where('status', RegistrationSubmission::STATUS_REJECTED));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'onboarding_dismissed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Barangay, $this> */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** @return BelongsTo<PartnerAgency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(PartnerAgency::class, 'agency_id');
    }

    /** @return BelongsTo<Resident, $this> */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class, 'resident_id');
    }

    /**
     * A self-registered resident's own RBI form, once they have sent it.
     *
     * @return HasOne<RegistrationSubmission, $this>
     */
    public function registrationSubmission(): HasOne
    {
        return $this->hasOne(RegistrationSubmission::class);
    }

    /** @return HasMany<AccountReactivationRequest, $this> */
    public function reactivationRequests(): HasMany
    {
        return $this->hasMany(AccountReactivationRequest::class);
    }

    /** @return HasMany<AccountDeletionRequest, $this> */
    public function deletionRequests(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class);
    }

    /**
     * Determine whether the user holds any of the given roles.
     */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** The role as people say it, for printed lines like "Profiled by Ana Cruz, Barangay Health Worker". */
    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'System Administrator',
            self::ROLE_BARANGAY_ADMIN => 'Barangay Admin',
            self::ROLE_BHW => 'Barangay Health Worker',
            self::ROLE_PARTNER_AGENCY => 'Partner agency officer',
            default => 'Resident',
        };
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /**
     * Barangay-side staff who manage resident records.
     */
    public function isBarangayStaff(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN, self::ROLE_BARANGAY_ADMIN, self::ROLE_BHW);
    }

    /**
     * Signs this person out everywhere (except the given session, when they change their own
     * password): whoever knew the old password must not stay signed in. Sessions are rows only
     * with the database driver; the array and file drivers keep none to remove.
     */
    public function endSessions(?string $exceptSessionId = null): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $this->id)
                ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        }
    }

    /**
     * A password an admin chose: it works once, then EnsurePasswordChanged asks for their own.
     * Not mass-fillable, so no form can clear it.
     */
    public function givePassword(string $password): void
    {
        $this->forceFill(['password' => $password, 'must_change_password' => true])->save();
    }

    public function isPendingProfiling(): bool
    {
        return $this->role === self::ROLE_RESIDENT
            && $this->resident_id === null
            && $this->registration_id !== null;
    }

    /**
     * Only accounts from public self-registration (registration_id is set only in
     * CreateNewUser::create()) need verifying. Staff-created accounts (BHW/admin/agency,
     * and resident portal accounts a BHW creates in person) are already vouched for by
     * the staff member who created them.
     */
    public function hasVerifiedEmail(): bool
    {
        if ($this->registration_id === null) {
            return true;
        }

        return $this->email_verified_at !== null;
    }

    /**
     * resiTrack sends no email at all. An account is verified by signing in with the
     * Google account of the same address (GoogleAuthController), or by barangay staff
     * (ResidentAccountVerificationController), or when a BHW completes profiling in
     * person. This stays a no-op so neither Laravel's Registered listener nor Fortify's
     * resend route can try to send a link: the free host blocks outbound SMTP, and a
     * send that times out would bounce a finished registration back to the form.
     */
    public function sendEmailVerificationNotification(): void {}

    /** True when this Google-confirmed address is the account's own email, ignoring case. */
    public function ownsEmail(?string $email): bool
    {
        return $email !== null && Str::lower(trim($email)) === Str::lower(trim($this->email));
    }
}
