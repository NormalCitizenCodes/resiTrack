<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasStructuredAddresses;
use App\Models\Resident;
use App\Models\User;
use App\Services\PregnancyStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

class StoreResidentRequest extends FormRequest
{
    use HasStructuredAddresses;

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
                'min:8',
                'confirmed',
                Rule::requiredIf(fn () => $this->boolean('create_account') && $this->pendingAccountToLink() === null),
            ],
            'philsys_card_no' => ['nullable', 'string', 'max:32', 'regex:/^[0-9\- ]+$/'],
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'place_of_birth' => ['nullable', 'string', 'max:150'],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'civil_status' => ['required', Rule::in(['single', 'married', 'widowed', 'separated'])],
            'religion' => ['nullable', 'string', 'max:100'],
            'citizenship' => ['nullable', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\- ]+$/'],
            'email' => $emailRules,
            'address' => ['nullable', 'string', 'max:255'],
            'residency_start_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'employment_status' => ['nullable', Rule::in(['employed', 'unemployed', 'self_employed'])],
            'education_level' => ['nullable', Rule::in(['elementary', 'highschool', 'college', 'vocational', 'none'])],
            'education_status' => ['nullable', Rule::in(['enrolled', 'not_enrolled', 'graduated'])],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'max:9999999'],

            // Manually-certified vulnerability flags (BHW input).
            'is_pwd' => ['boolean'],
            'is_solo_parent' => ['boolean'],
            'is_pregnant' => ['boolean'],
            'pregnancy_expected_month' => ['nullable', 'date_format:Y-m'],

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

        $email = $this->string('email')->trim()->value();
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

    public function withValidator($validator): void
    {
        $this->validateAddressChains($validator);

        $validator->after(function ($validator) {
            // Pregnancy needs an expected month, a female resident in a plausible age range, and a plausible month.
            $birth = $this->input('date_of_birth');

            app(PregnancyStatus::class)->validate(
                $validator,
                $this->boolean('is_pregnant'),
                is_string($this->input('pregnancy_expected_month')) ? $this->input('pregnancy_expected_month') : null,
                is_string($this->input('sex')) ? $this->input('sex') : null,
                is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null,
            );

            $this->validateFamilyLinks($validator, is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null);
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

    /**
     * A mother is a woman and a father a man, parents are older than their child, a guardian
     * is an adult who is not already the mother or father, and nobody is their own relative.
     */
    private function validateFamilyLinks(Validator $validator, ?Carbon $birth): void
    {
        $self = $this->route('resident');
        $selfId = $self instanceof Resident ? $self->id : null;
        // A choice that already failed its own rule (another barangay, say) is never looked at again.
        $chosen = fn (string $field): ?int => $this->filled($field) && ! $validator->errors()->has($field) ? $this->integer($field) : null;
        $ids = array_values(array_filter([$chosen('mother_resident_id'), $chosen('father_resident_id'), $chosen('guardian_resident_id')]));

        if ($ids === []) {
            return;
        }

        $people = Resident::query()
            ->whereIn('id', $ids)
            ->where('barangay_id', $this->targetBarangayId())
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'date_of_birth', 'mother_resident_id', 'father_resident_id'])
            ->keyBy('id');

        $parentFields = [
            'mother_resident_id' => ['mother', 'male', 'Choose a woman as the mother.'],
            'father_resident_id' => ['father', 'female', 'Choose a man as the father.'],
        ];

        foreach ($parentFields as $field => [$word, $wrongSex, $sexMessage]) {
            $person = $people->get($chosen($field) ?? 0);
            if (! $person instanceof Resident) {
                continue;
            }

            if ($person->id === $selfId) {
                $validator->errors()->add($field, "A person cannot be their own {$word}.");
            } elseif ($person->sex === $wrongSex) {
                $validator->errors()->add($field, $sexMessage);
            } elseif ($selfId !== null && in_array($selfId, [$person->mother_resident_id, $person->father_resident_id], true)) {
                $validator->errors()->add($field, "{$person->full_name} is recorded as this person's child, so they cannot be their {$word}.");
            } elseif ($birth !== null && $person->date_of_birth !== null && ! $person->date_of_birth->lt($birth)) {
                $validator->errors()->add($field, "The {$word} must be older than this person. Check both birth dates.");
            }
        }

        $guardian = $people->get($chosen('guardian_resident_id') ?? 0);
        if ($guardian instanceof Resident) {
            if ($guardian->id === $selfId) {
                $validator->errors()->add('guardian_resident_id', 'A person cannot be their own guardian.');
            } elseif (in_array($guardian->id, [$chosen('mother_resident_id'), $chosen('father_resident_id')], true)) {
                $validator->errors()->add('guardian_resident_id', 'Leave this empty for the mother or father. It is for someone else who raises them, like a grandparent.');
            } elseif ($guardian->age !== null && $guardian->age < 18) {
                $validator->errors()->add('guardian_resident_id', 'A guardian must be 18 or older.');
            }
        }
    }
}
