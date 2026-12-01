<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The RBI fields a resident record holds, validated the same way whoever fills them in:
 * barangay staff on the resident form (StoreResidentRequest), or the resident themselves on
 * the online registration form (SubmitRegistrationRequest).
 */
trait ResidentDetailRules
{
    /** Letters of any alphabet, with the marks Filipino names use: Ma. Luisa, Dela Cruz-Peña, D'Souza. */
    private const NAME = "regex:/^[\pL\pM][\pL\pM .,'’-]*$/u";

    /** Younger than this, "married" or "solo parent" is a slip of the pen. */
    private const MIN_AGE_PARTNER = 15;

    private const MIN_AGE_PARENT = 10;

    /** Checks across fields that the two forms share. Call from a validator's after() hook. */
    protected function validateResidentDetails(Validator $validator): void
    {
        $birth = $this->input('date_of_birth');
        $age = is_string($birth) && strtotime($birth) !== false ? Carbon::parse($birth)->age : null;

        if ($age === null) {
            return;
        }

        if ($age < self::MIN_AGE_PARTNER && in_array($this->input('civil_status'), ['married', 'widowed', 'separated'], true)) {
            $validator->errors()->add('civil_status', 'Check the birth date or the civil status: they are only '.$age.' years old.');
        }

        if ($age < self::MIN_AGE_PARENT && $this->boolean('is_solo_parent')) {
            $validator->errors()->add('is_solo_parent', 'Check the birth date: a solo parent cannot be '.$age.' years old.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function residentDetailRules(): array
    {
        return [
            'philsys_card_no' => ['nullable', 'string', 'max:32', 'regex:/^[0-9\- ]+$/'],
            'last_name' => ['required', 'string', 'max:100', self::NAME],
            'first_name' => ['required', 'string', 'max:100', self::NAME],
            'middle_name' => ['nullable', 'string', 'max:100', self::NAME],
            'suffix' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'place_of_birth' => ['nullable', 'string', 'max:150'],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'civil_status' => ['required', Rule::in(['single', 'married', 'widowed', 'separated'])],
            'religion' => ['nullable', 'string', 'max:100'],
            'citizenship' => ['nullable', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\- ]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'residency_start_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01', Rule::when(is_string($this->input('date_of_birth')) && strtotime($this->input('date_of_birth')) !== false, 'after_or_equal:date_of_birth')],
            'occupation' => ['nullable', 'string', 'max:150'],
            'employment_status' => ['nullable', Rule::in(['employed', 'unemployed', 'self_employed'])],
            'education_level' => ['nullable', Rule::in(['elementary', 'highschool', 'college', 'vocational', 'none'])],
            'education_status' => ['nullable', Rule::in(['enrolled', 'not_enrolled', 'graduated'])],
            'monthly_income' => ['nullable', 'numeric', 'min:0', 'max:9999999'],

            // Vulnerability flags that need proof (a document a staff member checks).
            'is_pwd' => ['boolean'],
            'is_solo_parent' => ['boolean'],
            'is_pregnant' => ['boolean'],
            'pregnancy_expected_month' => ['nullable', 'date_format:Y-m'],
        ];
    }
}
