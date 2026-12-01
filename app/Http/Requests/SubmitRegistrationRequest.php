<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasStructuredAddresses;
use App\Http\Requests\Concerns\ResidentDetailRules;
use App\Models\Household;
use App\Models\RegistrationSubmission;
use App\Services\PregnancyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A self-registered resident sending their RBI form with supporting documents, instead of
 * having a BHW type it in at the Barangay Hall. Same field rules as the staff form, plus one
 * valid ID and a matching proof for every sector they claim.
 */
class SubmitRegistrationRequest extends FormRequest
{
    use HasStructuredAddresses;
    use ResidentDetailRules;

    /** Photos or scans, up to 5 MB each. */
    private const FILE_RULES = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

    /** Files of each type one registration may hold, counting those already sent. */
    private const MAX_FILES = ['valid_id' => 2, 'pwd_id' => 2, 'solo_parent_id' => 2, 'prenatal_record' => 2, 'other' => 3];

    public function authorize(): bool
    {
        $user = $this->user();

        // Only until staff approve it: after that the resident record is theirs to edit on My Profile.
        return $user !== null && $user->isPendingProfiling()
            && ! in_array($user->registrationSubmission?->status, [RegistrationSubmission::STATUS_APPROVED, RegistrationSubmission::STATUS_REJECTED], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->residentDetailRules(),
            ...$this->addressRules(),
            // Staff need to know where the resident lives to check it is their barangay.
            'address_barangay_code' => ['required', 'string', 'size:9'],

            // Described, not searched: only staff may look through the barangay's households and
            // people, and they match these answers to a record when they review the form.
            'household_status' => ['required', Rule::in([
                RegistrationSubmission::HOUSEHOLD_REGISTERED,
                RegistrationSubmission::HOUSEHOLD_NEW,
                RegistrationSubmission::HOUSEHOLD_UNSURE,
            ])],
            // Never checked against the records here: an answer would tell a stranger which numbers exist.
            'household_number' => ['nullable', 'string', 'max:50'],
            'household_head_name' => ['nullable', 'string', 'max:150'],
            'household_relationship' => ['nullable', Rule::in(RegistrationSubmission::RELATIONSHIPS)],
            'household_zone_id' => ['nullable', 'integer', Rule::exists('barangay_zones', 'id')->where('barangay_id', $this->user()?->barangay_id)],
            'household_member_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'is_household_head' => ['boolean'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'guardian_name' => ['nullable', 'string', 'max:150'],

            'documents' => ['nullable', 'array'],
            'documents.valid_id' => ['nullable', 'array', 'max:2'],
            'documents.valid_id.*' => self::FILE_RULES,
            'documents.pwd_id' => ['nullable', 'array', 'max:2'],
            'documents.pwd_id.*' => self::FILE_RULES,
            'documents.solo_parent_id' => ['nullable', 'array', 'max:2'],
            'documents.solo_parent_id.*' => self::FILE_RULES,
            'documents.prenatal_record' => ['nullable', 'array', 'max:2'],
            'documents.prenatal_record.*' => self::FILE_RULES,
            'documents.other' => ['nullable', 'array', 'max:3'],
            'documents.other.*' => self::FILE_RULES,
            // Files already sent with an earlier version of this form, to drop now.
            'remove_documents' => ['nullable', 'array'],
            'remove_documents.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'household_status.required' => 'Say whether your household is already registered.',
            'address_barangay_code.required' => 'Choose your barangay in your home address.',
            'documents.*.*.mimes' => 'Upload a photo (JPG, PNG or WEBP) or a PDF.',
            'documents.*.*.max' => 'Each file must be 5 MB or smaller. Take the photo again at a lower size.',
            'documents.*.*.uploaded' => 'This file could not be uploaded. Use a photo or PDF of 5 MB or smaller, then try again.',
            'documents.*.max' => 'Upload at most :max files here.',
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

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_pwd' => $this->boolean('is_pwd'),
            'is_solo_parent' => $this->boolean('is_solo_parent'),
            'is_pregnant' => $this->boolean('is_pregnant'),
            'is_household_head' => $this->boolean('is_household_head'),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateAddressChains($validator);

        $validator->after(function (Validator $validator) {
            $this->validateResidentDetails($validator);

            $birth = $this->input('date_of_birth');
            $birthDate = is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null;

            app(PregnancyStatus::class)->validate(
                $validator,
                $this->boolean('is_pregnant'),
                is_string($this->input('pregnancy_expected_month')) ? $this->input('pregnancy_expected_month') : null,
                is_string($this->input('sex')) ? $this->input('sex') : null,
                $birthDate,
            );

            if ($this->input('household_status') === RegistrationSubmission::HOUSEHOLD_REGISTERED
                && ! $this->filled('household_number') && ! $this->filled('household_head_name') && ! $this->boolean('is_household_head')) {
                $validator->errors()->add('household_number', 'Enter your household number, or the name of your household head if you do not know it.');
            }

            if ($this->boolean('is_household_head') && $birthDate !== null && $birthDate->age < Household::LEADER_MIN_AGE) {
                $validator->errors()->add('is_household_head', 'A household head must be 18 or older.');
            }

            // Each proof has to be there: already sent and kept, or attached now.
            $required = ['valid_id' => 'Attach at least one valid ID (front, and back if it has one).'];
            foreach (RegistrationSubmission::CLAIM_DOCUMENTS as $flag => $type) {
                if ($this->boolean($flag)) {
                    $required[$type] = 'Attach your '.RegistrationSubmission::DOCUMENT_TYPES[$type].' for this claim.';
                }
            }

            foreach (self::MAX_FILES as $type => $max) {
                if ($this->documentCount($type) > $max && ! $validator->errors()->has("documents.{$type}")) {
                    $validator->errors()->add("documents.{$type}", "Keep at most {$max} files here. Remove one you already sent before adding another.");
                }
            }

            foreach ($required as $type => $message) {
                if ($this->documentCount($type) === 0 && ! $validator->errors()->has("documents.{$type}")) {
                    $validator->errors()->add("documents.{$type}", $message);
                }
            }
        });
    }

    /** Files of one type the submission will have: those kept from before plus those attached now. */
    private function documentCount(string $type): int
    {
        $removed = array_map('intval', (array) $this->input('remove_documents', []));
        $kept = $this->user()?->registrationSubmission?->documents()
            ->where('type', $type)
            ->whereNotIn('id', $removed)
            ->count() ?? 0;

        return $kept + count((array) $this->file("documents.{$type}", []));
    }
}
