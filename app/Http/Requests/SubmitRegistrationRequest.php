<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasStructuredAddresses;
use App\Http\Requests\Concerns\ResidentDetailRules;
use App\Models\RegistrationSubmission;
use App\Services\PregnancyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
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

    public function authorize(): bool
    {
        $user = $this->user();

        // Only until staff approve it: after that the resident record is theirs to edit on My Profile.
        return $user !== null && $user->isPendingProfiling()
            && $user->registrationSubmission?->status !== RegistrationSubmission::STATUS_APPROVED;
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
            'address_barangay_code.required' => 'Choose your barangay in your home address.',
            'documents.*.*.mimes' => 'Upload a photo (JPG, PNG or WEBP) or a PDF.',
            'documents.*.*.max' => 'Each file must be 5 MB or smaller. Take the photo again at a lower size.',
            'documents.*.max' => 'Upload at most :max files here.',
        ];
    }

    protected function addressParts(): array
    {
        return [
            'address' => ['column' => 'address', 'street' => true, 'barangay' => true],
            'birth' => ['column' => 'place_of_birth', 'street' => false, 'barangay' => false],
        ];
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

        $validator->after(function (Validator $validator) {
            $birth = $this->input('date_of_birth');
            $birthDate = is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth) : null;

            app(PregnancyStatus::class)->validate(
                $validator,
                $this->boolean('is_pregnant'),
                is_string($this->input('pregnancy_expected_month')) ? $this->input('pregnancy_expected_month') : null,
                is_string($this->input('sex')) ? $this->input('sex') : null,
                $birthDate,
            );

            // Each proof has to be there: already sent and kept, or attached now.
            $required = ['valid_id' => 'Attach at least one valid ID (front, and back if it has one).'];
            foreach (RegistrationSubmission::CLAIM_DOCUMENTS as $flag => $type) {
                if ($this->boolean($flag)) {
                    $required[$type] = 'Attach your '.RegistrationSubmission::DOCUMENT_TYPES[$type].' for this claim.';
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
