<?php

namespace App\Services;

use App\Models\Household;
use App\Models\RegistrationSubmission;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds the barangay's own records that a registration's answers point at (the household number,
 * the head's name, the address, the parents' names), for the staff member reviewing it. Only ever
 * shown to staff: the resident described these and must not learn what the records hold.
 */
class RegistrationMatcher
{
    /**
     * @return array<string, mixed>
     */
    public function for(RegistrationSubmission $submission): array
    {
        return [
            'households' => $this->households($submission),
            'other_forms' => $this->otherForms($submission),
            'mother' => $this->people($submission, 'mother_name', 'female'),
            'father' => $this->people($submission, 'father_name', 'male'),
            'guardian' => $this->people($submission, 'guardian_name'),
        ];
    }

    /**
     * Strongest clue first; a household found twice is listed once, under the stronger clue.
     *
     * @return array<int, array<string, mixed>>
     */
    private function households(RegistrationSubmission $submission): array
    {
        $number = $this->text($submission, 'household_number');
        $head = $this->text($submission, 'household_head_name');
        $street = $this->text($submission, 'address_street');
        $barangayCode = $this->text($submission, 'address_barangay_code');

        $queries = [];

        if (Household::normalizeNumber($number) !== '') {
            $queries['number'] = Household::query()->withNumber($number);
        }

        if (Resident::searchWords($head) !== []) {
            $heads = Resident::query()->where('barangay_id', $submission->barangay_id)->where('is_active', true)->whereNotNull('household_id')->matching($head, contact: false)->select('household_id');
            // Any member, not only a recorded head: a household starts without one.
            $queries['head'] = Household::query()->whereIn('id', $heads);
        }

        if ($street !== '' && $barangayCode !== '') {
            $queries['address'] = Household::query()
                ->where('address_barangay_code', $barangayCode)
                ->whereRaw('lower(trim(address_street)) = ?', [strtolower($street)]);
        }

        $found = [];

        foreach ($queries as $clue => $query) {
            $households = $query
                ->where('barangay_id', $submission->barangay_id)
                ->with(['leader:id,first_name,middle_name,last_name,suffix', 'residents:id,household_id,last_name'])
                ->orderBy('id')
                ->limit(5)
                ->get();

            foreach ($households as $household) {
                $found[$household->id] ??= [
                    ...$household->pickerOption(),
                    'head' => $household->leader?->full_name,
                    'clue' => $clue,
                ];
            }
        }

        return array_values($found);
    }

    /**
     * Other forms still waiting that look like the same household, so a family signing up together
     * does not end up with two households.
     *
     * @return array<int, array{name: string|null, url: string, reason: string}>
     */
    private function otherForms(RegistrationSubmission $submission): array
    {
        $mine = $this->fingerprint($submission);
        $found = [];

        $others = RegistrationSubmission::query()
            ->with('user:id,name')
            ->where('barangay_id', $submission->barangay_id)
            ->where('status', RegistrationSubmission::STATUS_PENDING)
            ->whereKeyNot($submission->id)
            // Someone profiled in person after sending their form is no longer waiting.
            ->whereHas('user', fn (Builder $user) => $user->whereNull('resident_id'))
            ->latest('submitted_at')
            ->limit(300)
            ->get();

        foreach ($others as $other) {
            $shared = array_filter(array_intersect_assoc($mine, $this->fingerprint($other)));

            if ($shared !== []) {
                $found[] = [
                    'name' => $other->user?->name,
                    'url' => route('resident-registrations.show', $other->user_id),
                    'reason' => (string) array_key_first($shared),
                ];
            }
        }

        return array_slice($found, 0, 5);
    }

    /**
     * @return array<string, string>
     */
    private function fingerprint(RegistrationSubmission $submission): array
    {
        $street = strtolower($this->text($submission, 'address_street'));
        $head = (bool) ($submission->data['is_household_head'] ?? false)
            ? $this->text($submission, 'first_name').' '.$this->text($submission, 'last_name')
            : $this->text($submission, 'household_head_name');

        return [
            'same PhilSys number' => (string) Resident::philsysDigits($this->text($submission, 'philsys_card_no')),
            'same household number' => Household::normalizeNumber($this->text($submission, 'household_number')),
            'same address' => $street === '' ? '' : $this->text($submission, 'address_barangay_code').'|'.$street,
            'same household head' => strtolower(trim((string) preg_replace('/\s+/', ' ', $head))),
        ];
    }

    /**
     * @return array<int, array{id: int, name: string, detail: string}>
     */
    private function people(RegistrationSubmission $submission, string $field, ?string $sex = null): array
    {
        $name = $this->text($submission, $field);

        if (Resident::searchWords($name) === []) {
            return [];
        }

        return Resident::query()
            ->with('household:id,household_number')
            ->where('barangay_id', $submission->barangay_id)
            ->where('is_active', true)
            ->when($sex, fn ($q, $sex) => $q->where('sex', $sex))
            ->matching($name, contact: false)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(5)
            ->get()
            ->map(fn (Resident $person) => $person->pickerOption())
            ->all();
    }

    private function text(RegistrationSubmission $submission, string $key): string
    {
        $value = $submission->data[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
