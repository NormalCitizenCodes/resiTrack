<?php

namespace App\Http\Requests\Concerns;

use App\Models\Resident;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * The rules for a resident's mother, father and guardian, wherever staff choose them: the
 * resident form (StoreResidentRequest) or approving an online registration.
 */
trait ValidatesFamilyLinks
{
    /**
     * A mother is a woman and a father a man, parents are older than their child, a guardian
     * is an adult who is not already the mother or father, and nobody is their own relative.
     */
    protected function validateFamilyLinks(Validator $validator, ?Carbon $birth, ?int $barangayId, ?int $selfId): void
    {
        // A choice that already failed its own rule (another barangay, say) is never looked at again.
        $chosen = fn (string $field): ?int => $this->filled($field) && ! $validator->errors()->has($field) ? $this->integer($field) : null;
        $ids = array_values(array_filter([$chosen('mother_resident_id'), $chosen('father_resident_id'), $chosen('guardian_resident_id')]));

        if ($ids === []) {
            return;
        }

        $people = Resident::query()
            ->whereIn('id', $ids)
            ->where('barangay_id', $barangayId)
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
