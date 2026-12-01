<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasStructuredAddresses;
use App\Http\Requests\Concerns\ResidentDetailRules;
use App\Http\Requests\Concerns\ValidatesFamilyLinks;
use App\Models\Resident;
use App\Models\User;
use App\Services\PregnancyStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreResidentRequest extends FormRequest
{
    use HasStructuredAddresses;
    use ResidentDetailRules;
    use ValidatesFamilyLinks;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->isBarangayStaff()) {
            return false;
        }

        // Refused before validation runs, so the family checks never describe another barangay's people.
        $resident = $this->route('resident');

        return ! $resident instanceof Resident || $user->isSuperAdmin() || $resident->barangay_id === $user->barangay_id;
    }

    protected function failedAuthorization(): void
    {
        if ($this->route('resident') instanceof Resident && $this->user()?->isBarangayStaff()) {
            throw new AuthorizationException('This resident belongs to another barangay.');
        }

        parent::failedAuthorization();
    }

    /**
     * Data validation rules enforced at the point of entry (format, range and
     * cross-field consistency checks) so incomplete/inconsistent records are
     * rejected before they reach the database.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pendingAccount = $this->pendingAccountToLink();
        $emailRules = [
            Rule::requiredIf(fn () => $this->boolean('create_account') && $pendingAccount === null),
            'nullable',
            'email',
            'max:150',
        ];

        if ($this->boolean('create_account') && $pendingAccount === null) {
            $emailRules[] = Rule::unique('users', 'email');
        } elseif ($pendingAccount !== null) {
            $emailRules[] = Rule::unique('users', 'email')->ignore($pendingAccount->id);
        }

        return [
            'household_id' => ['nullable', 'integer', Rule::exists('households', 'id')->where('barangay_id', $this->targetBarangayId())],

            // Family links: other residents of the same barangay.
            'mother_resident_id' => ['nullable', 'integer', $this->sameBarangayResident()],
            'father_resident_id' => ['nullable', 'integer', $this->sameBarangayResident()],
            'guardian_resident_id' => ['nullable', 'integer', $this->sameBarangayResident()],
            'create_account' => ['boolean'],
            'linked_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'password' => [
                'nullable',
                'string',
                Password::default(),
                'confirmed',
                Rule::requiredIf(fn () => $this->boolean('create_account') && $this->pendingAccountToLink() === null),
            ],
            ...$this->residentDetailRules(),
            'email' => $emailRules,

            ...$this->addressRules(),
        ];
    }

    protected function addressParts(): array
    {
        return [
            'address' => ['column' => 'address', 'street' => true, 'barangay' => true],
            'birth' => ['column' => 'place_of_birth', 'street' => false, 'barangay' => false],
            'previous' => ['column' => 'previous_address', 'street' => true, 'barangay' => true],
        ];
    }

    public function pendingAccountToLink(): ?User
    {
        $staff = $this->user();
        $query = User::query()
            ->where('role', User::ROLE_RESIDENT)
            ->whereNull('resident_id')
            ->whereNotNull('registration_id')
            ->when($staff && ! $staff->isSuperAdmin(), fn ($pending) => $pending->where('barangay_id', $staff->barangay_id));

        if ($this->filled('linked_user_id')) {
            $account = (clone $query)->whereKey($this->integer('linked_user_id'))->first();
            if ($account) {
                return $account;
            }
        }

        $email = is_string($this->input('email')) ? trim($this->input('email')) : '';
        if ($email === '') {
            return null;
        }

        return $query->where('email', $email)->first();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_pwd' => $this->boolean('is_pwd'),
            'is_solo_parent' => $this->boolean('is_solo_parent'),
            'is_pregnant' => $this->boolean('is_pregnant'),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateAddressChains($validator);

        $validator->after(function ($validator) {
            $this->validateResidentDetails($validator);

            // Pregnancy needs an expected month, a female resident in a plausible age range, and a plausible month.
            $birth = $this->input('date_of_birth');

            app(PregnancyStatus::class)->validate(
                $validator,
                $this->boolean('is_pregnant'),
                is_string($this->input('pregnancy_expected_month')) ? $this->input('pregnancy_expected_month') : null,
                is_string($this->input('sex')) ? $this->input('sex') : null,
                is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null,
            );

            $resident = $this->route('resident');

            $this->validateFamilyLinks(
                $validator,
                is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null,
                $this->targetBarangayId(),
                $resident instanceof Resident ? $resident->id : null,
            );
        });
    }

    private function sameBarangayResident(): Exists
    {
        return Rule::exists('residents', 'id')->where('barangay_id', $this->targetBarangayId());
    }

    /**
     * The barangay of the resident being saved: an edit keeps the resident's own, a new record
     * gets the staff member's (the super admin never reaches the write routes).
     */
    private function targetBarangayId(): ?int
    {
        $resident = $this->route('resident');

        return $resident instanceof Resident ? $resident->barangay_id : $this->user()?->barangay_id;
    }
}
