<?php

namespace App\Http\Requests;

use App\Models\Barangay;
use App\Models\SusResponse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSusResponseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $role = $this->input('role');
        $tasks = is_string($role) ? array_keys(SusResponse::TASKS[$role] ?? []) : [];

        return [
            'answer_key' => ['required', 'uuid'],
            'consent' => ['accepted'],
            'role' => ['required', 'string', Rule::in(array_keys(SusResponse::ROLES))],
            'barangay' => ['required', 'string', Rule::in([...Barangay::query()->pluck('name')->all(), ...SusResponse::OTHER_BARANGAYS])],
            'age_group' => ['required', 'string', Rule::in(array_keys(SusResponse::AGE_GROUPS))],
            'device' => ['required', 'string', Rule::in(array_keys(SusResponse::DEVICES))],
            'web_use' => ['required', 'string', Rule::in(array_keys(SusResponse::WEB_USE))],
            'tasks' => ['present', 'array', 'max:20'],
            'tasks.*' => ['string', Rule::in($tasks)],
            'tasks_other' => ['nullable', 'string', 'max:150'],
            'answers' => ['present', 'array:'.implode(',', array_keys(SusResponse::STATEMENTS))],
            ...collect(SusResponse::STATEMENTS)->mapWithKeys(fn (string $text, string $question) => ["answers.{$question}" => ['required', 'integer', 'between:1,5']])->all(),
            'name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'consent.accepted' => 'Please tick this box to take part.',
            'role.*' => 'Choose which one you are.',
            'barangay.*' => 'Choose your barangay.',
            'age_group.*' => 'Choose your age group.',
            'device.*' => 'Choose what you used.',
            'web_use.*' => 'Choose how often.',
            'tasks.*.in' => 'Choose only from the list shown.',
            'email.email' => 'Enter a complete email address, or leave it empty.',
            ...collect(SusResponse::STATEMENTS)->mapWithKeys(fn (string $text, string $question) => ["answers.{$question}.*" => 'Choose one answer from 1 to 5.'])->all(),
        ];
    }
}
