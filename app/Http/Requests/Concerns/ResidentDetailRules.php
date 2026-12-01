<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

/**
 * The RBI fields a resident record holds, validated the same way whoever fills them in:
 * barangay staff on the resident form (StoreResidentRequest), or the resident themselves on
 * the online registration form (SubmitRegistrationRequest).
 */
trait ResidentDetailRules
{
    /** Letters of any alphabet, with the marks Filipino names use: Ma. Luisa, Dela Cruz-Peña, D'Souza. */
    private const NAME = "regex:/^[\pL\pM][\pL\pM .,'’-]*$/u";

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
            'residency_start_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'],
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
