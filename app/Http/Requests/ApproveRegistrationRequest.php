<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFamilyLinks;
use App\Models\Household;
use App\Models\User;
use App\Models\VulnerabilitySector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Staff approving an online registration: which sector tags they checked, and the household and
 * family records they matched the resident's answers to. Every record must be this barangay's.
 */
class ApproveRegistrationRequest extends FormRequest
{
    use ValidatesFamilyLinks;

    public function authorize(): bool
    {
        $registration = $this->route('registration');
        abort_unless($registration instanceof User && $registration->isPendingProfiling(), 404);

        return $registration->barangay_id === $this->user()?->barangay_id;
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('This registration belongs to another barangay.');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $barangayId = $this->user()?->barangay_id;
        $person = fn () => ['nullable', 'integer', Rule::exists('residents', 'id')->where('barangay_id', $barangayId)->where('is_active', true)];

        return [
            'verify_sectors' => ['nullable', 'array'],
            'verify_sectors.*' => ['string', Rule::in(VulnerabilitySector::query()->pluck('code')->all())],
            // Sectors whose proof the reviewer saw in person, for those with no document attached.
            'seen_in_person' => ['nullable', 'array'],
            'seen_in_person.*' => ['string', Rule::in(VulnerabilitySector::query()->pluck('code')->all())],
            'different_person' => ['boolean'],
            'household_action' => ['nullable', Rule::in(['none', 'existing', 'create'])],
            'household_id' => ['exclude_unless:household_action,existing', 'required', 'integer', Rule::exists('households', 'id')->where('barangay_id', $barangayId)],
            'new_household_number' => ['exclude_unless:household_action,create', 'nullable', 'string', 'max:50'],
            'set_household_head' => ['boolean'],
            'mother_resident_id' => $person(),
            'father_resident_id' => $person(),
            'guardian_resident_id' => $person(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['household_id.required' => 'Choose the household, or pick another answer.'];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $registration = $this->route('registration');
            $birth = $registration instanceof User ? ($registration->registrationSubmission?->data['date_of_birth'] ?? null) : null;
            $birthDate = is_string($birth) ? Carbon::parse($birth) : null;

            if ($this->boolean('set_household_head') && $this->input('household_action') !== 'none' && ($birthDate === null || $birthDate->age < Household::LEADER_MIN_AGE)) {
                $validator->errors()->add('set_household_head', 'A household head must be 18 or older.');
            }

            $number = $this->input('new_household_number');

            if ($this->input('household_action') === 'create' && is_string($number) && Household::normalizeNumber($number) !== '' && Household::numberTaken($number, $this->user()?->barangay_id)) {
                $validator->errors()->add('new_household_number', 'Another household in this barangay already has this number.');
            }

            $this->validateFamilyLinks(
                $validator,
                $birthDate,
                $this->user()?->barangay_id,
                null,
            );
        });
    }
}
